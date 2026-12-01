<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import type { RepeaterColumn, SettingsField } from '@/types/settings.types'

type Row = Record<string, unknown>

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: Row[]] }>()

const columns = computed<RepeaterColumn[]>(() => (Array.isArray(props.field.options) ? props.field.options as RepeaterColumn[] : []))

const rows = computed<Row[]>(() => (Array.isArray(props.modelValue) ? props.modelValue as Row[] : []))

const isEmpty = (value: unknown): boolean => value === '' || value === null || value === undefined

const cellLabel = (column: RepeaterColumn, index: number): string => sprintf(i18n('repeater_cell'), column.label, index + 1)

const choicesOf = (column: RepeaterColumn) => Object.entries(column.choices ?? {}).map(([value, label]) => ({ value, label }))

const setCell = (index: number, key: string, value: unknown): void => {
  emit('update:modelValue', rows.value.map((row, i) => (i === index ? { ...row, [key]: value } : row)))
}

const root = ref<HTMLElement | null>(null)

// Focus the first control of the new row.
const addRow = async (): Promise<void> => {
  emit('update:modelValue', [...rows.value, Object.fromEntries(columns.value.map(column => [column.key, '']))])
  await nextTick()
  root.value?.querySelector<HTMLElement>('tbody tr:last-child :is(input, button)')?.focus()
}

// Focus the Remove button now at this index, else the previous one, else Add row.
const removeRow = async (index: number): Promise<void> => {
  emit('update:modelValue', rows.value.filter((_row, i) => i !== index))
  await nextTick()
  const buttons = root.value?.querySelectorAll<HTMLElement>('.wcv-settings-repeater__remove') ?? []
  const target = buttons[index] ?? buttons[index - 1] ?? root.value?.querySelector<HTMLElement>('.wcv-settings-repeater__add')
  target?.focus()
}
</script>

<template>
  <div
    :id="field.id"
    ref="root"
    class="wcv-settings-repeater"
    role="group"
    :aria-labelledby="`${field.id}-label`"
  >
    <table class="wcv-settings-repeater__table">
      <thead>
        <tr>
          <th
            v-for="column in columns"
            :key="column.key"
            scope="col"
          >
            {{ column.label }}
          </th>
          <th scope="col" />
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(row, index) in rows"
          :key="index"
        >
          <td
            v-for="column in columns"
            :key="column.key"
          >
            <!-- a-select puts aria-label on its wrapper, so name the combobox input with a label. -->
            <label
              v-if="column.type === 'select'"
              class="screen-reader-text"
              :for="`${field.id}-${index}-${column.key}`"
            >{{ cellLabel(column, index) }}</label>
            <!-- GET values returns numbers as strings. Emit a string so an unchanged value is not dirty. -->
            <a-input-number
              v-if="column.type === 'number'"
              :value="isEmpty(row[column.key]) ? null : Number(row[column.key])"
              :aria-label="cellLabel(column, index)"
              @update:value="setCell(index, column.key, isEmpty($event) ? '' : String($event))"
            />
            <a-select
              v-else-if="column.type === 'select'"
              :id="`${field.id}-${index}-${column.key}`"
              class="wcv-settings-repeater__select"
              :value="isEmpty(row[column.key]) ? undefined : String(row[column.key])"
              :options="choicesOf(column)"
              @update:value="setCell(index, column.key, $event)"
            />
            <a-input
              v-else
              :value="isEmpty(row[column.key]) ? '' : String(row[column.key])"
              :aria-label="cellLabel(column, index)"
              @update:value="setCell(index, column.key, $event)"
            />
          </td>
          <td>
            <a-button
              class="wcv-settings-repeater__remove"
              type="link"
              danger
              :aria-label="sprintf(i18n('repeater_remove_at'), index + 1)"
              @click="removeRow(index)"
            >
              {{ i18n('repeater_remove') }}
            </a-button>
          </td>
        </tr>
      </tbody>
    </table>
    <a-button
      class="wcv-settings-repeater__add"
      @click="addRow"
    >
      {{ i18n('repeater_add') }}
    </a-button>
  </div>
</template>
