<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { SettingsField } from '@/types/settings.types'
import TextareaField from './TextareaField.vue'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()

const textarea = ref<HTMLTextAreaElement | null>(null)

// wp.editor comes from wp_enqueue_editor(). Without it, use the plain textarea.
const hasEditor = typeof window.wp?.editor?.initialize === 'function'

const current = (): string => window.wp.editor.getContent(props.field.id) ?? ''

// TinyMCE rewrites HTML (autop and removep), so compare the normalized form.
const normalize = (value: unknown): string => window.wp.editor.removep(window.wp.editor.autop(String(value ?? '')))

// The value from outside (load, discard, save). Same content sends it back as is, so the field is not dirty.
let synced = String(props.modelValue ?? '')
let lastEmitted: string | null = null
// TinyMCE's own form of synced. Content equal to it is not an edit.
let baseline: string | null = null
let timer: number | undefined

const emitChange = (): void => {
  window.clearTimeout(timer)
  const value = current()
  const unchanged = normalize(value) === normalize(synced) ||
    (baseline !== null && normalize(value) === normalize(baseline))
  const next = unchanged ? synced : value

  if (next !== String(props.modelValue ?? '')) {
    lastEmitted = next
    emit('update:modelValue', next)
  }
}

// Typing fires input on each key. Wait a little, so undo keeps whole words.
const emitSoon = (): void => {
  window.clearTimeout(timer)
  timer = window.setTimeout(emitChange, 300)
}

onMounted(() => {
  if (!hasEditor || textarea.value === null) {
    return
  }

  textarea.value.value = synced
  // Quicktags buttons fire change, typing in the Code tab fires input.
  textarea.value.addEventListener('input', emitChange)
  textarea.value.addEventListener('change', emitChange)

  const hasTinymce = typeof window.tinymce !== 'undefined'

  window.wp.editor.initialize(props.field.id, {
    // TinyMCE changes the HTML on load. Listen only after init, so a load does not count as an edit.
    tinymce: hasTinymce
      ? {
          // Match wp_editor() on the old screen: saved HTML has no <p> tags.
          wpautop: true,
          indent: false,
          content_style: 'body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 14px; }',
          setup: (editor: any) => {
            editor.on('init', () => {
              baseline = current()
              editor.on('input', emitSoon)
              editor.on('change undo redo blur', emitChange)
            })
          }
        }
      : false,
    quicktags: true,
    mediaButtons: false
  })
})

// Discard and save can change the value from outside.
watch(() => props.modelValue, value => {
  if (!hasEditor || value === lastEmitted) {
    return
  }

  const previous = synced
  synced = String(value ?? '')
  const editor = window.tinymce?.get(props.field.id)
  const isVisual = editor !== undefined && editor !== null && !editor.isHidden()

  if (normalize(synced) === normalize(current())) {
    baseline = isVisual ? current() : baseline
    return
  }

  if (isVisual) {
    editor.setContent(window.wp.editor.autop(synced))
    baseline = current()
  } else if (textarea.value !== null) {
    textarea.value.value = synced
    // The old baseline still matches when the value did not change.
    if (synced !== previous) {
      baseline = null
    }
  }
})

onBeforeUnmount(() => {
  window.clearTimeout(timer)
  if (hasEditor) {
    window.wp.editor.remove(props.field.id)
  }
})
</script>

<template>
  <div v-if="hasEditor">
    <textarea
      :id="field.id"
      ref="textarea"
      rows="10"
    />
  </div>
  <TextareaField
    v-else
    :field="field"
    :model-value="modelValue"
    @update:model-value="emit('update:modelValue', $event)"
  />
</template>
