<template>
  <main class="fullscreen flex flex-center q-pa-md text-center">
    <div><h1 class="text-h4">{{ $t('notFound') }}</h1>
      <q-btn color="primary" to="/" :label="$t('home')" />
    </div>
  </main>
</template>
