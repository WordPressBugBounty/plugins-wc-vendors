<script setup lang="ts">
import { computed } from 'vue'
import { i18n } from '@/helpers/i18n'
import type { SettingsSection } from '@/types/settings.types'
import LockIcon from './LockIcon.vue'

// A section of an extension that is not active: upsell and preview labels.
const props = defineProps<{ section: SettingsSection }>()

// Allow only http and https links.
const safeUrl = computed(() => {
  const url = props.section.upsell?.url ?? ''
  return /^https?:\/\//i.test(url) ? url : undefined
})
</script>

<template>
  <section
    class="wcv-settings-section wcv-settings-locked"
    :data-section="section.id"
    :data-owner="section.upsell?.owner"
  >
    <div class="wcv-settings-locked__hero">
      <LockIcon class="wcv-settings-locked__icon" />
      <div class="wcv-settings-locked__copy">
        <h2>{{ section.upsell?.title }}</h2>
        <p>{{ section.upsell?.text }}</p>
      </div>
      <a
        v-if="safeUrl"
        class="wcv-settings-locked__button"
        :href="safeUrl"
        target="_blank"
        rel="noopener noreferrer"
      >
        {{ section.upsell?.button }}
        <span class="screen-reader-text">{{ i18n('opens_new_tab') }}</span>
      </a>
    </div>
    <div
      v-if="(section.previews ?? []).length > 0"
      class="wcv-settings-locked__includes"
    >
      <h3>{{ i18n('locked_includes') }}</h3>
      <ul class="wcv-settings-locked__previews">
        <li
          v-for="preview in section.previews"
          :key="preview"
        >
          <svg
            viewBox="0 0 16 16"
            aria-hidden="true"
          >
            <path d="M3.5 8.5l3 3 6-7" />
          </svg>
          {{ preview }}
        </li>
      </ul>
    </div>
  </section>
</template>
