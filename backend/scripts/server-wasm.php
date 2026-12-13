<?php

/**
 * Persistent file-based Laravel server for the Node PHP-wasm API bridge.
 *
 * Usage: php-wasm-cli -d memory_limit=-1 server-wasm.php <inbox-dir> <outbox-dir>
 *
 *   <inbox-dir>/req-*.json  — one JSON request each (router-wasm.php shape)
 *   <outbox-dir>/res-*.json — matching response, written then request removed
 *   <outbox-dir>/ready      — created once the worker is accepting requests
 *   <inbox-dir>/STOP        — graceful shutdown flag
 *
 * File polling (not stdin) is deliberate: fgets(STDIN) in this wasm build only
 * completes at EOF, so a long-lived stdin loop is impossible. Booting Laravel
 * under wasm costs ~1.5-2s of CPU; reusing one process keeps browser page
 * loads inside the frontend's 15s axios timeout.
 */

declare(strict_types=1);

if ($argc < 3) {
    fwrite(STDERR, "usage: server-wasm.php <inbox-dir> <outbox-dir>\n");
    exit(2);
}

$inbox = rtrim($argv[1], '/');
$outbox = rtrim($argv[2], '/');
if (! is_dir($inbox) || ! is_dir($outbox)) {
    fwrite(STDERR, "inbox/outbox must exist\n");
    exit(2);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

/**
 * @param  array<string, mixed>  $req
 * @return array{status:int, headers: array<string, list<string>>, body:string}
 */
function bridgeHandle(Illuminate\Contracts\Http\Kernel $kernel, array $req): array
{
    $uri = (string) ($req['uri'] ?? '/');
    $method = strtoupper((string) ($req['method'] ?? 'GET'));
    $content = (string) base64_decode((string) ($req['content'] ?? ''), true) ?: '';
    $params = (array) ($req['params'] ?? []);
    $cookies = (array) ($req['cookies'] ?? []);

    $server = [
        'HTTP_HOST' => 'localhost',
        'SERVER_NAME' => 'localhost',
        'SERVER_PORT' => '80',
        'REMOTE_ADDR' => '127.0.0.1',
        'REQUEST_TIME' => time(),
        'REQUEST_TIME_FLOAT' => microtime(true),
        'REQUEST_METHOD' => $method,
        'REQUEST_URI' => $uri,
        'SCRIPT_NAME' => '/index.php',
        'SCRIPT_FILENAME' => __DIR__.'/index.php',
        'PHP_SELF' => '/index.php',
        'QUERY_STRING' => (string) (parse_url($uri, PHP_URL_QUERY) ?? ''),
    ];
    foreach ((array) ($req['headers'] ?? []) as $name => $value) {
        $key = strtoupper(str_replace('-', '_', (string) $name));
        if ($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') {
            $server[$key] = (string) $value;
        } else {
            $server['HTTP_'.$key] = (string) $value;
        }
    }

    $request = Illuminate\Http\Request::create($uri, $method, $params, $cookies, [], $server, $content);

    try {
        $response = $kernel->handle($request);
    } catch (Throwable $e) {
        $response = response()->json([
            'message' => $e->getMessage(),
            'exception' => get_class($e),
            'trace' => config('app.debug') ? $e->getTraceAsString() : null,
        ], 500);
    }

    try {
        $kernel->terminate($request, $response);
    } catch (Throwable) {
        // Telescope & friends may fail on terminate — never lose the response.
    }

    $headers = [];
    foreach ($response->headers->all() as $name => $values) {
        $headers[(string) $name] = array_values((array) $values);
    }
    foreach ($response->headers->getCookies() as $cookie) {
        $headers['Set-Cookie'][] = (string) $cookie;
    }

    return [
        'status' => $response->getStatusCode(),
        'headers' => $headers,
        'body' => base64_encode((string) $response->getContent()),
    ];
}

// SQLite cross-process safety: even with one bridge worker, artisan/other
// processes share the file — wait instead of failing BUSY instantly.
try {
    Illuminate\Support\Facades\DB::connection()->getPdo()->exec(
        'PRAGMA busy_timeout=8000; PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL;'
    );
} catch (Throwable) {
    // Non-sqlite drivers or missing pragma support — ignore.
}

// Signal readiness only after Laravel is fully booted.
file_put_contents($outbox.'/ready', (string) time());

while (true) {
    if (is_file($inbox.'/STOP')) {
        break;
    }

    $files = glob($inbox.'/req-*.json') ?: [];
    sort($files);
    foreach ($files as $file) {
        if (is_file($inbox.'/STOP')) {
            break 2;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        $req = json_decode($raw, true);
        $id = basename($file, '.json'); // req-<id>
        $id = substr($id, 4);

        if (! is_array($req)) {
            $out = ['status' => 400, 'headers' => ['content-type' => ['application/json']], 'body' => base64_encode('{"message":"bad request json"}')];
        } else {
            $out = bridgeHandle($kernel, $req);
        }

        // Write response atomically, then drop the request file.
        $tmp = $outbox.'/res-'.$id.'.json.tmp';
        file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename($tmp, $outbox.'/res-'.$id.'.json');
        @unlink($file);
        gc_collect_cycles();
    }

    usleep(40000); // 40ms poll — well under one frame, invisible to the UI
}
