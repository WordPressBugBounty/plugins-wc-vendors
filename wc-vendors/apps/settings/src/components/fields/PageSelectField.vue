<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { searchPages } from '@/api/SettingsAPI'
import type { PageOption } from '@/api/SettingsAPI'
import { i18n } from '@/helpers/i18n'
import type { SettingsField } from '@/types/settings.types'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const options = ref<Array<{ value: string, label: string }>>([])
const isLoading = ref<boolean>(false)
const loadFailed = ref<boolean>(false)
let timer: number | undefined

const toOptions = (pages: PageOption[]): Array<{ value: string, label: string }> =>
  pages.map(page => ({ value: String(page.id), label: page.title !== '' ? page.title : `#${page.id}` }))

// Keep the current page in the list, so its title shows after a search.
const merge = (next: Array<{ value: string, label: string }>): void => {
  const current = options.value.find(option => option.value === String(props.modelValue))
  options.value = current !== undefined && !next.some(option => option.value === current.value) ? [current, ...next] : next
}

let requestId = 0

// Only the latest search may write the options, so a slow old response is dropped.
const load = async (search: string): Promise<void> => {
  const id = ++requestId
  isLoading.value = true

  try {
    const pages = await searchPages(search)

    if (id !== requestId) {
      return
    }

    merge(toOptions(pages))
    loadFailed.value = false
  } catch {
    if (id === requestId) {
      loadFailed.value = true
    }
  } finally {
    if (id === requestId) {
      isLoading.value = false
    }
  }
}

const onSearch = (search: string): void => {
  window.clearTimeout(timer)
  timer = window.setTimeout(() => {
    load(search).catch(() => {})
  }, 300)
}

onMounted(async () => {
  const id = Number(props.modelValue)

  if (id > 0) {
    try {
      options.value = toOptions(await searchPages('', [id]))
    } catch {
      loadFailed.value = true
    }

    if (options.value.length === 0) {
      options.value = [{ value: String(id), label: `#${id}` }]
    }
  }

  await load('')
})

onBeforeUnmount(() => {
  window.clearTimeout(timer)
})
</script>

<template>
  <div class="wcv-settings-page-select">
    <a-select
      :id="field.id"
      class="wcv-settings-control"
      show-search
      allow-clear
      :filter-option="false"
      :loading="isLoading"
      :placeholder="i18n('select_page')"
      :value="modelValue === '' || modelValue === null || modelValue === undefined || modelValue === '0' ? undefined : String(modelValue)"
      :options="options"
      @search="onSearch"
      @update:value="emit('update:modelValue', $event === undefined || $event === null ? '' : String($event))"
    />
    <div
      v-if="loadFailed"
      class="wcv-settings-field-error"
    >
      {{ i18n('pages_failed') }}
    </div>
  </div>
</template>
