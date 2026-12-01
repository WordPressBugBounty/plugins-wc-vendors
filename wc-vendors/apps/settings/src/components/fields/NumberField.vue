<script setup lang="ts">
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

// GET values returns numbers as strings. Emit a string so an unchanged value is not dirty.
const onChange = (value: number | string | null): void => {
  emit('update:modelValue', value === null || value === undefined ? '' : String(value))
}
</script>

<template>
  <a-input-number
    :id="field.id"
    class="wcv-settings-control wcv-settings-control--short"
    :placeholder="field.placeholder || undefined"
    :min="field.min === '' || field.min === undefined ? undefined : Number(field.min)"
    :value="modelValue === '' || modelValue === null || modelValue === undefined ? null : Number(modelValue)"
    @update:value="onChange"
  />
</template>
