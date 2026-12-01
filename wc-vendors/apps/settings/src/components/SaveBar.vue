<script setup lang="ts">
import { computed } from 'vue'
import { message } from 'ant-design-vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import { useSettingsStore } from '@/stores/settings.store'

const store = useSettingsStore()

const isVisible = computed(() => store.activePage !== '' && (store.isDirty(store.activePage) || store.saveError !== null))

const errorText = computed(() => {
  switch (store.saveError) {
    case 'network':
    case 'server':
      return i18n('save_failed')
    case 'permission':
      return i18n('no_permission')
    case 'invalid':
      return i18n('save_invalid')
    default:
      return ''
  }
})

const canRetry = computed(() => store.saveError === 'network' || store.saveError === 'server')

const save = async (): Promise<void> => {
  const result = await store.save(store.activePage)

  if (result === null) {
    return
  }

  // Keep the messages below the WordPress admin bar.
  const adminBarBottom = document.getElementById('wpadminbar')?.getBoundingClientRect().bottom ?? 0
  message.config({ top: `${Math.max(adminBarBottom, 0) + 8}px` })

  message.success(i18n('saved'))

  if (result.skipped.length > 0) {
    message.warning(i18n('skipped'))
  }

  Object.keys(result.forced ?? {}).forEach(id => {
    message.info(sprintf(i18n('forced'), store.fieldsById[id]?.label ?? id))
  })
}
</script>

<template>
  <div
    v-if="isVisible"
    class="wcv-settings-savebar"
    role="region"
    :aria-label="i18n('unsaved')"
  >
    <span
      v-if="errorText === ''"
      class="wcv-settings-savebar__text"
    >{{ i18n('unsaved') }}</span>
    <span
      v-else
      class="wcv-settings-savebar__error"
      role="alert"
      :data-error="store.saveError"
    >{{ errorText }}</span>
    <a-button
      :disabled="store.isSaving"
      @click="store.discard(store.activePage)"
    >
      {{ i18n('discard') }}
    </a-button>
    <a-button
      type="primary"
      class="wcv-settings-savebar__save"
      :loading="store.isSaving"
      :disabled="!store.isDirty(store.activePage)"
      @click="save"
    >
      {{ canRetry ? i18n('retry') : i18n('save') }}
    </a-button>
  </div>
</template>
