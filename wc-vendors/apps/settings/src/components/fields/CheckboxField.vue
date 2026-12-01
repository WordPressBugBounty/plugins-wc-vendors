<script setup lang="ts">
import type { SettingsField } from '@/types/settings.types'

defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: boolean] }>()
</script>

<template>
  <!-- A locked preview shows off, so it does not look active. -->
  <a-switch
    :id="field.id"
    :checked="modelValue === true && !field.flags.includes('locked')"
    :aria-label="field.label"
    @update:checked="$emit('update:modelValue', $event === true)"
  />
</template>
