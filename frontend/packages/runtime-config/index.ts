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
