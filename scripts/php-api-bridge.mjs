#!/usr/bin/env node
/**
 * PHP-wasm API bridge: serves the REAL Laravel backend over HTTP for browser
 * verification in this sandbox (no native PHP).
 *
 * A small pool of PERSISTENT wasm PHP workers (backend/scripts/server-wasm.php)
 * keeps Laravel booted across requests — per-request CPU drops from ~2s (fresh
 * boot) to a few hundred ms, which is what keeps page loads inside the
 * frontend's 15s axios timeout on this single-core sandbox.
 *
 * Usage:
 *   node scripts/php-api-bridge.mjs
 *   PORT=8099 WORKERS=3 BRIDGE_DB=/abs/test.sqlite node scripts/php-api-bridge.mjs
 *
 * Static files under /storage/* are served from backend/storage/app/public.
 */
import http from 'node:http';
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const ROOT = path.dirname(fileURLToPath(new URL('.', import.meta.url)));
const PORT = Number(process.env.PORT || 8099);
const PHP_BIN = process.env.PHP_WASM_BIN || '/home/user/php-tools/node_modules/.bin/php-wasm-cli';
const BACKEND = process.env.BACKEND_DIR || path.join(ROOT, 'backend');
const DB = process.env.BRIDGE_DB || path.join(BACKEND, 'storage/framework/browser-test.sqlite');
const PUBLIC_DIR = path.join(BACKEND, 'storage/app/public');
const SERVER = path.join(BACKEND, 'scripts/server-wasm.php');
const WORKERS = Number(process.env.WORKERS || 3);
const MAX_REQUESTS_PER_WORKER = Number(process.env.WORKER_MAX_REQUESTS || 400);

// Stable unless provided: cookie encryption (EncryptCookies) must survive
// bridge restarts inside one verification run.
const APP_KEY =
  process.env.APP_KEY || 'base64:' + crypto.createHash('sha256').update('webino-browser-verify').digest('base64');

const PHP_ENV = {
  ...process.env,
  APP_ENV: 'testing',
  APP_DEBUG: 'true',
  APP_KEY,
  APP_URL: `http://localhost:${PORT}`,
  // UTC keeps stored/served datetimes identical to the mock fixtures that
  // verify-pm.js was written against (no timezone day-shifts in the calendar).
  APP_TIMEZONE: 'UTC',
  APP_LOCALE: 'fa',
  APP_FALLBACK_LOCALE: 'en',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: DB,
  CACHE_STORE: 'file',
  SESSION_DRIVER: 'file',
  SESSION_LIFETIME: '120',
  SESSION_ENCRYPT: 'false',
  SESSION_SECURE_COOKIE: 'false',
  QUEUE_CONNECTION: 'sync',
  BROADCAST_CONNECTION: 'log',
  MAIL_MAILER: 'array',
  FILESYSTEM_DISK: 'local',
  LOG_CHANNEL: 'single',
  LOG_LEVEL: 'error',
  COLUMNS: '80',
  LINES: '40',
};

const MIME = {
  '.svg': 'image/svg+xml',
  '.png': 'image/png',
  '.jpg': 'image/jpeg',
  '.jpeg': 'image/jpeg',
  '.webp': 'image/webp',
  '.gif': 'image/gif',
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.json': 'application/json; charset=utf-8',
  '.txt': 'text/plain; charset=utf-8',
  '.pdf': 'application/pdf',
  '.woff2': 'font/woff2',
};

/* ---------------- persistent php worker (file-based IPC) ---------------- */
let workerSeq = 0;

class PhpWorker {
  constructor(id) {
    this.id = id;
    this.dir = path.join(os.tmpdir(), `php-bridge-w${id}-${process.pid}`);
    this.inbox = path.join(this.dir, 'in');
    this.outbox = path.join(this.dir, 'out');
    fs.mkdirSync(this.inbox, { recursive: true });
    fs.mkdirSync(this.outbox, { recursive: true });
    this.pending = new Map(); // id -> {resolve, reject, timer}
    this.served = 0;
    this.child = null;
    this.dead = false;
    this.ready = false;
    this.start();
  }

  start() {
    this.dead = false;
    this.ready = false;
    this.recycling = false;
    for (const f of fs.readdirSync(this.inbox)) fs.rmSync(path.join(this.inbox, f), { force: true });
    for (const f of fs.readdirSync(this.outbox)) fs.rmSync(path.join(this.outbox, f), { force: true });

    const child = spawn(PHP_BIN, ['-d', 'memory_limit=-1', SERVER, this.inbox, this.outbox], {
      env: PHP_ENV,
      cwd: BACKEND,
      stdio: ['ignore', 'pipe', 'pipe'],
    });
    this.child = child;
    let err = '';
    child.stderr.setEncoding('utf8');
    child.stderr.on('data', (d) => {
      err += d;
      if (err.length > 4000) err = err.slice(-4000);
    });
    child.on('error', (e) => this.onExit(`spawn error: ${e.message}`));
    child.on('exit', (code) => this.onExit(`exit=${code} ${err.slice(-500)}`));

    // Wait for the worker to signal that Laravel finished booting.
    const bootTimer = setTimeout(() => {
      if (!this.ready) this.onExit('boot timeout (60s)');
    }, 60_000);
    const bootPoll = setInterval(() => {
      if (this.dead) {
        clearInterval(bootPoll);
        clearTimeout(bootTimer);
        return;
      }
      if (fs.existsSync(path.join(this.outbox, 'ready'))) {
        this.ready = true;
        clearInterval(bootPoll);
        clearTimeout(bootTimer);
        this.drain();
      }
    }, 100);

    // Response watcher.
    const resPoll = setInterval(() => {
      if (this.dead) {
        clearInterval(resPoll);
        return;
      }
      let files = [];
      try {
        files = fs.readdirSync(this.outbox).filter((f) => f.startsWith('res-') && f.endsWith('.json'));
      } catch {
        return;
      }
      for (const f of files) {
        const id = f.slice(4, -5);
        const job = this.pending.get(id);
        if (!job) continue;
        try {
          const out = JSON.parse(fs.readFileSync(path.join(this.outbox, f), 'utf8'));
          fs.rmSync(path.join(this.outbox, f), { force: true });
          clearTimeout(job.timer);
          this.pending.delete(id);
          this.served += 1;
          job.resolve(out);
          if (this.served >= MAX_REQUESTS_PER_WORKER && this.pending.size === 0) this.recycle();
        } catch (e) {
          clearTimeout(job.timer);
          this.pending.delete(id);
          job.reject(new Error(`bad worker response: ${e.message}`));
        }
      }
    }, 40);
    this._resPoll = resPoll;
    this._bootPoll = bootPoll;
  }

  drain() {
    // nothing queued from before boot in this design (requests wait on ready)
  }

  onExit(reason) {
    if (this.dead) return;
    this.dead = true;
    clearInterval(this._resPoll);
    clearInterval(this._bootPoll);
    for (const [, job] of this.pending) {
      clearTimeout(job.timer);
      job.reject(new Error(`php worker died (${reason})`));
    }
    this.pending.clear();
    if (!SHUTTING_DOWN) {
      setTimeout(() => {
        if (!SHUTTING_DOWN) this.start();
      }, 100);
    }
  }

  recycle() {
    // Stop assigning new work first; the exit handler respawns this worker.
    this.recycling = true;
    try {
      fs.writeFileSync(path.join(this.inbox, 'STOP'), '1');
    } catch {
      /* ignore */
    }
    const child = this.child;
    setTimeout(() => {
      try {
        child?.kill('SIGKILL');
      } catch {
        /* ignore */
      }
    }, 3000);
  }

  get busy() {
    return this.pending.size;
  }

  request(payload) {
    return new Promise((resolve, reject) => {
      if (this.dead || !this.child) {
        reject(new Error('php worker unavailable'));
        return;
      }
      const id = `${Date.now().toString(36)}-${crypto.randomBytes(6).toString('hex')}`;
      const job = { resolve, reject, timer: null };
      job.timer = setTimeout(() => {
        this.pending.delete(id);
        fs.rmSync(path.join(this.inbox, `req-${id}.json`), { force: true });
        fs.rmSync(path.join(this.outbox, `res-${id}.json`), { force: true });
        reject(new Error('php worker request timeout (90s)'));
        try {
          this.child?.kill('SIGKILL');
        } catch {
          /* ignore */
        }
      }, 90_000);
      this.pending.set(id, job);
      try {
        const tmp = path.join(this.inbox, `req-${id}.json.tmp`);
        fs.writeFileSync(tmp, JSON.stringify(payload));
        fs.renameSync(tmp, path.join(this.inbox, `req-${id}.json`));
      } catch (e) {
        clearTimeout(job.timer);
        this.pending.delete(id);
        reject(e);
      }
    });
  }
}

let SHUTTING_DOWN = false;
const workers = Array.from({ length: WORKERS }, (_, i) => new PhpWorker(i));

function eligibleWorkers() {
  return workers.filter((w) => !w.dead && w.ready && !w.recycling).sort((a, b) => a.busy - b.busy);
}

function runPhp(request) {
  const target = eligibleWorkers()[0];
  if (!target) {
    // Workers may still be booting — retry shortly via a short wait.
    return new Promise((resolve, reject) => {
      const tries = { n: 0 };
      const tick = () => {
        const w = eligibleWorkers()[0];
        if (w) {
          w.request(request).then(resolve, reject);
        } else if ((tries.n += 1) > 100) {
          reject(new Error('no php worker available'));
        } else {
          setTimeout(tick, 200);
        }
      };
      tick();
    });
  }
  return target.request(request);
}

/* ---------------- helpers ---------------- */
function parseCookies(header) {
  const out = {};
  if (!header) return out;
  for (const part of String(header).split(';')) {
    const i = part.indexOf('=');
    if (i > 0) {
      const key = part.slice(0, i).trim();
      const raw = part.slice(i + 1).trim();
      // Cookie jars (curl, and some browsers for reserved characters) may
      // percent-encode values — Laravel needs the decoded token (`id|secret`).
      try {
        out[key] = decodeURIComponent(raw);
      } catch {
        out[key] = raw;
      }
    }
  }
  return out;
}

function requestHeaders(req) {
  const keep = [
    'content-type',
    'content-length',
    'accept',
    'accept-language',
    'cookie',
    'user-agent',
    'origin',
    'referer',
    'x-requested-with',
    'x-device-name',
    'x-inertia',
    'x-inertia-version',
    'x-nextjs-data',
  ];
  const out = {};
  for (const name of keep) {
    if (req.headers[name] !== undefined) out[name] = req.headers[name];
  }
  return out;
}

async function bufferBody(req) {
  const chunks = [];
  for await (const chunk of req) chunks.push(chunk);
  return Buffer.concat(chunks);
}

function serveStatic(req, res, urlPath) {
  const rel = decodeURIComponent(urlPath.replace(/^\/storage\//, ''));
  const file = path.join(PUBLIC_DIR, rel);
  if (!file.startsWith(PUBLIC_DIR) || !fs.existsSync(file) || !fs.statSync(file).isFile()) {
    res.writeHead(404, { 'content-type': 'application/json' });
    res.end(JSON.stringify({ message: 'Not Found' }));
    return;
  }
  const type = MIME[path.extname(file).toLowerCase()] || 'application/octet-stream';
  res.writeHead(200, { 'content-type': type, 'cache-control': 'no-store' });
  res.end(fs.readFileSync(file));
}

/* ---------------- server ---------------- */
const server = http.createServer(async (req, res) => {
  try {
    const url = new URL(req.url || '/', `http://localhost:${PORT}`);

    if (req.method === 'GET' && url.pathname.startsWith('/storage/')) {
      serveStatic(req, res, url.pathname);
      return;
    }

    const rawBody = await bufferBody(req);
    const contentType = String(req.headers['content-type'] || '');
    let params = {};
    if (contentType.includes('application/x-www-form-urlencoded')) {
      params = Object.fromEntries(new URLSearchParams(rawBody.toString('utf8')));
    }

    const payload = {
      method: req.method || 'GET',
      uri: url.pathname + url.search,
      headers: requestHeaders(req),
      params,
      cookies: parseCookies(req.headers.cookie),
      content: contentType.includes('application/x-www-form-urlencoded') ? '' : rawBody.toString('base64'),
    };

    const out = await runPhp(payload);

    const headers = {};
    for (const [name, values] of Object.entries(out.headers || {})) {
      headers[name.toLowerCase()] = values;
    }
    const body = Buffer.from(out.body || '', 'base64');
    delete headers['transfer-encoding'];
    delete headers['content-length'];
    res.writeHead(out.status || 200, {
      ...headers,
      'content-length': String(body.length),
    });
    res.end(req.method === 'HEAD' ? undefined : body);
  } catch (e) {
    console.error('[bridge]', e?.message || e);
    if (!res.headersSent) {
      res.writeHead(502, { 'content-type': 'application/json' });
    }
    res.end(JSON.stringify({ message: 'bridge error', detail: String(e?.message || e) }));
  }
});

function shutdown() {
  SHUTTING_DOWN = true;
  for (const w of workers) {
    try {
      fs.writeFileSync(path.join(w.inbox, 'STOP'), '1');
    } catch {
      /* ignore */
    }
    try {
      w.child?.kill('SIGKILL');
    } catch {
      /* ignore */
    }
  }
  server.close();
}
process.on('SIGTERM', shutdown);
process.on('SIGINT', shutdown);

server.listen(PORT, '0.0.0.0', () => {
  console.log(`[bridge] php-wasm Laravel bridge on http://0.0.0.0:${PORT}`);
  console.log(`[bridge] db=${DB}`);
  console.log(`[bridge] workers=${WORKERS} server=${SERVER}`);
});
