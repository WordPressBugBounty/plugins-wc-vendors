<script setup lang="ts">
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()
</script>

<template>
  <a-textarea
    :id="field.id"
    class="wcv-settings-control"
    :value="(modelValue ?? '') as string"
    :auto-size="{ minRows: 3, maxRows: 10 }"
    @update:value="$emit('update:modelValue', $event)"
  />
</template>
