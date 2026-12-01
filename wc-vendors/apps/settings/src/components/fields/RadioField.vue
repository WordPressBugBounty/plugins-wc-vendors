<script setup lang="ts">
import { computed } from 'vue'
import type { SettingsField } from '@/types/settings.types'
import { toChoices } from './options'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()

const choices = computed(() => toChoices(props.field))
</script>

<template>
  <a-radio-group
    :id="field.id"
    role="radiogroup"
    :value="String(modelValue ?? '')"
    :options="choices"
    :aria-labelledby="`${field.id}-label`"
    @update:value="$emit('update:modelValue', String($event))"
  />
</template>
