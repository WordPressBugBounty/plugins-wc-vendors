<script setup lang="ts">
import { computed } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import type { SettingsField } from '@/types/settings.types'

// The stored value is the image URL, as the old settings screen stores it.
const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const url = computed(() => String(props.modelValue ?? ''))

// Show only http and https images.
const preview = computed(() => (/^https?:\/\//i.test(url.value) ? url.value : ''))

// wp.media comes from wp_enqueue_media().
const hasMedia = typeof window.wp?.media === 'function'

// One media frame per field, made on the first click.
let frame: any = null

const choose = (): void => {
  if (frame === null) {
    frame = window.wp.media({ title: props.field.label, multiple: false, library: { type: 'image' } })

    frame.on('select', () => {
      const image = frame.state().get('selection').first()?.toJSON()

      if (image?.url) {
        emit('update:modelValue', String(image.url))
      }
    })
  }
  frame.open()
}
</script>

<template>
  <div class="wcv-settings-image">
    <img
      v-if="preview !== ''"
      :src="preview"
      alt=""
    >
    <div class="wcv-settings-image__actions">
      <a-button
        :id="field.id"
        :disabled="!hasMedia"
        :aria-label="sprintf(i18n('image_choose_for'), field.label)"
        @click="choose"
      >
        {{ i18n('image_choose') }}
      </a-button>
      <a-button
        v-if="url !== ''"
        :aria-label="sprintf(i18n('image_remove_for'), field.label)"
        @click="emit('update:modelValue', '')"
      >
        {{ i18n('image_remove') }}
      </a-button>
    </div>
  </div>
</template>
