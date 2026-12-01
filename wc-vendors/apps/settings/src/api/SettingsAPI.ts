import axios from 'axios'
import type { AxiosError, AxiosInstance, InternalAxiosRequestConfig } from 'axios'
import type {
  ActionResult,
  EmailRow,
  SaveErrorKind,
  SettingsSaveResult,
  SettingsSchema,
  SettingsValues
} from '../types/settings.types'

interface RetryConfig extends InternalAxiosRequestConfig {
  _wcvRetried?: boolean
}

// Get a fresh wp_rest nonce from the core `rest-nonce` admin-ajax action.
const refreshNonce = async (): Promise<string> => {
  const response = await axios.get(window.wcv_settings_data.nonce_url, { responseType: 'text' })
  window.wcv_settings_data.nonce = String(response.data).trim()
  return window.wcv_settings_data.nonce
}

// Core sends 403 `rest_cookie_invalid_nonce` when the nonce expired. Refresh it and retry once.
const isNonceError = (error: AxiosError<any>): boolean => {
  return error.response?.status === 401 || error.response?.data?.code === 'rest_cookie_invalid_nonce'
}

const createClient = (baseURL: string): AxiosInstance => {
  const instance = axios.create({
    baseURL,
    headers: {
      'Content-Type': 'application/json'
    }
  })

  instance.interceptors.request.use(config => {
    config.headers['X-WP-Nonce'] = window.wcv_settings_data.nonce
    return config
  })

  instance.interceptors.response.use(
    response => response,
    async (error: AxiosError<any>) => {
      const config = error.config as RetryConfig | undefined

      if (config === undefined || config._wcvRetried === true || !isNonceError(error)) {
        return await Promise.reject(error)
      }

      config._wcvRetried = true

      try {
        await refreshNonce()
      } catch (refreshError: any) {
        // A logged-out user gets a 400 here: keep the original 401/403. No response is a network error.
        return await Promise.reject(refreshError?.response === undefined ? refreshError : error)
      }

      return await instance.request(config)
    }
  )

  return instance
}

// title.rendered is HTML-encoded, for example A &amp; B.
const decodeEntities = (html: string): string => {
  const textarea = document.createElement('textarea')
  textarea.innerHTML = html
  return textarea.value
}

const client = createClient(window.wcv_settings_data.rest_url)
const wpClient = createClient(window.wcv_settings_data.wp_rest_url)

export const getSchema = async (): Promise<SettingsSchema> => {
  const response = await client.get('/settings/schema')
  return response.data
}

export const getValues = async (): Promise<SettingsValues> => {
  const response = await client.get('/settings/values')
  return response.data
}

export const saveValues = async (page: string, values: Record<string, unknown>): Promise<SettingsSaveResult> => {
  const response = await client.put('/settings/values', { page, values })
  return response.data
}

export const runAction = async (action: string): Promise<ActionResult> => {
  const response = await client.post(`/settings/actions/${encodeURIComponent(action)}`, {})
  return response.data
}

// Server message of a failed request, or an empty string.
export const getErrorMessage = (error: unknown): string => {
  const message = (error as AxiosError<any>)?.response?.data?.message
  return typeof message === 'string' ? message : ''
}

export const getEmails = async (): Promise<EmailRow[]> => {
  const response = await client.get('/settings/emails')
  return response.data.emails
}

export const setEmailEnabled = async (id: string, enabled: boolean): Promise<EmailRow> => {
  const response = await client.put(`/settings/emails/${encodeURIComponent(id)}`, { enabled })
  return response.data
}

export interface PageOption {
  id: number
  title: string
}

// Published pages in menu order, like the old wp_dropdown_pages() select.
export const searchPages = async (search: string, include: number[] = []): Promise<PageOption[]> => {
  const params: Record<string, unknown> = {
    per_page: 50,
    orderby: 'menu_order',
    order: 'asc',
    _fields: 'id,title'
  }

  if (include.length > 0) {
    params.include = include.join(',')
  } else if (search !== '') {
    params.search = search
  }

  const response = await wpClient.get('/wp/v2/pages', { params })

  return response.data.map((page: any) => ({
    id: page.id,
    title: decodeEntities(page.title?.rendered ?? '')
  }))
}

// Sort a failed request into what the owner can do about it.
export const getSaveErrorKind = (error: unknown): SaveErrorKind => {
  const response = (error as AxiosError<any>)?.response

  if (response === undefined) {
    return 'network'
  }

  if (response.status === 400 && response.data?.data?.errors !== undefined) {
    return 'invalid'
  }

  if (response.status === 401 || response.status === 403) {
    return 'permission'
  }

  return 'server'
}

// Field errors of a 400 save, keyed by field id.
export const getFieldErrors = (error: unknown): Record<string, string> => {
  const data: any = (error as AxiosError<any>)?.response?.data
  const errors = data?.data?.errors ?? {}
  const result: Record<string, string> = {}

  Object.keys(errors).forEach(id => {
    const item = errors[id]
    result[id] = typeof item === 'string' ? item : (item?.message ?? item?.code ?? '')
  })

  return result
}
