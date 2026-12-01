<script setup lang="ts">
import { computed } from 'vue'
import { i18n } from '@/helpers/i18n'
import { useFieldAction } from '@/helpers/use-field-action'
import { useSettingsStore } from '@/stores/settings.store'
import type { SettingsField } from '@/types/settings.types'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()

const store = useSettingsStore()
const { running, status, message, run } = useFieldAction(props.field)

// The handler uses the saved settings, so unsaved edits must be saved first.
const isDirty = computed(() => store.isDirty(props.field.page))
const lastStatus = computed(() => (typeof props.modelValue === 'string' ? props.modelValue : ''))
</script>

<template>
  <div class="wcv-settings-action">
    <a-button
      :id="field.id"
      :loading="running"
      :disabled="isDirty"
      @click="run"
    >
      {{ i18n('action_run') }}
    </a-button>
    <div
      class="wcv-settings-action__status"
      :class="`wcv-settings-action__status--${status}`"
      role="status"
    >
      <template v-if="isDirty">
        {{ i18n('action_dirty') }}
      </template>
      <template v-else-if="message !== ''">
        {{ message }}
      </template>
    </div>
    <div
      v-if="lastStatus !== ''"
      class="wcv-settings-action__last"
    >
      {{ lastStatus }}
    </div>
  </div>
</template>

<style>
.wcv-settings-action__status,
.wcv-settings-action__last {
  margin-top: 6px;
  font-size: 12.5px;
  color: var(--wcv-muted);
}

.wcv-settings-action__status:empty {
  display: none;
}

.wcv-settings-action__status--success {
  color: #1f7a3a;
}

.wcv-settings-action__status--error {
  color: var(--wcv-err);
}
</style>
