/**
 * Local mock of the WebinoERP API used ONLY for browser verification of the
 * PM pages in this sandbox (no reachable backend / production DB here).
 * Serves the endpoints the dashboard shell + /dashboard/pm/tasks +
 * /dashboard/pm/projects call, with fixture data that exercises:
 *  - kanban columns todo/in_progress/review/done + real counts,
 *  - multi-day tasks (starts_at..due_at) across month boundaries,
 *  - projects with/without customer logos,
 *  - checklist order + checked states.
 *
 * Run: node scripts/mock-pm-api.mjs   (listens on 0.0.0.0:8080)
 */
import http from 'node:http';

const PORT = Number(process.env.PORT || 8080);

const now = new Date().toISOString();

const columns = [
  { id: 1, name: 'todo', color: '#64748b', sort_order: 0 },
  { id: 2, name: 'in_progress', color: '#3b82f6', sort_order: 1 },
  { id: 3, name: 'review', color: '#f59e0b', sort_order: 2 },
  { id: 4, name: 'done', color: '#22c55e', sort_order: 3 },
];

const cards = [
  { id: 101, column_id: 1, title: 'بررسی نیازمندی‌ها', status: 'open', priority: 'urgent', label: 'design', project_id: 1, assignee_id: 1, due_at: '2027-02-10T10:00:00+00:00', starts_at: null, created_at: '2026-12-01T08:00:00+00:00' },
  { id: 102, column_id: 1, title: 'Backlog task no priority', status: 'open', priority: null, label: null, project_id: 1, assignee_id: null, due_at: null, starts_at: null, created_at: '2026-11-20T08:00:00+00:00' },
  { id: 103, column_id: 1, title: 'پروژه وب سایت', status: 'open', priority: 'low', label: null, project_id: 2, assignee_id: 1, due_at: null, starts_at: null, created_at: '2026-12-05T08:00:00+00:00' },
  { id: 104, column_id: 2, title: 'پیاده‌سازی کانبان', status: 'in_progress', priority: 'high', label: 'dev', project_id: 1, assignee_id: 1, due_at: '2027-02-18T10:00:00+00:00', starts_at: '2027-02-15T10:00:00+00:00', created_at: '2026-12-02T08:00:00+00:00' },
  { id: 105, column_id: 2, title: 'قدیمی‌ترین high', status: 'in_progress', priority: 'high', label: null, project_id: 1, assignee_id: 1, due_at: '2027-01-05T10:00:00+00:00', starts_at: null, created_at: '2026-10-01T08:00:00+00:00' },
  { id: 106, column_id: 3, title: 'طراحی رابط کاربری', status: 'open', priority: 'normal', label: 'design', project_id: 1, assignee_id: 1, due_at: '2027-02-19T10:00:00+00:00', starts_at: '2027-02-18T10:00:00+00:00', created_at: '2026-12-03T08:00:00+00:00' },
  { id: 107, column_id: 4, title: 'Migrated legacy row', status: 'done', priority: 'low', label: null, project_id: 2, assignee_id: 1, due_at: '2026-12-01T10:00:00+00:00', starts_at: null, created_at: '2026-09-01T08:00:00+00:00' },
  { id: 108, column_id: 4, title: 'انجام‌شده قدیمی', status: 'done', priority: null, label: null, project_id: 1, assignee_id: 1, due_at: '2026-11-01T10:00:00+00:00', starts_at: null, created_at: '2026-08-01T08:00:00+00:00' },
  // relative to "today" (2026-12-13) so the default calendar month shows them
  { id: 109, column_id: 2, title: 'پیاده‌سازی چندروزه', status: 'in_progress', priority: 'normal', label: 'dev', project_id: 1, assignee_id: 1, due_at: '2026-12-15T16:00:00+00:00', starts_at: '2026-12-12T08:00:00+00:00', created_at: '2026-12-01T08:00:00+00:00' },
  { id: 110, column_id: 1, title: 'تک‌روزه آذر', status: 'open', priority: null, label: null, project_id: 1, assignee_id: 1, due_at: '2026-12-14T12:00:00+00:00', starts_at: null, created_at: '2026-12-02T08:00:00+00:00' },
  { id: 111, column_id: 1, title: 'شروع قبل از ماه', status: 'open', priority: null, label: null, project_id: 1, assignee_id: 1, due_at: '2026-12-03T12:00:00+00:00', starts_at: '2026-11-28T12:00:00+00:00', created_at: '2026-11-01T08:00:00+00:00' },
];

const projects = [
  {
    id: 1, name: 'سایت آبی‌کافه', description: 'طراحی و پیاده‌سازی', status: 'active',
    customer_account_id: 9, progress_percent: 62, created_at: '2026-10-01T08:00:00+00:00',
    customer: { id: 9, name: 'آبی‌کافه', logo_url: `http://localhost:${PORT}/logo.svg` },
    contracts: [{ id: 5, title: 'قرارداد اصلی', status: 'signed', amount: 100 }],
    sites: [{ id: 3, domain: 'bluecafe.example.com', slug: 'bluecafe', status: 'ready', builder_path: 'admin/platform/sites/3' }],
    invoices: [{ id: 7, number: 'INV-1', status: 'paid', total: 10, path: 'sales/invoices?invoice_id=7' }],
    tickets: [{ id: 11, subject: 'مشکل چاپ', status: 'open', created_at: now, path: 'crm/tickets?ticket_id=11' }],
    appointments: [{ id: 4, title: 'جلسه kickoff', status: 'planned', starts_at: now, path: 'pm/appointments?appointment_id=4' }],
  },
  {
    id: 2, name: 'کمپین تبلیغاتی', description: '', status: 'on_hold',
    customer_account_id: 10, progress_percent: 20, created_at: '2026-11-11T08:00:00+00:00',
    customer: { id: 10, name: 'شرکت نمونه', logo_url: null },
    contracts: [], sites: [], invoices: [], tickets: [], appointments: [],
  },
  {
    id: 3, name: 'پروژه بدون مشتری', description: 'بدون حساب مشتری', status: 'draft',
    customer_account_id: null, progress_percent: 0, created_at: '2026-12-12T08:00:00+00:00',
    customer: null,
    contracts: [], sites: [], invoices: [], tickets: [], appointments: [],
  },
];

const tasks = [
  ...cards.map((c) => ({
    id: c.id, title: c.title, status: c.status, priority: c.priority, label: c.label,
    project_id: c.project_id, assignee_id: c.assignee_id, due_at: c.due_at, starts_at: c.starts_at,
    created_at: c.created_at, workflow_status_id: c.column_id, content: 'جزئیات وظیفه',
    checklist: c.id === 104
      ? [
          { id: 'c-1', text: 'طراحی اولیه', checked: true },
          { id: 'c-2', text: 'بازبینی تیم', checked: false },
          { id: 'c-3', text: 'تحویل', checked: false },
        ]
      : null,
    time_logs: null, recurrence: null, depends_on: [],
  })),
];

const users = [
  { id: 1, name: 'مدیر سیستم', email: 'admin@webina.local' },
  { id: 2, name: 'کاربر مهمان', email: 'guest@webina.local' },
];

const me = {
  id: 1, name: 'مدیر سیستم', email: 'admin@webina.local',
  dashboard_role: 'system_manager', roles: ['system_manager'],
  permissions: ['projects.projects.manage', 'projects.projects.view'],
  active_modules: ['crm', 'projects', 'core', 'hrm', 'sales', 'docs', 'marketplace', 'accounting', 'scm', 'integrations', 'mfg', 'org', 'workflow', 'bi', 'field_service', 'qm', 'assets', 'authz', 'procurement', 'device_gateway', 'ai_content'],
  licensed_modules: ['crm', 'projects', 'core'],
};

const LOGO_SVG = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="12" fill="#2563eb"/><circle cx="32" cy="26" r="12" fill="#fff"/><rect x="14" y="42" width="36" height="10" rx="5" fill="#93c5fd"/></svg>`;

function json(res, body, status = 200) {
  const payload = JSON.stringify(body);
  res.writeHead(status, {
    'Content-Type': 'application/json; charset=utf-8',
    'Content-Length': Buffer.byteLength(payload),
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Credentials': 'true',
  });
  res.end(payload);
}

function paginate(rows, url) {
  const page = Number(url.searchParams.get('page') || 1);
  const perPage = Math.min(Number(url.searchParams.get('per_page') || 15), 100);
  const start = (page - 1) * perPage;
  const slice = rows.slice(start, start + perPage);
  return {
    data: slice,
    meta: { current_page: page, per_page: perPage, total: rows.length, last_page: Math.max(1, Math.ceil(rows.length / perPage)) },
  };
}

const server = http.createServer((req, res) => {
  const url = new URL(req.url, `http://localhost:${PORT}`);
  const path = url.pathname;
  const method = req.method;

  if (method === 'OPTIONS') {
    res.writeHead(204, {
      'Access-Control-Allow-Origin': '*',
      'Access-Control-Allow-Methods': 'GET,POST,PATCH,PUT,DELETE,OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type,Accept,X-Requested-With',
    });
    res.end();
    return;
  }

  if (path === '/logo.svg') {
    res.writeHead(200, { 'Content-Type': 'image/svg+xml', 'Cache-Control': 'no-store' });
    res.end(LOGO_SVG);
    return;
  }

  // auth
  if (path === '/api/v1/core/auth/gate') return json(res, { authenticated: true, setup_completed: true });
  if (path === '/api/v1/core/auth/user') return json(res, { data: me, ...me });

  // projects
  if (path === '/api/v1/projects/projects' && method === 'GET') {
    const search = (url.searchParams.get('search') || '').trim();
    const status = url.searchParams.get('status');
    let rows = projects;
    if (search) rows = rows.filter((p) => p.name.includes(search) || (p.description || '').includes(search));
    if (status) rows = rows.filter((p) => p.status === status);
    return json(res, paginate(rows, url));
  }
  if (/^\/api\/v1\/projects\/projects\/\d+$/.test(path) && method === 'GET') {
    const id = Number(path.split('/').pop());
    const project = projects.find((p) => p.id === id);
    return project ? json(res, { data: { ...project, progress_percent: project.progress_percent } }) : json(res, { message: 'Not Found' }, 404);
  }
  if (path === '/api/v1/projects/project-templates') return json(res, { data: [] });
  if (path === '/api/v1/projects/assignable-users') return json(res, { data: users });
  if (path === '/api/v1/core/users') return json(res, paginate(users, url));

  // kanban
  if (path === '/api/v1/projects/kanban/data' && method === 'GET') {
    const projectId = url.searchParams.get('project_id');
    const assignee = url.searchParams.get('assignee_id');
    const priority = url.searchParams.get('priority');
    const label = url.searchParams.get('label');
    let rows = cards;
    if (projectId) rows = rows.filter((c) => String(c.project_id) === projectId);
    if (assignee) rows = rows.filter((c) => String(c.assignee_id) === assignee);
    if (priority) rows = rows.filter((c) => c.priority === priority);
    if (label) rows = rows.filter((c) => (c.label || '').includes(label));
    return json(res, { data: { mode: 'workflow', columns, cards: rows } });
  }
  if (path === '/api/v1/projects/kanban/cards' && method === 'POST') {
    let body = '';
    req.on('data', (c) => (body += c));
    req.on('end', () => {
      const input = JSON.parse(body || '{}');
      const card = {
        id: Math.max(...cards.map((c) => c.id)) + 1,
        column_id: input.column_id ?? 1,
        title: input.title, status: 'open', priority: null, label: null,
        project_id: input.project_id ?? null, assignee_id: null,
        due_at: null, starts_at: null, created_at: new Date().toISOString(),
      };
      cards.push(card);
      json(res, { data: { id: card.id, task: card } }, 201);
    });
    return;
  }
  if (/^\/api\/v1\/projects\/kanban\/cards\/\d+$/.test(path) && method === 'PATCH') {
    const id = Number(path.split('/').pop());
    const card = cards.find((c) => c.id === id);
    if (!card) return json(res, { message: 'Not Found' }, 404);
    let body = '';
    req.on('data', (c) => (body += c));
    req.on('end', () => {
      const input = JSON.parse(body || '{}');
      if (input.workflow_status_id) card.column_id = Number(input.workflow_status_id);
      json(res, { data: card });
    });
    return;
  }

  // tasks
  if (path === '/api/v1/projects/tasks' && method === 'GET') {
    let rows = [...tasks];
    const projectId = url.searchParams.get('project_id');
    const assignee = url.searchParams.get('assignee_id');
    const priority = url.searchParams.get('priority');
    if (projectId) rows = rows.filter((t) => String(t.project_id) === projectId);
    if (assignee) rows = rows.filter((t) => String(t.assignee_id) === assignee);
    if (priority) rows = rows.filter((t) => t.priority === priority);
    return json(res, paginate(rows, url));
  }
  if (path === '/api/v1/projects/tasks/calendar' && method === 'GET') {
    const start = url.searchParams.get('start');
    const end = url.searchParams.get('end');
    const projectId = url.searchParams.get('project_id');
    const day = (s) => Date.parse(`${s.slice(0, 10)}T00:00:00Z`);
    const from = start ? day(start) : null;
    const to = end ? day(end) : null;
    const rows = tasks.filter((t) => {
      if (projectId && String(t.project_id) !== projectId) return false;
      const s = t.starts_at ? day(t.starts_at) : null;
      const e = t.due_at ? day(t.due_at) : null;
      if (s === null && e === null) return false; // unscheduled
      const effStart = s ?? e;
      const effEnd = e ?? s;
      if (from !== null && effEnd < from) return false;
      if (to !== null && effStart > to) return false;
      return true;
    });
    return json(res, { data: rows });
  }
  if (path === '/api/v1/projects/tasks/gantt' && method === 'GET') {
    return json(res, { data: tasks.filter((t) => t.due_at || t.starts_at) });
  }
  if (/^\/api\/v1\/projects\/tasks\/\d+$/.test(path) && method === 'GET') {
    const id = Number(path.split('/').pop());
    const task = tasks.find((t) => t.id === id);
    if (!task) return json(res, { message: 'Not Found' }, 404);
    return json(res, {
      data: {
        task,
        comments: [{ id: 1, body: 'نظر نمونه', user_id: 1, user_name: 'مدیر سیستم', created_at: now }],
        attachments: [],
        links: [],
        dependencies: [],
      },
    });
  }
  if (/^\/api\/v1\/projects\/tasks\/\d+\/checklist$/.test(path) && method === 'POST') {
    const id = Number(path.split('/')[5]);
    const task = tasks.find((t) => t.id === id);
    let body = '';
    req.on('data', (c) => (body += c));
    req.on('end', () => {
      if (task) task.checklist = JSON.parse(body || '{}').checklist ?? null;
      json(res, { data: task ?? {} });
    });
    return;
  }
  if (/^\/api\/v1\/projects\/tasks\/\d+\/comments$/.test(path) && method === 'POST') {
    return json(res, { data: { id: 99, body: 'ok' } }, 201);
  }
  if (path === '/api/v1/projects/tasks/bulk' && method === 'PATCH') return json(res, { data: { updated: 0 } });
  if (/^\/api\/v1\/projects\/tasks\/\d+$/.test(path) && method === 'DELETE') {
    const id = Number(path.split('/').pop());
    const idx = tasks.findIndex((t) => t.id === id);
    if (idx >= 0) tasks.splice(idx, 1);
    return json(res, {}, 204);
  }

  // misc lookups the shell/pages may hit
  if (path === '/api/v1/core/bootstrap') return json(res, { data: { uiTheme: 'light', uiAccent: 'blue' } });
  if (path.startsWith('/api/v1/core/notifications')) return json(res, { data: [] });
  if (path.startsWith('/api/v1/core/announcements')) return json(res, { data: [] });
  if (path.startsWith('/api/v1/core/licenses')) return json(res, { data: [] });
  if (path.startsWith('/api/v1/crm/accounts')) return json(res, paginate([], url));
  if (path.startsWith('/api/v1/core/files')) return json(res, { data: {} });
  if (path.startsWith('/api/v1/')) return json(res, { data: [] });

  json(res, { message: 'mock: no route' }, 404);
});

server.listen(PORT, '0.0.0.0', () => {
  console.log(`mock PM API listening on http://0.0.0.0:${PORT}`);
});
