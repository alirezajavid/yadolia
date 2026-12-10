export const roles = ['admin', 'manager', 'teacher', 'student', 'parent', 'public'] as const;
export type AppRole = (typeof roles)[number];
export type RuntimeConfig = Readonly<{
  schemaVersion: 1;
  role: AppRole;
  appOrigin: string;
  apiBaseUrl: string;
}>;

function validatedUrl(input: unknown, originOnly: boolean): URL {
  if (typeof input !== 'string') throw new Error('Invalid URL');
  const url = new URL(input);
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
  if (url.protocol !== 'https:' && !(local && url.protocol === 'http:'))
    throw new Error('HTTPS required');
  if (url.username || url.password || url.search || url.hash || (originOnly && url.pathname !== '/'))
    throw new Error('Invalid URL components');
  return url;
}

export function parseRuntimeConfig(value: unknown, role: AppRole, browserOrigin: string): RuntimeConfig {
  if (!value || typeof value !== 'object' || Array.isArray(value)) throw new Error('Invalid config');
  const data = value as Record<string, unknown>;
  if (data.schemaVersion !== 1 || data.role !== role || !roles.includes(role))
    throw new Error('Invalid schema or role');
  const origin = validatedUrl(data.appOrigin, true);
  const api = validatedUrl(data.apiBaseUrl, false);
  if (origin.origin !== browserOrigin || api.origin === origin.origin || api.pathname.replace(/\/$/, '') !== '/api/v1')
    throw new Error('Invalid origin or API path');
  return Object.freeze({ schemaVersion: 1, role, appOrigin: origin.origin, apiBaseUrl: api.href.replace(/\/$/, '') });
}

export async function loadRuntimeConfig(role: AppRole): Promise<RuntimeConfig> {
  const response = await fetch('/runtime-config.json', { cache: 'no-store', credentials: 'omit', redirect: 'error' });
  if (!response.ok) throw new Error('Config unavailable');
  return parseRuntimeConfig(await response.json(), role, window.location.origin);
}

export class ApiError extends Error {
  readonly status: number;
  constructor(status: number, message: string) { super(message); this.status = status; }
}

export function createRoleClient(getConfig: () => RuntimeConfig | null) {
let csrfToken = '';
function resetCsrf() { csrfToken = ''; }

async function api<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
  const config = getConfig();
  if (!config || config.role === 'public') throw new Error('تنظیمات برنامه در دسترس نیست.');
  if (method !== 'GET' && !csrfToken) await api('csrf');
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (method !== 'GET') {
    headers['Content-Type'] = 'application/json';
    headers['X-CSRF-TOKEN'] = csrfToken;
  }
  const response = await fetch(config.apiBaseUrl + '/' + config.role + '/' + path, {
    method, headers, credentials: 'include', redirect: 'error', cache: 'no-store',
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  });
  const result = await response.json() as { csrf_token?: string; message?: string };
  if (!response.ok) {
    if (response.status === 419) resetCsrf();
    const messages: Record<number, string> = {
      401: 'لطفاً دوباره وارد شوید.', 403: 'دسترسی مجاز نیست.', 404: 'این مورد در دسترس نیست.',
      409: 'در حال حاضر انجام این کار ممکن نیست.', 419: 'نشست شما تغییر کرده است. دوباره تلاش کنید.',
      422: 'اطلاعات واردشده معتبر نیست.', 429: 'لطفاً کمی صبر کنید و دوباره تلاش کنید.',
    };
    throw new ApiError(response.status, messages[response.status] || 'خطا در ارتباط با سامانه.');
  }
  if (result.csrf_token) csrfToken = result.csrf_token;
  return result as T;
}

  return {api, resetCsrf};
}

export function ulid(): string {
  const alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
  let time = BigInt(Date.now());
  let prefix = '';
  for (let i = 0; i < 10; i++) {
    prefix = alphabet[Number(time & 31n)] + prefix;
    time >>= 5n;
  }
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return prefix + Array.from(bytes, (b) => alphabet[b & 31]).join('');
}

export type ReleaseNotice = { version: string; buildId: string; notes: {title:string;description:string}[] };
export function parseReleaseNotice(raw: unknown, role: AppRole): ReleaseNotice {
  if (!raw || typeof raw !== 'object') throw new Error('Invalid release');
  const data = raw as Record<string, unknown>;
  if (data.schemaVersion !== 1 || data.role !== role || typeof data.version !== 'string'
      || !/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.+-]+)?$/.test(data.version)
      || typeof data.buildId !== 'string' || !/^[A-Za-z0-9._-]{1,128}$/.test(data.buildId)
      || !Array.isArray(data.notes) || data.notes.length > 2000) throw new Error('Invalid release');
  const notes = data.notes.map((note: unknown) => {
    if (!note || typeof note !== 'object') throw new Error('Invalid note');
    const n = note as Record<string,unknown>;
    if (typeof n.title !== 'string' || typeof n.description !== 'string') throw new Error('Invalid note');
    return {title:n.title,description:n.description};
  });
  return {version:data.version,buildId:data.buildId,notes};
}

export async function fetchReleaseNotice(role: AppRole, currentBuild: string): Promise<ReleaseNotice | null> {
  if (!currentBuild) return null;
  const response = await fetch('/release.json', {cache:'no-store',credentials:'omit',redirect:'error'});
  if (!response.ok) return null;
  const release = parseReleaseNotice(await response.json(), role);
  return release.buildId !== currentBuild ? release : null;
}

export async function activateRelease(pwa: boolean): Promise<void> {
  if (!pwa || !('serviceWorker' in navigator) || !navigator.serviceWorker.controller) {
    location.reload();
    return;
  }
  const registration = await navigator.serviceWorker.getRegistration();
  if (!registration) throw new Error('No service worker');
  await registration.update();
  // Workbox generates a waiting worker; do not activate until the user consents.
  const worker = registration.waiting || registration.installing;
  if (!worker) throw new Error('Update not ready');
  if (worker.state !== 'installed') {
    await new Promise<void>((resolve, reject) => {
      const cleanup = () => {clearTimeout(timer); worker.removeEventListener('statechange', changed);};
      const changed = () => {
        if (worker.state === 'installed') { cleanup(); resolve(); }
        if (worker.state === 'redundant') {cleanup(); reject(new Error('Update failed'));}
      };
      const timer = setTimeout(() => {cleanup(); reject(new Error('Update timed out'));}, 15000);
      worker.addEventListener('statechange', changed); changed();
    });
  }
  const waiting = registration.waiting;
  if (!waiting) throw new Error('Update not ready');
  await new Promise<void>((resolve,reject) => {
    const changed = () => {clearTimeout(timer); navigator.serviceWorker.removeEventListener('controllerchange',changed); resolve();};
    const timer = setTimeout(() => {navigator.serviceWorker.removeEventListener('controllerchange',changed); reject(new Error('Activation timed out'));},15000);
    navigator.serviceWorker.addEventListener('controllerchange',changed);
    waiting.postMessage({type:'SKIP_WAITING'});
  });
  location.reload();
}

// Fetch all pages for bounded administrative selectors; never silently truncate.
export async function collectPages<T>(api: <R>(path: string) => Promise<R>, path: string): Promise<T[]> {
  const rows: T[] = [];
  for (let page = 1; page <= 200; page++) {
    const result = await api<{data:T[];last_page:number}>(path + (path.includes('?') ? '&' : '?') + 'page=' + page);
    rows.push(...result.data);
    if (page >= result.last_page) return rows;
  }
  throw new Error('فهرست بیش از حد بزرگ است.');
}
