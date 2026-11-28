import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import i18n, { initLocale } from './locales'
import { useAuthStore } from './stores/auth'

// Design system: tokens + temas (claro/escuro/daltônico) e depois o Tailwind (reset base + utilitários)
import './styles/tokens.css'
import './styles/tailwind.css'

const app = createApp(App)
const pinia = createPinia()

app.use(pinia)
app.use(router)
app.use(i18n)

// Reidrata a sessão (POST /auth/refresh com o cookie httpOnly) antes de montar.
// init() é idempotente: o guard do router aguarda a mesma promise.
const initApp = async () => {
  // O idioma salvo é baixado junto com a reidratação da sessão (sem esperar um pelo outro)
  await Promise.all([useAuthStore().init(), initLocale()])
  app.mount('#app')
}

initApp()
