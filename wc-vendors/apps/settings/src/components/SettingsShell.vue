<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { Modal } from 'ant-design-vue'
import { i18n } from '@/helpers/i18n'
import { buildSearchIndex } from '@/helpers/search-index'
import { useSettingsStore } from '@/stores/settings.store'
import type { SearchEntry } from '@/types/settings.types'
import SaveBar from './SaveBar.vue'
import SearchBox from './SearchBox.vue'
import SettingsNav from './SettingsNav.vue'
import SettingsPage from './SettingsPage.vue'
import './fields'

const store = useSettingsStore()
// Built from the schema, so a reload after a term change updates the search paths.
const entries = computed<SearchEntry[]>(() => buildSearchIndex(store.visibleGroups))
const layout = ref<HTMLElement | null>(null)

// Fields that show_if hides are not in the search results.
const visibleEntries = computed(() => entries.value.filter(entry => {
  const field = store.fieldsById[entry.fieldId]
  return field !== undefined && store.isFieldVisible(field)
}))

// A malformed hash such as #/%E0 falls back to the first page.
const pageFromHash = (): string => {
  try {
    return decodeURIComponent(window.location.hash.replace(/^#\/?/, ''))
  } catch {
    return ''
  }
}

const writeHash = (pageId: string): void => {
  window.history.replaceState(null, '', `#/${pageId}`)
}

// Scroll to a field row and flash it.
const focusField = async (fieldId: string): Promise<void> => {
  await nextTick()
  const row = document.querySelector<HTMLElement>(`.wcv-settings-row[data-field="${CSS.escape(fieldId)}"]`)

  if (row === null) {
    return
  }

  row.scrollIntoView({ behavior: 'smooth', block: 'center' })
  row.classList.add('is-found')
  window.setTimeout(() => row.classList.remove('is-found'), 2000)
  row.querySelector<HTMLElement>('input, textarea, button, [tabindex]')?.focus({ preventScroll: true })
}

// Bring the top of the settings content under the sticky top bar, so a page
// change does not jump to the top of the whole screen. Do nothing when the
// content top is already in view.
const scrollToContent = (): void => {
  if (layout.value === null) {
    return
  }

  const topbar = document.querySelector<HTMLElement>('.wcv-settings-topbar')
  const offset = topbar === null
    ? 0
    : (parseFloat(getComputedStyle(topbar).top) || 0) + topbar.offsetHeight
  const target = layout.value.getBoundingClientRect().top + window.scrollY - offset

  if (window.scrollY > target) {
    window.scrollTo({ top: target })
  }
}

const go = (pageId: string, fieldId?: string): void => {
  store.setActivePage(pageId)
  writeHash(store.activePage)
  scrollToContent()

  if (fieldId !== undefined) {
    focusField(fieldId).catch(() => {})
  }
}

// Ask before leaving a page with unsaved changes. Leaving drops them. Stay while a save is in progress.
const navigate = (pageId: string, fieldId?: string): void => {
  const current = store.activePage

  if (store.resolvePage(pageId) === current) {
    writeHash(current)
    if (fieldId !== undefined) {
      focusField(fieldId).catch(() => {})
    }
    return
  }

  if (store.isSaving) {
    writeHash(current)
    return
  }

  if (!store.isDirty(current)) {
    go(pageId, fieldId)
    return
  }

  Modal.confirm({
    title: i18n('leave_title'),
    content: i18n('leave_content'),
    okText: i18n('leave'),
    cancelText: i18n('stay'),
    onOk: () => {
      store.discard(current)
      go(pageId, fieldId)
    },
    onCancel: () => {
      writeHash(current)
    }
  })
}

// A hashchange cannot be cancelled, so put the old hash back and ask.
const onHashChange = (): void => {
  const target = pageFromHash()

  if (store.resolvePage(target) !== store.activePage) {
    writeHash(store.activePage)
    navigate(target)
  }
}

const onBeforeUnload = (event: BeforeUnloadEvent): void => {
  if (store.anyDirty) {
    event.preventDefault()
    event.returnValue = ''
  }
}

const onPick = (entry: SearchEntry): void => {
  navigate(entry.pageId, entry.fieldId)
}

const oldScreenUrl = window.wcv_settings_data.old_screen_url

const isReady = computed(() => !store.isLoading && store.schema !== null && store.loadError === null)

onMounted(async () => {
  window.addEventListener('hashchange', onHashChange)
  window.addEventListener('beforeunload', onBeforeUnload)

  await store.load()

  store.setActivePage(pageFromHash())
  writeHash(store.activePage)
})

onBeforeUnmount(() => {
  window.removeEventListener('hashchange', onHashChange)
  window.removeEventListener('beforeunload', onBeforeUnload)
})
</script>

<template>
  <div class="wcv-settings-shell">
    <header class="wcv-settings-topbar">
      <div class="wcv-settings-topbar__title">
        WC Vendors <span>/ {{ i18n('title') }}</span>
      </div>
      <SearchBox
        :entries="visibleEntries"
        @pick="onPick"
      />
    </header>

    <a-alert
      v-if="store.loadError !== null"
      type="error"
      show-icon
      :message="i18n('load_failed')"
    >
      <template #description>
        {{ store.loadError }}
        <a :href="oldScreenUrl">{{ i18n('old_screen_link') }}</a>
      </template>
    </a-alert>

    <div
      v-else
      ref="layout"
      class="wcv-settings-layout"
    >
      <a-spin
        v-if="!isReady"
        class="wcv-settings-loading"
      />
      <template v-else>
        <SettingsNav @navigate="navigate" />
        <main class="wcv-settings-main">
          <SettingsPage />
        </main>
      </template>
    </div>

    <SaveBar />
  </div>
</template>

<style>
.wcv-settings-shell {
  --wcv-brand: #005580;
  --wcv-brand-tint: #e9f6ff;
  --wcv-panel: #fff;
  --wcv-panel2: #fafcfd;
  --wcv-text: #1e2b34;
  --wcv-muted: #5b7183;
  --wcv-faint: #8ba0b0;
  --wcv-line: #dde6ec;
  --wcv-line-soft: #e8eff4;
  --wcv-err: #c53030;

  margin: 10px 20px 0 2px;
  color: var(--wcv-text);
  font-size: 14px;
}

.wcv-settings-topbar {
  position: sticky;
  top: 32px;
  z-index: 40;
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 10px 18px;
  background: var(--wcv-panel);
  border: 1px solid var(--wcv-line);
  border-radius: 10px 10px 0 0;
}

.wcv-settings-topbar__title {
  font-size: 15px;
  font-weight: 600;
  white-space: nowrap;
}

.wcv-settings-topbar__title span {
  color: var(--wcv-muted);
  font-weight: 400;
}

.wcv-settings-search {
  position: relative;
  flex: 1 1 auto;
  max-width: 520px;
}

.wcv-settings-search__results {
  position: absolute;
  top: 38px;
  left: 0;
  right: 0;
  max-height: 380px;
  overflow-x: hidden;
  overflow-y: auto;
  background: var(--wcv-panel);
  border: 1px solid var(--wcv-line);
  border-radius: 8px;
  box-shadow: 0 4px 16px rgba(16, 42, 58, 0.12);
}

.wcv-settings-search__result {
  display: block;
  box-sizing: border-box;
  width: 100%;
  padding: 8px 14px;
  text-align: left;
  background: none;
  border: 0;
  border-bottom: 1px solid var(--wcv-line-soft);
  cursor: pointer;
  overflow-wrap: anywhere;
}

.wcv-settings-search__result:hover,
.wcv-settings-search__result.is-highlighted {
  background: var(--wcv-brand-tint);
}

.wcv-settings-search__path {
  display: block;
  font-size: 11px;
  color: var(--wcv-muted);
}

.wcv-settings-search__label {
  display: block;
  font-weight: 500;
}

.wcv-settings-search__empty {
  padding: 10px 14px;
  color: var(--wcv-muted);
}

.wcv-settings-layout {
  display: flex;
  min-height: 60vh;
  background: var(--wcv-panel2);
  border: 1px solid var(--wcv-line);
  border-top: 0;
  border-radius: 0 0 10px 10px;
}

.wcv-settings-loading {
  margin: 60px auto;
}

/* Stays below the admin bar (32px) and the sticky top bar (54px). */
.wcv-settings-nav {
  position: sticky;
  top: 86px;
  align-self: flex-start;
  box-sizing: border-box;
  flex: 0 0 250px;
  max-height: calc(100vh - 86px);
  overflow-y: auto;
  padding: 16px 10px 80px;
}

.wcv-settings-nav__group {
  margin-bottom: 14px;
}

.wcv-settings-nav__heading {
  margin: 0 0 4px;
  padding: 0 12px;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.09em;
  text-transform: uppercase;
  color: var(--wcv-faint);
}

.wcv-settings-nav__item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  border-radius: 7px;
  color: var(--wcv-text);
  text-decoration: none;
}

.wcv-settings-nav__item:hover,
.wcv-settings-nav__item:focus-visible {
  background: var(--wcv-line-soft);
  color: var(--wcv-text);
}

/* wp-admin gives a clicked link a focus ring. Keep the ring for keyboard focus only. */
.wcv-settings-nav__item:focus:not(:focus-visible) {
  outline: 0;
  box-shadow: none;
}

/* wp-admin colours a focused link blue. Keep the item colour after a click. Placed before .is-active. */
.wcv-settings-nav__item:focus {
  color: var(--wcv-text);
}

.wcv-settings-nav__toggle {
  display: none;
}

.wcv-settings-nav__item.is-active {
  background: var(--wcv-brand);
  color: #fff;
}

.wcv-settings-nav__dirty {
  margin-left: auto;
  font-size: 9px;
}

.wcv-settings-lock {
  display: inline-flex;
  margin-left: 6px;
  vertical-align: -1px;
  opacity: 0.6;
}

.wcv-settings-lock-icon {
  fill: none;
  stroke: currentColor;
  stroke-width: 1.5;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.wcv-settings-lock svg {
  width: 12px;
  height: 12px;
}

.wcv-settings-nav__item--external {
  color: var(--wcv-muted);
}

.wcv-settings-main {
  flex: 1 1 auto;
  min-width: 0;
  padding: 24px 32px 120px;
  background: #f4f7f9;
  border-left: 1px solid var(--wcv-line);
}

.wcv-settings-page__head {
  max-width: 880px;
  margin: 0 0 18px;
}

/* WP admin styles `.wrap h1`. The app class makes this rule win. */
.wcv-settings-app .wcv-settings-page__title {
  margin: 0 0 4px;
  padding: 0;
  font-size: 21px;
  font-weight: 650;
  line-height: 1.5;
  color: var(--wcv-text);
  text-wrap: balance;
}

.wcv-settings-app .wcv-settings-page__desc {
  max-width: 64ch;
  margin: 0;
  font-size: 13.5px;
  color: var(--wcv-muted);
}

.wcv-settings-section {
  max-width: 880px;
  margin: 0 0 18px;
  overflow: hidden;
  background: var(--wcv-panel);
  border: 1px solid var(--wcv-line);
  border-radius: 10px;
}

.wcv-settings-locked__hero {
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
  color: #fff;
  background: linear-gradient(120deg, var(--wcv-brand) 0%, #1d6184 100%);
}

.wcv-settings-locked__icon {
  flex: 0 0 auto;
  width: 28px;
  height: 28px;
}

.wcv-settings-locked__copy h2 {
  margin: 0 0 3px;
  font-size: 16px;
  font-weight: 600;
  color: #fff;
}

.wcv-settings-locked__copy p {
  max-width: 60ch;
  margin: 0;
  font-size: 13px;
  opacity: 0.9;
}

.wcv-settings-locked__button {
  flex: 0 0 auto;
  margin-left: auto;
  padding: 7px 14px;
  font-weight: 600;
  color: var(--wcv-brand);
  text-decoration: none;
  background: #fff;
  border-radius: 7px;
}

.wcv-settings-locked__button:hover,
.wcv-settings-locked__button:focus {
  color: var(--wcv-brand);
  background: var(--wcv-brand-tint);
}

.wcv-settings-locked__includes {
  padding: 18px 26px 22px;
}

.wcv-settings-locked__includes h3 {
  margin: 0 0 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--wcv-faint);
}

.wcv-settings-locked__previews {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 10px 24px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.wcv-settings-locked__previews li {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin: 0;
  font-size: 13.5px;
  color: var(--wcv-text);
}

.wcv-settings-locked__previews svg {
  flex: 0 0 auto;
  width: 18px;
  height: 18px;
  padding: 2px;
  margin-top: 1px;
  fill: none;
  stroke: var(--wcv-brand);
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
  background: var(--wcv-brand-tint);
  border-radius: 50%;
}

.wcv-settings-section__head {
  padding: 14px 20px 12px;
  border-bottom: 1px solid var(--wcv-line-soft);
}

.wcv-settings-section__head h2 {
  margin: 0;
  font-size: 14.5px;
  font-weight: 600;
}

.wcv-settings-section__head p {
  margin: 3px 0 0;
  font-size: 12.5px;
  color: var(--wcv-muted);
}

.wcv-settings-row {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 24px;
  padding: 13px 20px;
  border-bottom: 1px solid var(--wcv-line-soft);
  transition: background 0.3s;
}

.wcv-settings-row:last-child {
  border-bottom: 0;
}

.wcv-settings-row.is-found {
  background: var(--wcv-brand-tint);
}

.wcv-settings-row__meta {
  flex: 1 1 auto;
  min-width: 0;
}

.wcv-settings-row__label {
  font-weight: 550;
}

.wcv-settings-row__desc {
  margin-top: 2px;
  max-width: 60ch;
  font-size: 12.5px;
  color: var(--wcv-muted);
}

.wcv-settings-row__control {
  flex: 0 0 auto;
  max-width: 360px;
  padding-top: 2px;
}

.wcv-settings-control {
  width: 280px;
}

/* An option that deletes data. */
.wcv-settings-row.is-danger .wcv-settings-row__label {
  color: var(--wcv-err);
}

/* Locked preview of a field of an extension that is not active. */
.wcv-settings-row.is-locked {
  cursor: not-allowed;
}

.wcv-settings-row.is-locked .wcv-settings-row__control {
  opacity: 0.55;
}

.wcv-settings-control--short {
  width: 120px;
}

/* The editor sits under the label and uses the full row width. */
.wcv-settings-row--stacked {
  flex-direction: column;
  gap: 10px;
}

.wcv-settings-row--stacked .wcv-settings-row__control {
  width: 100%;
  max-width: none;
}

/* Form field matrix: one card per group. */
.wcv-settings-matrix {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.wcv-settings-matrix__group {
  border: 1px solid var(--wcv-line);
  border-radius: 8px;
  background: var(--wcv-panel);
}

.wcv-settings-matrix__head {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 14px;
  cursor: pointer;
}

.wcv-settings-matrix__title {
  font-weight: 600;
}

.wcv-settings-matrix__table,
.wcv-settings-repeater__table {
  width: 100%;
  border-collapse: collapse;
}

.wcv-settings-matrix__table th,
.wcv-settings-matrix__table td,
.wcv-settings-repeater__table th,
.wcv-settings-repeater__table td {
  padding: 8px 14px;
  border-top: 1px solid var(--wcv-line-soft);
  text-align: left;
  font-weight: 400;
}

.wcv-settings-matrix__table thead th,
.wcv-settings-repeater__table thead th {
  font-size: 12px;
  font-weight: 600;
  color: var(--wcv-muted);
  background: var(--wcv-panel2);
}

.wcv-settings-matrix__table td {
  width: 110px;
}

.wcv-settings-matrix .ant-switch.is-locked {
  opacity: 0.45;
  cursor: not-allowed;
}

.wcv-settings-repeater__table {
  margin-bottom: 10px;
}

.wcv-settings-repeater__table th,
.wcv-settings-repeater__table td {
  padding: 6px 8px 6px 0;
}

.wcv-settings-repeater__select {
  min-width: 160px;
}

.wcv-email-directory__group + .wcv-email-directory__group {
  margin-top: 20px;
}

.wcv-email-directory__group h3 {
  margin: 0 0 8px;
  font-size: 13px;
}

.wcv-email-directory__row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 0;
  border-top: 1px solid var(--wcv-line-soft);
}

.wcv-email-directory__name {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-width: 0;
}

.wcv-email-directory__name small {
  color: var(--wcv-muted);
}

.wcv-email-directory__row .ant-switch {
  flex: 0 0 auto;
}

/* wp-admin forms.css styles bare inputs. Give the Ant controls their own look back. */
.wcv-settings-shell input.ant-input,
.wcv-settings-shell textarea.ant-input {
  min-height: 0;
  padding: 4px 11px;
  line-height: 1.5715;
  border-color: #d9d9d9;
  border-radius: 6px;
  box-shadow: none;
}

.wcv-settings-shell .ant-input-affix-wrapper input.ant-input,
.wcv-settings-shell .ant-select-selection-search-input,
.wcv-settings-shell .ant-input-number-input {
  min-height: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}

.wcv-settings-shell .ant-input-affix-wrapper input.ant-input,
.wcv-settings-shell .ant-select-selection-search-input {
  padding: 0;
}

.wcv-settings-shell .ant-input-number-input {
  padding: 0 11px;
}

.wcv-settings-field-error {
  margin-top: 4px;
  font-size: 12px;
  color: var(--wcv-err);
}

.wcv-settings-old-screen {
  margin-bottom: 16px;
  padding: 12px 16px;
  border: 1px solid var(--wcv-line-soft);
  border-radius: 8px;
  background: #fff;
  font-size: 13px;
}

.wcv-settings-old-screen p {
  margin: 0 0 6px;
}

.wcv-settings-old-screen ul {
  margin: 0 0 8px 18px;
  list-style: disc;
}

.wcv-settings-image {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
}

.wcv-settings-image img {
  max-width: 280px;
  max-height: 120px;
}

.wcv-settings-image__actions {
  display: flex;
  gap: 8px;
}

.wcv-settings-color {
  display: flex;
  align-items: center;
  gap: 8px;
}

.wcv-settings-color input[type='color'] {
  width: 32px;
  height: 32px;
  padding: 0;
  border: 1px solid var(--wcv-line-soft);
  border-radius: 4px;
  background: none;
}

.wcv-settings-unsupported {
  font-size: 12px;
  font-style: italic;
  color: var(--wcv-faint);
}

.wcv-settings-savebar {
  position: fixed;
  bottom: 22px;
  left: 50%;
  z-index: 50;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px 10px 18px;
  background: var(--wcv-panel);
  border: 1px solid var(--wcv-line);
  border-radius: 12px;
  box-shadow: 0 8px 30px rgba(10, 30, 45, 0.25);
  transform: translateX(-50%);
}

.wcv-settings-savebar__error {
  color: var(--wcv-err);
}

@media (max-width: 900px) {
  .wcv-settings-layout {
    flex-direction: column;
  }

  .wcv-settings-nav {
    position: static;
    align-self: stretch;
    flex-basis: auto;
    max-height: none;
    padding: 10px;
    border-bottom: 1px solid var(--wcv-line);
  }

  .wcv-settings-nav__toggle {
    display: flex;
    justify-content: space-between;
    width: 100%;
    padding: 8px 12px;
    font-weight: 600;
    color: var(--wcv-text);
    background: var(--wcv-panel);
    border: 1px solid var(--wcv-line);
    border-radius: 7px;
    cursor: pointer;
  }

  .wcv-settings-nav__list {
    display: none;
    padding-top: 12px;
  }

  .wcv-settings-nav.is-open .wcv-settings-nav__list {
    display: block;
  }

  .wcv-settings-main {
    padding: 20px 16px 120px;
    border-left: 0;
  }

  .wcv-settings-row {
    flex-direction: column;
    gap: 10px;
  }

  .wcv-settings-row__control,
  .wcv-settings-control {
    width: 100%;
    max-width: 100%;
  }
}

/* The admin bar is 46px high here. */
@media (max-width: 782px) {
  .wcv-settings-topbar {
    top: 46px;
  }
}

/* The admin bar scrolls with the page here. */
@media (max-width: 600px) {
  .wcv-settings-topbar {
    top: 0;
  }
}
</style>
