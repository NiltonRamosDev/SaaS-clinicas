import 'vuetify/styles'
import '@mdi/font/css/materialdesignicons.css'

import './assets/base.css'
import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createVuetify } from 'vuetify'

import App from './App.vue'
import router from './router'

const vuetify = createVuetify({
  theme: {
    defaultTheme: 'clinicLight',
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
