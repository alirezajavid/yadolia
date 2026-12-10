import { defineBoot } from '#q-app';
import { loadRuntimeConfig } from '@yadolia/runtime-config';
import { useRuntimeConfigStore } from '@/stores/runtime-config';

export default defineBoot(async ({ store }) => {
  const state = useRuntimeConfigStore(store);
  try {
    state.config = await loadRuntimeConfig('teacher');
  } catch {
    state.failed = true;
  }
});
