// Payload types for the wcvendors/v1 settings schema and values routes.

export type FieldType =
  | 'text'
  | 'email'
  | 'number'
  | 'password'
  | 'color'
  | 'textarea'
  | 'select'
  | 'multiselect'
  | 'radio'
  | 'checkbox'
  | 'page'
  | 'multi_page'
  | 'country'
  | 'multi_country'
  | 'image'
  | 'wysiwyg'
  | 'matrix'
  | 'repeater'
  | 'action'
  | 'webhook_health'
  | 'email_directory'

export type StorageType = 'option' | 'serialized' | 'array' | 'callback'

export interface SettingsField {
  id: string
  key: string
  group: string
  page: string
  section: string
  label: string
  description: string
  // A schema cached before these keys existed does not have them.
  placeholder?: string
  suffix?: string
  min?: number | string
  type: FieldType
  default: unknown
  options: Record<string, string> | unknown[]
  invert: boolean
  owner: string
  storage: StorageType
  sub_key: string | null
  legacy_tab: string
  legacy_section: string
  show_if: Record<string, unknown>
  sanitize: string
  flags: string[]
  action: string
}

// A null key makes a locked cell.
export interface MatrixRow {
  label: string
  show_key: string | null
  required_key: string | null
}

export interface MatrixGroup {
  label: string
  required_column: boolean
  rows: MatrixRow[]
}

export interface RepeaterColumn {
  key: string
  label: string
  type: 'text' | 'number' | 'select'
  choices?: Record<string, string>
}

// Upsell copy of a locked section. All text comes translated from PHP.
export interface SettingsUpsell {
  owner: string
  title: string
  text: string
  button: string
  url: string
}

export interface SettingsSection {
  id: string
  label: string
  description: string
  fields: SettingsField[]
  locked?: boolean
  upsell?: SettingsUpsell
  previews?: string[]
}

export interface SettingsPage {
  id: string
  label: string
  description: string
  custom_markup: boolean
  url: string
  // Old screen of the tab, for fields the app cannot show.
  old_screen: { url: string, fields: string[] }
  locked: boolean
  sections: SettingsSection[]
}

export interface SettingsGroup {
  id: string
  label: string
  pages: SettingsPage[]
}

export interface SettingsSchema {
  groups: SettingsGroup[]
  legacy_tab_default: Record<string, string>
}

export interface SettingsValues {
  values: Record<string, unknown>
  errors: Record<string, string>
}

export type EmailGroup = 'admin' | 'vendor' | 'customer' | 'legacy'

// One row of the settings email directory.
export interface EmailRow {
  id: string
  title: string
  description: string
  group: EmailGroup
  owner: string
  enabled: boolean
  edit_url: string
}

export interface SettingsSaveResult extends SettingsValues {
  skipped: string[]
  forced: Record<string, unknown>
  flushed: boolean
}

export interface ActionResult {
  message: string
  value: unknown
}

export interface WebhookHealthRow {
  id: string
  label: string
  // Unix seconds. get_option() can give numeric strings or false.
  last_success: number | string | false | null
  last_failure: number | string | false | null
  last_error: string | false
}

export type SaveErrorKind = 'network' | 'server' | 'permission' | 'invalid'

export interface SearchEntry {
  fieldId: string
  pageId: string
  path: string
  label: string
  text: string
  locked: boolean
}
