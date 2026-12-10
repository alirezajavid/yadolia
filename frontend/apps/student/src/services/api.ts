import { useRuntimeConfigStore } from '@/stores/runtime-config';
import { createRoleClient } from '@yadolia/runtime-config';
export { ApiError, ulid } from '@yadolia/runtime-config';
export const { api, resetCsrf } = createRoleClient(() => useRuntimeConfigStore().config);
