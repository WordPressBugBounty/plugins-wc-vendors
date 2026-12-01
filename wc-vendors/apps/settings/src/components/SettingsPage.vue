<script setup lang="ts">
import { computed } from 'vue'
import { i18n } from '@/helpers/i18n'
import { useSettingsStore } from '@/stores/settings.store'
import type { SettingsField } from '@/types/settings.types'
import FieldRenderer from './fields/FieldRenderer.vue'
import LockedSection from './LockedSection.vue'

const store = useSettingsStore()

// Allow only http and https links.
const oldScreenUrl = computed(() => {
  const url = store.currentPage?.old_screen?.url ?? ''
  return /^https?:\/\//i.test(url) ? url : undefined
})

// A locked field is a preview of an extension that is not active. It never changes.
const isLocked = (field: SettingsField): boolean => field.flags.includes('locked')

// Locked sections, and sections with at least one visible field.
const sections = computed(() => {
  return (store.currentPage?.sections ?? [])
    .map(section => ({ ...section, fields: section.fields.filter(field => store.isFieldVisible(field)) }))
    .filter(section => section.locked === true || section.fields.length > 0)
})
</script>

<template>
  <div
    v-if="store.currentPage !== null"
    class="wcv-settings-page"
  >
    <header class="wcv-settings-page__head">
      <h1 class="wcv-settings-page__title">
        {{ store.currentPage.label }}
      </h1>
      <p
        v-if="store.currentPage.description"
        class="wcv-settings-page__desc"
      >
        {{ store.currentPage.description }}
      </p>
    </header>

    <div
      v-if="oldScreenUrl"
      class="wcv-settings-old-screen"
    >
      <p>{{ i18n('old_screen_notice') }}</p>
      <ul v-if="store.currentPage.old_screen.fields.length > 0">
        <li
          v-for="(label, index) in store.currentPage.old_screen.fields"
          :key="index"
        >
          {{ label }}
        </li>
      </ul>
      <a :href="oldScreenUrl">{{ i18n('old_screen_link') }}</a>
    </div>

    <template
      v-for="section in sections"
      :key="section.id"
    >
      <LockedSection
        v-if="section.locked === true"
        :section="section"
      />
      <section
        v-else
        class="wcv-settings-section"
        :data-section="section.id"
      >
        <header
          v-if="section.label !== '' || section.description !== ''"
          class="wcv-settings-section__head"
        >
          <h2 v-if="section.label !== ''">
            {{ section.label }}
          </h2>
          <p v-if="section.description !== ''">
            {{ section.description }}
          </p>
        </header>

        <div
          v-for="field in section.fields"
          :key="field.id"
          class="wcv-settings-row"
          :class="{ 'wcv-settings-row--stacked': ['wysiwyg', 'matrix', 'repeater', 'webhook_health', 'email_directory'].includes(field.type), 'is-locked': isLocked(field), 'is-danger': field.flags.includes('danger') }"
          :data-field="field.id"
        >
          <div class="wcv-settings-row__meta">
            <!-- The section head names the email directory. -->
            <template v-if="field.type !== 'email_directory'">
              <span
                v-if="isLocked(field)"
                class="wcv-settings-row__label"
              >{{ field.label }}</span>
              <label
                v-else
                :id="`${field.id}-label`"
                class="wcv-settings-row__label"
                :for="field.id"
              >{{ field.label }}</label>
            </template>
            <div
              v-if="field.description !== ''"
              class="wcv-settings-row__desc"
            >
              {{ field.description }}
            </div>
          </div>
          <div
            class="wcv-settings-row__control"
            :inert="isLocked(field)"
          >
            <FieldRenderer
              :field="field"
              :model-value="store.draft[field.id]"
              @update:model-value="isLocked(field) || store.setValue(field.id, $event)"
            />
            <div
              v-if="store.fieldErrors[field.id]"
              class="wcv-settings-field-error"
              role="alert"
            >
              {{ store.fieldErrors[field.id] }}
            </div>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
