<script setup lang="ts">
import { nextTick, ref, watch } from 'vue'
import { sprintf } from '@wordpress/i18n'
import { i18n } from '@/helpers/i18n'
import { useSettingsStore } from '@/stores/settings.store'
import type { SettingsPage } from '@/types/settings.types'

const store = useSettingsStore()
const emit = defineEmits<{ navigate: [pageId: string] }>()
const paymentsUrl = window.wcv_settings_data.payments_url

const nav = ref<HTMLElement | null>(null)
const toggle = ref<HTMLButtonElement | null>(null)
// Only narrow screens use this. There the list is closed until the owner opens it.
const isOpen = ref<boolean>(false)

// A page with only locked sections is locked too.
const isLocked = (page: SettingsPage): boolean => {
  return page.locked || (page.sections.length > 0 && page.sections.every(section => section.locked === true))
}

// A custom markup page links to its own URL. Only an http or https URL is used.
const pageHref = (page: SettingsPage): string | undefined => {
  if (!page.custom_markup) {
    return `#/${page.id}`
  }
  return /^https?:\/\//i.test(page.url) ? page.url : undefined
}

// Close the list and put the focus back on the toggle. A hidden list drops the focus to the body.
const close = async (): Promise<void> => {
  if (!isOpen.value) {
    return
  }
  isOpen.value = false
  await nextTick()
  toggle.value?.focus()
}

const onClick = (event: MouseEvent, page: SettingsPage): void => {
  if (page.custom_markup) {
    return
  }
  event.preventDefault()
  emit('navigate', page.id)
  close()
}

// Keep the active item in view. An item that already shows does not move.
watch(() => store.activePage, async () => {
  await nextTick()
  nav.value?.querySelector<HTMLElement>('.wcv-settings-nav__item.is-active')?.scrollIntoView({ block: 'nearest' })
}, { immediate: true })
</script>

<template>
  <nav
    ref="nav"
    class="wcv-settings-nav"
    :class="{ 'is-open': isOpen }"
    :aria-label="i18n('title')"
    @keydown.esc="close"
  >
    <button
      ref="toggle"
      type="button"
      class="wcv-settings-nav__toggle"
      :aria-expanded="isOpen"
      aria-controls="wcv-settings-nav-list"
      @click="isOpen = !isOpen"
    >
      <span>{{ sprintf(i18n('sections'), store.currentPage?.label ?? '') }}</span>
      <span aria-hidden="true">{{ isOpen ? '▴' : '▾' }}</span>
    </button>
    <div
      id="wcv-settings-nav-list"
      class="wcv-settings-nav__list"
    >
      <div
        v-for="group in store.visibleGroups"
        :key="group.id"
        class="wcv-settings-nav__group"
        :data-group="group.id"
      >
        <h3 class="wcv-settings-nav__heading">
          {{ group.label }}
        </h3>
        <!-- A custom markup page renders on the old screen, so it is a plain link to its URL. -->
        <a
          v-for="page in group.pages"
          :key="page.id"
          :href="pageHref(page)"
          class="wcv-settings-nav__item"
          :class="{ 'is-active': page.id === store.activePage, 'wcv-settings-nav__item--external': page.custom_markup }"
          :aria-current="page.id === store.activePage ? 'page' : undefined"
          :data-page="page.id"
          @click="onClick($event, page)"
        >
          {{ page.label }}<span
            v-if="page.custom_markup"
            aria-hidden="true"
          > ↗</span>
          <LockBadge
            v-if="isLocked(page)"
            data-locked="true"
          />
          <span
            v-if="store.isDirty(page.id)"
            class="wcv-settings-nav__dirty"
            aria-hidden="true"
          >●</span>
        </a>
        <a
          v-if="group.id === 'payments'"
          :href="paymentsUrl"
          class="wcv-settings-nav__item wcv-settings-nav__item--external"
          :title="i18n('payments_link_hint')"
          data-link="payments"
        >
          {{ i18n('payments_link') }} <span aria-hidden="true">↗</span>
        </a>
      </div>
    </div>
  </nav>
</template>
