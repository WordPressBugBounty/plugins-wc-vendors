<script setup lang="ts">
import { defineAsyncComponent } from 'vue'

const SettingsShell = defineAsyncComponent(() => import('./components/SettingsShell.vue'))
const theme = { token: { colorPrimary: '#005580' } }
</script>

<template>
  <a-config-provider :theme="theme">
    <div class="wcv-settings-app">
      <SettingsShell />
    </div>
  </a-config-provider>
</template>
