<script setup lang="ts">
import { computed, ref } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import type { MatrixGroup, MatrixRow, SettingsField } from '@/types/settings.types'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: Record<string, boolean>] }>()

type Column = 'show' | 'required'

const groups = computed<MatrixGroup[]>(() => (Array.isArray(props.field.options) ? props.field.options as MatrixGroup[] : []))

// PHP sends an empty array as []. A value that is not a plain object means all off.
const values = computed<Record<string, boolean>>(() => {
  const value = props.modelValue
  return typeof value === 'object' && value !== null && !Array.isArray(value) ? value as Record<string, boolean> : {}
})

const columnsOf = (group: MatrixGroup): Column[] => (group.required_column ? ['show', 'required'] : ['show'])

const keyOf = (row: MatrixRow, column: Column): string | null => (column === 'show' ? row.show_key : row.required_key)

const cellLabel = (row: MatrixRow, column: Column): string => {
  return sprintf(i18n(column === 'show' ? 'matrix_show_cell' : 'matrix_req_cell'), row.label)
}

// A hidden field cannot be required. A preview row has no show key and is never off this way.
const isOff = (row: MatrixRow, column: Column): boolean => {
  return column === 'required' && row.show_key !== null && values.value[row.show_key] !== true
}

const isLocked = (row: MatrixRow, column: Column): boolean => keyOf(row, column) === null || isOff(row, column)

const onToggle = (row: MatrixRow, column: Column, checked: unknown): void => {
  const key = keyOf(row, column)

  // A locked cell never changes.
  if (key === null || isOff(row, column)) {
    return
  }

  const next = { ...values.value, [key]: checked === true }

  // Hide a field: it is not required any more.
  if (column === 'show' && checked !== true && row.required_key !== null) {
    next[row.required_key] = false
  }
  emit('update:modelValue', next)
}

// Roving focus: one cell per group table is in the Tab order.
const active = ref<Record<number, { row: number, col: number }>>({})

const isActive = (groupIndex: number, row: number, col: number): boolean => {
  const cell = active.value[groupIndex] ?? { row: 0, col: 0 }
  return cell.row === row && cell.col === col
}

const onFocusIn = (groupIndex: number, event: FocusEvent): void => {
  const cell = (event.target as HTMLElement).closest<HTMLElement>('[data-row]')

  if (cell !== null) {
    active.value = { ...active.value, [groupIndex]: { row: Number(cell.dataset.row), col: Number(cell.dataset.col) } }
  }
}

const MOVES: Record<string, [number, number]> = {
  ArrowUp: [-1, 0],
  ArrowDown: [1, 0],
  ArrowLeft: [0, -1],
  ArrowRight: [0, 1]
}

// Capture phase, so the switch never sees the arrow keys (it toggles on Left and Right).
const onKeyDown = (groupIndex: number, group: MatrixGroup, event: KeyboardEvent): void => {
  const move = MOVES[event.key]

  if (move === undefined) {
    return
  }
  event.preventDefault()
  event.stopPropagation()

  const current = active.value[groupIndex] ?? { row: 0, col: 0 }
  const table = event.currentTarget as HTMLElement
  let row = current.row
  let col = current.col
  let target: HTMLElement | null = null

  // A row with no required option has an empty cell. Step past it.
  do {
    row += move[0]
    col += move[1]
    if (row < 0 || row >= group.rows.length || col < 0 || col >= columnsOf(group).length) {
      break
    }
    target = table.querySelector<HTMLElement>(`[data-row="${row}"][data-col="${col}"]`)
  } while (target === null)

  target?.focus()
}
</script>

<template>
  <div
    :id="field.id"
    class="wcv-settings-matrix"
    role="group"
    :aria-labelledby="`${field.id}-label`"
  >
    <span
      :id="`${field.id}-required-off`"
      hidden
    >{{ i18n('matrix_req_off') }}</span>
    <details
      v-for="(group, groupIndex) in groups"
      :key="groupIndex"
      class="wcv-settings-matrix__group"
      :open="groupIndex === 0"
    >
      <summary class="wcv-settings-matrix__head">
        <span class="wcv-settings-matrix__title">{{ group.label }}</span>
      </summary>
      <table
        class="wcv-settings-matrix__table"
        :aria-label="group.label"
        @keydown.capture="onKeyDown(groupIndex, group, $event)"
        @focusin="onFocusIn(groupIndex, $event)"
      >
        <thead>
          <tr>
            <th scope="col">
              {{ i18n('matrix_field') }}
            </th>
            <th scope="col">
              {{ i18n('matrix_show') }}
            </th>
            <th
              v-if="group.required_column"
              scope="col"
            >
              {{ i18n('matrix_required') }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, rowIndex) in group.rows"
            :key="rowIndex"
          >
            <th scope="row">
              {{ row.label }}
            </th>
            <td
              v-for="(column, colIndex) in columnsOf(group)"
              :key="column"
            >
              <!-- A row of a real matrix can have no required option. A preview row has no key at all. -->
              <a-switch
                v-if="keyOf(row, column) !== null || row.show_key === null"
                size="small"
                :class="{ 'is-locked': isLocked(row, column) }"
                :checked="!isLocked(row, column) && values[keyOf(row, column) as string] === true"
                :aria-label="cellLabel(row, column)"
                :aria-disabled="isLocked(row, column) ? 'true' : undefined"
                :aria-describedby="isOff(row, column) ? `${field.id}-required-off` : undefined"
                :tabindex="isActive(groupIndex, rowIndex, colIndex) ? 0 : -1"
                :data-row="rowIndex"
                :data-col="colIndex"
                @update:checked="onToggle(row, column, $event)"
              />
              <span
                v-else
                class="screen-reader-text"
              >{{ i18n('matrix_no_option') }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </details>
  </div>
</template>
