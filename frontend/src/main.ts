import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import i18n, { initLocale } from './locales'
import { useAuthStore } from './stores/auth'
import { iniciarPwa } from './shared/offline/sincronizar'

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
// O código da página de destino (rotas lazy) começa a baixar já, em paralelo com a sessão;
// sem isso o router só pede o chunk depois do guard, e as duas esperas se somam.
const preCarregarPaginaInicial = (): void => {
  for (const rota of router.resolve(window.location.pathname).matched) {
    const componente = rota.components?.default
    if (typeof componente === 'function') {
      void (componente as () => Promise<unknown>)().catch(() => undefined)
    }
  }
}

const initApp = async () => {
  preCarregarPaginaInicial()
  // O idioma salvo é baixado junto com a reidratação da sessão (sem esperar um pelo outro)
  await Promise.all([useAuthStore().init(), initLocale()])
  app.mount('#app')
  iniciarPwa()
}

initApp()
