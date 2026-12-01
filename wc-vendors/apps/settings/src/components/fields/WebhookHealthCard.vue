<script setup lang="ts">
import { computed } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import { useFieldAction } from '@/helpers/use-field-action'
import type { SettingsField, WebhookHealthRow } from '@/types/settings.types'

const props = defineProps<{ field: SettingsField, modelValue: unknown }>()

const { running, status, message, run } = useFieldAction(props.field)

const rows = computed<WebhookHealthRow[]>(() => (Array.isArray(props.modelValue) ? props.modelValue : []))

// Some WP locales (pt_PT_ao90) are not valid for Intl. Fall back to the browser locale.
const dateLocale = ((): string | undefined => {
  try {
    return Intl.DateTimeFormat.supportedLocalesOf([window.wcv_settings_data.locale])[0]
  } catch {
    return undefined
  }
})()

// Times can come from get_option() as numeric strings or false.
const toTime = (value: unknown): number => Number(value) || 0

// The newer of the two times wins. Neither set means no events yet.
const state = (row: WebhookHealthRow): 'ok' | 'fail' | 'idle' => {
  const success = toTime(row.last_success)
  const failure = toTime(row.last_failure)

  if (success === 0 && failure === 0) {
    return 'idle'
  }

  return success >= failure ? 'ok' : 'fail'
}

const formatTime = (time: unknown): string => {
  const seconds = toTime(time)

  return seconds === 0
    ? i18n('health_never')
    : new Date(seconds * 1000).toLocaleString(dateLocale)
}
</script>

<template>
  <div
    :id="field.id"
    class="wcv-settings-health"
    tabindex="-1"
  >
    <p
      v-if="rows.length === 0"
      class="wcv-settings-health__empty"
    >
      {{ i18n('health_empty') }}
    </p>
    <div
      v-for="row in rows"
      :key="row.id"
      class="wcv-settings-health__row"
      :data-endpoint="row.id"
    >
      <span
        class="wcv-settings-health__dot"
        :class="`wcv-settings-health__dot--${state(row)}`"
        aria-hidden="true"
      />
      <div>
        <strong>{{ row.label }}</strong>
        <span class="wcv-settings-health__state">{{ i18n(`health_${state(row)}`) }}</span>
        <div class="wcv-settings-health__times">
          {{ sprintf(i18n('health_success'), formatTime(row.last_success)) }}
          ·
          {{ sprintf(i18n('health_failure'), formatTime(row.last_failure)) }}
        </div>
        <div
          v-if="state(row) === 'fail' && typeof row.last_error === 'string' && row.last_error !== ''"
          class="wcv-settings-health__error"
        >
          {{ row.last_error }}
        </div>
      </div>
    </div>
    <div
      v-if="field.action !== ''"
      class="wcv-settings-health__actions"
    >
      <!-- Refresh reads webhook state, not page values, so unsaved edits do not block it. -->
      <a-button
        size="small"
        :loading="running"
        @click="run"
      >
        {{ i18n('health_refresh') }}
      </a-button>
      <span
        class="wcv-settings-health__status"
        :class="`wcv-settings-health__status--${status}`"
        role="status"
      >{{ message }}</span>
    </div>
  </div>
</template>

<style>
.wcv-settings-health {
  padding: 12px 14px;
  background: var(--wcv-panel2);
  border: 1px solid var(--wcv-line);
  border-radius: 8px;
}

.wcv-settings-health__empty {
  margin: 0;
  color: var(--wcv-muted);
}

.wcv-settings-health__row {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  padding: 6px 0;
}

.wcv-settings-health__row + .wcv-settings-health__row {
  border-top: 1px solid var(--wcv-line-soft);
}

.wcv-settings-health__dot {
  flex: 0 0 auto;
  width: 9px;
  height: 9px;
  margin-top: 6px;
  border-radius: 50%;
  background: var(--wcv-faint);
}

.wcv-settings-health__dot--ok {
  background: #2f9e57;
}

.wcv-settings-health__dot--fail {
  background: var(--wcv-err);
}

.wcv-settings-health__state {
  margin-left: 8px;
  font-size: 12px;
  color: var(--wcv-muted);
}

.wcv-settings-health__times {
  font-size: 12.5px;
  color: var(--wcv-muted);
}

.wcv-settings-health__error {
  margin-top: 2px;
  font-size: 12.5px;
  color: var(--wcv-err);
}

.wcv-settings-health__actions {
  display: flex;
  gap: 10px;
  align-items: center;
  margin-top: 8px;
}

.wcv-settings-health__status {
  font-size: 12.5px;
  color: var(--wcv-muted);
}

.wcv-settings-health__status--success {
  color: #1f7a3a;
}

.wcv-settings-health__status--error {
  color: var(--wcv-err);
}
</style>
