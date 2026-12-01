<script setup lang="ts">
import { computed } from 'vue'
import type { SettingsField } from '@/types/settings.types'
import { toChoices } from './options'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string[]] }>()

const choices = computed(() => toChoices(props.field))
const selected = computed(() => (Array.isArray(props.modelValue) ? props.modelValue.map(String) : []))
</script>

<template>
  <a-select
    :id="field.id"
    class="wcv-settings-control"
    mode="multiple"
    show-arrow
    :placeholder="field.placeholder || undefined"
    :value="selected"
    :options="choices"
    option-filter-prop="label"
    @update:value="$emit('update:modelValue', $event)"
  />
</template>
