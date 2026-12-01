<script setup lang="ts">
import { computed, ref } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import { searchIndex } from '@/helpers/search-index'
import type { SearchEntry } from '@/types/settings.types'

const props = defineProps<{ entries: SearchEntry[] }>()
const emit = defineEmits<{ pick: [entry: SearchEntry] }>()

const query = ref<string>('')
const isOpen = ref<boolean>(false)
const highlight = ref<number>(0)

const results = computed(() => searchIndex(props.entries, query.value))

const LIST_ID = 'wcv-settings-search-results'

const optionId = (index: number): string => `${LIST_ID}-${index}`

// Text for the live region, so screen readers hear the result count.
const status = computed(() => {
  if (!isOpen.value) {
    return ''
  }
  return results.value.length === 0 ? i18n('no_results') : sprintf(i18n('results_count'), results.value.length)
})

const onInput = (value: string): void => {
  query.value = value
  highlight.value = 0
  isOpen.value = value.trim() !== ''
}

const pick = (entry: SearchEntry | undefined): void => {
  if (entry === undefined) {
    return
  }
  isOpen.value = false
  query.value = ''
  emit('pick', entry)
}

const onKeydown = (event: KeyboardEvent): void => {
  if (!isOpen.value) {
    return
  }

  if (event.key === 'ArrowDown') {
    event.preventDefault()
    highlight.value = Math.min(highlight.value + 1, results.value.length - 1)
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    highlight.value = Math.max(highlight.value - 1, 0)
  } else if (event.key === 'Enter') {
    event.preventDefault()
    pick(results.value[highlight.value])
  } else if (event.key === 'Escape') {
    isOpen.value = false
  }
}

// Wait for a click on a result before closing.
const onBlur = (): void => {
  window.setTimeout(() => {
    isOpen.value = false
  }, 150)
}
</script>

<template>
  <div class="wcv-settings-search">
    <a-input
      class="wcv-settings-search__input"
      allow-clear
      :value="query"
      :placeholder="i18n('search')"
      :aria-label="i18n('search')"
      role="combobox"
      aria-haspopup="listbox"
      aria-autocomplete="list"
      :aria-expanded="isOpen"
      :aria-controls="isOpen ? LIST_ID : undefined"
      :aria-activedescendant="isOpen && results.length > 0 ? optionId(highlight) : undefined"
      autocomplete="off"
      @update:value="onInput"
      @keydown="onKeydown"
      @focus="isOpen = query.trim() !== ''"
      @blur="onBlur"
    />
    <div
      v-if="isOpen"
      :id="LIST_ID"
      class="wcv-settings-search__results"
      role="listbox"
    >
      <div
        v-for="(entry, index) in results"
        :id="optionId(index)"
        :key="entry.fieldId"
        role="option"
        :aria-selected="index === highlight"
        class="wcv-settings-search__result"
        :class="{ 'is-highlighted': index === highlight }"
        :data-field="entry.fieldId"
        @mousedown.prevent="pick(entry)"
      >
        <span class="wcv-settings-search__path">{{ entry.path }}</span>
        <span class="wcv-settings-search__label">
          {{ entry.label }}
          <LockBadge v-if="entry.locked" />
        </span>
      </div>
      <div
        v-if="results.length === 0"
        class="wcv-settings-search__empty"
      >
        {{ i18n('no_results') }}
      </div>
    </div>
    <div
      class="screen-reader-text"
      role="status"
    >
      {{ status }}
    </div>
  </div>
</template>
