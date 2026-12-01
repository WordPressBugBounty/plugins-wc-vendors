// Run the action of a settings field and keep its status for the UI.
import { ref } from 'vue'
import { getErrorMessage, runAction } from '@/api/SettingsAPI'
import { i18n } from '@/helpers/i18n'
import { useSettingsStore } from '@/stores/settings.store'
import type { SettingsField } from '@/types/settings.types'

export type ActionStatus = 'idle' | 'success' | 'error'

export const useFieldAction = (field: SettingsField) => {
  const store = useSettingsStore()
  const running = ref(false)
  const status = ref<ActionStatus>('idle')
  const message = ref('')

  const run = async (): Promise<void> => {
    running.value = true
    status.value = 'idle'
    message.value = ''

    try {
      const result = await runAction(field.action)

      // A null value keeps the shown value. Never through setValue, so the field stays clean.
      if (result.value !== null && result.value !== undefined) {
        store.applyServerValue(field.id, result.value)
      }

      status.value = 'success'
      message.value = result.message
    } catch (error) {
      status.value = 'error'
      message.value = getErrorMessage(error) !== '' ? getErrorMessage(error) : i18n('action_failed')
    } finally {
      running.value = false
    }
  }

  return { running, status, message, run }
}
