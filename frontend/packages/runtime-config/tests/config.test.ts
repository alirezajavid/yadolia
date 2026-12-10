import { test } from 'node:test';
import assert from 'node:assert/strict';
import { parseRuntimeConfig } from '../index.ts';
const config = {schemaVersion: 1, role: 'teacher', appOrigin: 'https://teacher.example.test', apiBaseUrl: 'https://api.example.test/api/v1'};
test('valid configured origin', () => assert.equal(parseRuntimeConfig(config,'teacher',config.appOrigin).apiBaseUrl, config.apiBaseUrl));
test('reject other roles and origins', () => {
  assert.throws(() => parseRuntimeConfig(config,'student',config.appOrigin));
  assert.throws(() => parseRuntimeConfig(config,'teacher','https://other.example.test'));
});
test('reject credentials, insecure URL and invalid path', () => {
  for (const apiBaseUrl of ['https://user:pass@api.example.test/api/v1','http://api.example.test/api/v1','https://api.example.test/other']) {
    assert.throws(() => parseRuntimeConfig({...config,apiBaseUrl},'teacher',config.appOrigin));
  }
});

import { createRoleClient, ulid, ApiError } from '../index.ts';
test('ULID identifiers have canonical format and distinct secure randomness', () => {
  const values = Array.from({length: 100}, () => ulid());
  assert.equal(new Set(values).size, 100);
  assert.ok(values.every(value => /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(value)));
});
test('role client uses cookies and fresh server CSRF token without crossing role paths', async (t) => {
  const calls: {url: string; init?: RequestInit}[] = [];
  t.mock.method(globalThis, 'fetch', async (url: string, init?: RequestInit) => {
    calls.push({url, init});
    return new Response(JSON.stringify(url.endsWith('/csrf') ? {csrf_token:'first'} : url.endsWith('/login') ? {csrf_token:'rotated'} : {name:'Test'}), {status:200});
  });
  const client = createRoleClient(() => parseRuntimeConfig(config,'teacher',config.appOrigin));
  await client.api('login','POST',{username:'test',password:'test'});
  await client.api('logout','POST',[]);
  assert.equal(calls[0]?.url, config.apiBaseUrl + '/teacher/csrf');
  assert.equal(calls[1]?.init?.credentials, 'include');
  assert.equal(new Headers(calls[1]?.init?.headers).get('X-CSRF-TOKEN'), 'first');
  assert.equal(new Headers(calls[2]?.init?.headers).get('X-CSRF-TOKEN'), 'rotated');
  assert.equal(calls.length, 3);
});
test('role client rejects unauthorized server response', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => new Response('{}', {status:401}));
  const client = createRoleClient(() => parseRuntimeConfig(config,'teacher',config.appOrigin));
  await assert.rejects(() => client.api('me'), (e: unknown) => e instanceof ApiError && e.status === 401);
});

import { parseReleaseNotice, fetchReleaseNotice } from '../index.ts';
test('release notice must match app role; same build does not trigger a prompt', async (t) => {
  const update = {schemaVersion:1,role:'teacher',version:'0.10.0',buildId:'new-build',notes:[{title:'تغییر',description:'توضیح'}]};
  assert.equal(parseReleaseNotice(update,'teacher').version, '0.10.0');
  assert.throws(() => parseReleaseNotice(update,'manager'));
  t.mock.method(globalThis,'fetch',async () => new Response(JSON.stringify(update),{status:200}));
  assert.equal(await fetchReleaseNotice('teacher','new-build'),null);
  assert.equal((await fetchReleaseNotice('teacher','old-build'))?.buildId,'new-build');
});

import { collectPages } from '../index.ts';
test('administrative selectors collect every page, preserving query parameters', async () => {
  const calls: string[]=[];
  async function fake<R>(path:string): Promise<R> {
    calls.push(path);
    const page=Number(new URL('https://api.example.test/'+path).searchParams.get('page'));
    return {data:[{id:page}],last_page:3} as R;
  }
  assert.deepEqual(await collectPages<{id:number}>(fake,'staff?active=1'),[{id:1},{id:2},{id:3}]);
  assert.deepEqual(calls,['staff?active=1&page=1','staff?active=1&page=2','staff?active=1&page=3']);
});
