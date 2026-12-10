<script setup lang="ts">
import { useRuntimeConfigStore } from '@/stores/runtime-config';
const state = useRuntimeConfigStore();
function retry() { window.location.reload(); }
</script>

<template>
  <q-page class="flex flex-center q-pa-md">
    <q-card flat bordered class="foundation-card q-pa-lg">
      <h1 class="text-h5 q-mt-none">{{ $t('appName') }}</h1>
      <p>{{ $t('slogan') }}</p>
      <q-banner v-if="state.failed" class="bg-orange-1 text-dark" role="alert">
        {{ $t('configError') }}
        <template #action><q-btn flat :label="$t('retry')" @click="retry" /></template>
      </q-banner>
      <p v-else-if="state.config">{{ $t('setup') }}</p>
      <p v-else>{{ $t('loading') }}</p>
    </q-card>
  </q-page>
</template>
