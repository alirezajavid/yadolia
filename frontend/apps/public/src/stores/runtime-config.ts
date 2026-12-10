import { defineStore } from 'pinia';
import { ref } from 'vue';
import type { RuntimeConfig } from '@yadolia/runtime-config';

export const useRuntimeConfigStore = defineStore('runtime-config', () => {
  const config = ref<RuntimeConfig | null>(null);
  const failed = ref(false);
  return { config, failed };
});
