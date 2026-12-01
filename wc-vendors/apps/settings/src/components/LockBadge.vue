<script setup lang="ts">
import { i18n } from '@/helpers/i18n'
import LockIcon from './LockIcon.vue'
</script>

<template>
  <span class="wcv-settings-lock"><LockIcon /><span class="screen-reader-text">{{ i18n('locked') }}</span></span>
</template>
