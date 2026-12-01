<script setup lang="ts">
import { i18n } from '@/helpers/i18n'
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
</script>

<template>
  <span class="wcv-settings-unsupported">{{ i18n('unsupported') }}</span>
</template>
