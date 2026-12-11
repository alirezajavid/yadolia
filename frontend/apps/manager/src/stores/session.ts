import { defineStore } from 'pinia';
import { ref } from 'vue';
import { setCssVar } from 'quasar';
import { ApiError, createRoleClient } from '@yadolia/runtime-config';
import { useRuntimeConfigStore } from '@/stores/runtime-config';
export const {api, resetCsrf} = createRoleClient(() => useRuntimeConfigStore().config);
type School = {name: string; branding: {display_name: string; primary: string; secondary: string} | null};
export const useSessionStore = defineStore('session', () => {
  const me = ref<{name:string; must_change_password:boolean} | null>(null);
  const rows = ref<{id:string; name:string}[]>([]);
  const school = ref<School | null>(null);
  const busy = ref(false);
  const ready = ref(false);
  const error = ref('');
  function reset() { me.value = null; rows.value = []; school.value = null; setCssVar('primary', '#4d45ba'); setCssVar('secondary', '#26a69a'); }
  async function run(fn: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true; error.value = '';
    try { await fn(); }
    catch (e) { error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد.'; if (e instanceof ApiError && e.status === 401) { reset(); resetCsrf(); } }
    finally { busy.value = false; ready.value = true; }
  }
  async function load() {
    me.value = await api('me');
    if (me.value?.must_change_password) return;
    school.value = await api<School>('school');
    if (school.value.branding) {
      const {primary, secondary} = school.value.branding;
      if (/^#[0-9a-f]{6}$/i.test(primary)) setCssVar('primary', primary);
      if (/^#[0-9a-f]{6}$/i.test(secondary)) setCssVar('secondary', secondary);
    }
    rows.value = (await api<{data: {id:string; name:string}[]}>('classrooms')).data;
  }
  async function init() {
    await run(async () => { try { await load(); } catch (e) { if (!(e instanceof ApiError && e.status === 401)) throw e; reset(); } });
  }
  async function login(username: string, password: string, school_id: string) {
    await run(async () => { await api('login','POST',{username,password,school_id:school_id || null}); await load(); });
  }
  async function changePassword(current_password:string, password:string, password_confirmation:string) {
    await run(async () => { await api('account/password','PATCH',{current_password,password,password_confirmation}); reset(); resetCsrf(); });
  }
  async function logout() { await run(async () => { await api('logout','POST',[]); reset(); }); }
  return {me, rows, school, busy, ready, error, init, login, changePassword, logout};
});
