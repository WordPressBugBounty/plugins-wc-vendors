declare global {
  interface Window {
    wp: any
    tinymce: any
    wcv_settings_data: {
      rest_url: string
      wp_rest_url: string
      nonce: string
      nonce_url: string
      payments_url: string
      old_screen_url: string
      pluginDirUrl: string
      i18n: Record<string, string>
      [key: string]: any
    }
  }
}

window.wcv_settings_data = window.wcv_settings_data || {}

export { window }
