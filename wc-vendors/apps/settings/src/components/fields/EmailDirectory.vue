<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { getEmails, setEmailEnabled } from '@/api/SettingsAPI'
import { i18n } from '@/helpers/i18n'
import type { EmailGroup, EmailRow, SettingsField } from '@/types/settings.types'

// The directory saves each switch at once, so it never emits a value to the save bar.
defineProps<{ field: SettingsField, modelValue: unknown }>()

const rows = ref<EmailRow[]>([])
const isLoading = ref<boolean>(true)
const loadFailed = ref<boolean>(false)
const saving = ref<Record<string, boolean>>({})
const failed = ref<Record<string, boolean>>({})

// The server sends the rows sorted by group.
const groups = computed(() => {
  const list: Array<{ id: EmailGroup, rows: EmailRow[] }> = []

  for (const row of rows.value) {
    let group = list.find(item => item.id === row.group)

    if (group === undefined) {
      group = { id: row.group, rows: [] }
      list.push(group)
    }

    group.rows.push(row)
  }

  return list
})

const load = async (): Promise<void> => {
  isLoading.value = true
  loadFailed.value = false

  try {
    rows.value = await getEmails()
  } catch {
    loadFailed.value = true
  } finally {
    isLoading.value = false
  }
}

const toggle = async (row: EmailRow, enabled: boolean): Promise<void> => {
  saving.value[row.id] = true
  failed.value[row.id] = false

  try {
    const fresh = await setEmailEnabled(row.id, enabled)
    rows.value = rows.value.map(item => item.id === fresh.id ? fresh : item)
  } catch {
    failed.value[row.id] = true
  } finally {
    saving.value[row.id] = false
  }
}

onMounted(load)
</script>

<template>
  <div class="wcv-email-directory">
    <a-spin v-if="isLoading" />

    <a-alert
      v-else-if="loadFailed"
      type="error"
      :message="i18n('emails_failed')"
      show-icon
    >
      <template #action>
        <a-button
          size="small"
          @click="load"
        >
          {{ i18n('retry') }}
        </a-button>
      </template>
    </a-alert>

    <template v-else>
      <section
        v-for="group in groups"
        :key="group.id"
        class="wcv-email-directory__group"
        :data-email-group="group.id"
        :aria-labelledby="`wcv-email-group-${group.id}`"
      >
        <h3 :id="`wcv-email-group-${group.id}`">
          {{ i18n(`emails_${group.id}`) }}
        </h3>

        <div
          v-for="row in group.rows"
          :key="row.id"
          class="wcv-email-directory__row"
          :data-email="row.id"
        >
          <div class="wcv-email-directory__name">
            <span :id="`wcv-email-title-${row.id}`">{{ row.title }}</span>
            <small v-if="row.description !== ''">{{ row.description }}</small>
            <span
              v-if="failed[row.id]"
              class="wcv-settings-field-error"
              role="alert"
            >{{ i18n('email_save_failed') }}</span>
          </div>
          <a
            :id="`wcv-email-edit-${row.id}`"
            :href="row.edit_url"
            :aria-labelledby="`wcv-email-edit-${row.id} wcv-email-title-${row.id}`"
          >{{ i18n('email_edit') }}</a>
          <a-switch
            :checked="row.enabled"
            :loading="saving[row.id] === true"
            :aria-labelledby="`wcv-email-title-${row.id}`"
            @update:checked="toggle(row, $event === true)"
          />
        </div>
      </section>
    </template>
  </div>
</template>
