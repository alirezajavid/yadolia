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
