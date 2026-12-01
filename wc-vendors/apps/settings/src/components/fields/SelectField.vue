<script setup lang="ts">
import { computed } from 'vue'
import type { SettingsField } from '@/types/settings.types'
import { toChoices } from './options'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()

const choices = computed(() => toChoices(props.field))

// A stored value that is not an option shows the default, like the front end uses.
const shown = computed(() => {
  const isChoice = (value: unknown): boolean => choices.value.some(choice => choice.value === String(value))

  if (props.modelValue !== null && props.modelValue !== undefined && isChoice(props.modelValue)) {
    return String(props.modelValue)
  }
  return isChoice(props.field.default) ? String(props.field.default) : undefined
})
</script>

<template>
  <a-select
    :id="field.id"
    class="wcv-settings-control"
    :value="shown"
    :options="choices"
    @update:value="$emit('update:modelValue', $event)"
  />
</template>
