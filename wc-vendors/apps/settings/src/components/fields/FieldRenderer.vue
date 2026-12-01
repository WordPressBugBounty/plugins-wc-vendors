<script setup lang="ts">
import { computed } from 'vue'
import type { SettingsField } from '@/types/settings.types'
import { resolveFieldType } from './field-types'
import UnsupportedField from './UnsupportedField.vue'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: unknown] }>()

const component = computed(() => resolveFieldType(props.field.type) ?? UnsupportedField)
</script>

<template>
  <component
    :is="component"
    :field="field"
    :model-value="modelValue"
    @update:model-value="$emit('update:modelValue', $event)"
  />
</template>
