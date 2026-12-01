<script setup lang="ts">
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()
</script>

<template>
  <a-input
    :id="field.id"
    type="email"
    class="wcv-settings-control"
    :value="(modelValue ?? '') as string"
    @update:value="$emit('update:modelValue', $event)"
  />
</template>
