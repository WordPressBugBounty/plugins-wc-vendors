<script setup lang="ts">
import { computed } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import type { SettingsField } from '@/types/settings.types'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()
defineEmits<{ 'update:modelValue': [value: string] }>()

const text = computed(() => String(props.modelValue ?? ''))

// The native picker accepts only #rrggbb.
const swatch = computed(() => (/^#[0-9a-f]{6}$/i.test(text.value) ? text.value : '#000000'))
</script>

<template>
  <div class="wcv-settings-color">
    <input
      type="color"
      :value="swatch"
      :aria-label="sprintf(i18n('color_pick'), field.label)"
      @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value)"
    >
    <a-input
      :id="field.id"
      class="wcv-settings-control"
      :value="text"
      @update:value="$emit('update:modelValue', $event)"
    />
  </div>
</template>
