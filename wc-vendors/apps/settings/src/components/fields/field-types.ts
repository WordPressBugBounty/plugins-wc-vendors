// FieldRenderer type map. Each field type registers its component here, so the shell never changes.
import type { Component } from 'vue'
import type { FieldType, SettingsField } from '@/types/settings.types'

// Props every field component receives. Emit `update:modelValue` with the new value.
export interface FieldComponentProps {
  field: SettingsField
  modelValue: unknown
}

const fieldTypes = new Map<FieldType, Component>()

export const registerFieldType = (type: FieldType, component: Component): void => {
  fieldTypes.set(type, component)
}

export const resolveFieldType = (type: FieldType): Component | undefined => {
  return fieldTypes.get(type)
}
