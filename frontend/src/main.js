import 'vuetify/styles'
import '@mdi/font/css/materialdesignicons.css'

import './assets/base.css'
import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createVuetify } from 'vuetify'

import App from './App.vue'
import router from './router'

const savedTheme = (() => {
  try {
    return window.localStorage.getItem('clinic_theme') === 'clinicDark'
      ? 'clinicDark'
      : 'clinicLight'
  } catch {
    return 'clinicLight'
  }
})()

const vuetify = createVuetify({
  theme: {
    defaultTheme: savedTheme,
    themes: {
      clinicLight: {
        dark: false,
        colors: {
          primary: '#176B68',
          secondary: '#64748B',
          background: '#F5F7FA',
          surface: '#FFFFFF',
          success: '#16845B',
          warning: '#D99A2B',
          error: '#C65353',
          info: '#3B82A0',
        },
      },
      clinicDark: {
        dark: true,
        colors: {
          primary: '#26A69A',
          secondary: '#94A3B8',
          background: '#0F172A',
          surface: '#1E293B',
          success: '#22C55E',
          warning: '#F59E0B',
          error: '#EF4444',
          info: '#38BDF8',
        },
      },
    },
  },
  icons: {
    defaultSet: 'mdi',
  },
})

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(vuetify)

app.mount('#app')
