<script setup lang="ts">
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()
</script>

<template>
  <a-input
    :id="field.id"
    class="wcv-settings-control"
    :class="{ 'wcv-settings-control--short': Boolean(field.suffix) }"
    :placeholder="field.placeholder || undefined"
    :suffix="field.suffix || undefined"
    :value="(modelValue ?? '') as string"
    @update:value="$emit('update:modelValue', $event)"
  />
</template>
