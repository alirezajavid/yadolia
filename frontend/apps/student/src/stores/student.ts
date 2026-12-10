import { defineStore } from 'pinia';
import { ref } from 'vue';
import { api, ApiError, resetCsrf, ulid } from '@/services/api';

type Student = { name: string };
type Assignment = { id: string; title: string; starts_at: string; due_at: string | null };
type Stage = { id: string; title: string; unlocked_at: string | null; passed_at: string | null };
type Item = { id: string; position: number; kind: string; prompt: { text: string; options?: {id: string; text: string}[]; items?: {id: string; text: string}[]; operation?: string } };
type Reward = {stars: number; coins: number};
type RewardSummary = Reward & {badges: string[]};
type Result = { game_score: number; reward?: Reward | null; accuracy_bp?: number; educational_bp?: number };
type Next = { state: string; item?: Item; total?: number } & Partial<Result>;
type Event = { schemaVersion: number; eventId: string; sessionId: string; type: string; payload: {answer: Record<string, unknown>} | []; itemId?: string };

export const useStudentStore = defineStore('student', () => {
  const me = ref<Student | null>(null);
  const assignments = ref<Assignment[]>([]);
  const rewards = ref<RewardSummary | null>(null);
  const recommended = ref<{id: string; title: string}[]>([]);
  const stages = ref<Stage[]>([]);
  const assignment = ref<Assignment | null>(null);
  const sessionId = ref('');
  const item = ref<Item | null>(null);
  const total = ref(0);
  const result = ref<Result | null>(null);
  const feedback = ref('');
  const ready = ref(false);
  const busy = ref(false);
  const error = ref('');
  let pending: Event | null = null;
  let startKey = '';
  let startingStage = '';
  let interrupted = false;

  async function run(action: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true; error.value = '';
    try { await action(); }
    catch (e) {
      error.value = e instanceof ApiError ? e.message : 'ارتباط با سامانه برقرار نشد. دوباره تلاش کن.';
      if (e instanceof ApiError && e.status === 401) { clear(); me.value = null; resetCsrf(); }
    } finally { busy.value = false; ready.value = true; }
  }
  function clear() {
    assignments.value = []; rewards.value = null; stages.value = []; recommended.value = []; assignment.value = null;
    sessionId.value = ''; item.value = null; result.value = null; feedback.value = '';
    pending = null; startKey = ''; startingStage = ''; interrupted = false;
  }
  async function load() {
    me.value = await api<Student>('me');
    assignments.value = (await api<{data: Assignment[]}>('assignments')).data;
    recommended.value = await api('recommended-assignments');
    rewards.value = await api<RewardSummary>('rewards');
  }
  async function init(token: string | null) {
    await run(async () => {
      if (token) await api('exchange', 'POST', { token });
      try { await load(); }
      catch (e) { if (!(e instanceof ApiError && e.status === 401)) throw e; }
    });
  }
  async function login(username: string, password: string, school_id: string) {
    await run(async () => { await api('login', 'POST', {username, password, school_id: school_id || null}); await load(); });
  }
  async function logout() { await run(async () => { await api('logout', 'POST', []); clear(); me.value = null; }); }
  async function select(a: Assignment) {
    await run(async () => {
      stages.value = await api('assignments/' + a.id + '/stages');
      assignment.value = a; sessionId.value = ''; item.value = null; result.value = null;
      pending = null; startKey = ''; startingStage = ''; feedback.value = '';
    });
  }
  async function sendPending() {
    if (!pending) return;
    const response = await api<{display?: {correct?: boolean}; state?: string; game_score?: number; reward?: Reward | null; accuracy_bp?: number; educational_bp?: number}>('sessions/' + sessionId.value + '/events', 'POST', pending);
    pending = null;
    if (response.state === 'completed') {
      result.value = {game_score: response.game_score ?? 0, reward: response.reward ?? null, ...(response.accuracy_bp === undefined ? {} : {accuracy_bp: response.accuracy_bp}), ...(response.educational_bp === undefined ? {} : {educational_bp: response.educational_bp})};
      item.value = null; feedback.value = '';
    } else {
      feedback.value = response.display?.correct === true ? 'آفرین! پاسخ درست بود.' : response.display?.correct === false ? 'خوب تلاش کردی؛ ادامه بده!' : 'عالیه، ادامه بده!';
      item.value = null;
    }
  }
  async function next() {
    const n = await api<Next>('sessions/' + sessionId.value + '/next', 'POST', []);
    feedback.value = ''; interrupted = false;
    if (n.state === 'active' && n.item) { item.value = n.item; total.value = n.total ?? 0; }
    else if (n.state === 'completed') { result.value = n as Result; item.value = null; }
    else if (n.state === 'ready_to_complete') {
      pending = {schemaVersion: 1, eventId: ulid(), sessionId: sessionId.value, type: 'session.complete_requested', payload: []};
      await sendPending();
    }
  }
  async function start(stage: Stage) {
    await run(async () => {
      if (!assignment.value) return;
      if (startingStage !== stage.id) { startingStage = stage.id; startKey = ulid(); }
      const s = await api<{id: string}>('assignments/' + assignment.value.id + '/sessions', 'POST', {stage_id: stage.id, request_id: startKey});
      sessionId.value = s.id; startKey = ''; startingStage = ''; result.value = null; pending = null;
      await next();
    });
  }
  async function markInterrupted() {
    if (!interrupted || !item.value) return;
    await api('sessions/' + sessionId.value + '/events', 'POST', {schemaVersion: 1, eventId: ulid(), sessionId: sessionId.value, itemId: item.value.id, type: 'activity.paused', payload: []});
    interrupted = false;
  }
  function noteInterruption() { if (item.value) interrupted = true; }
  async function submit(answer: Record<string, unknown>) {
    await run(async () => {
      if (!item.value) return;
      if (!pending) {
        await markInterrupted();
        pending = {schemaVersion: 1, eventId: ulid(), sessionId: sessionId.value, itemId: item.value.id, type: 'answer.submitted', payload: {answer}};
      }
      await sendPending();
    });
  }
  async function advance() { await run(async () => { if (pending) await sendPending(); else await next(); }); }
  async function home() { await run(async () => { clear(); await load(); }); }
  return {me, assignments, rewards, recommended, stages, assignment, sessionId, item, total, result, feedback, ready, busy, error, init, login, logout, select, start, submit, advance, home, noteInterruption};
});
