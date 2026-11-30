import i18n from '@/locales'
import { flashcardService } from '@/modules/flashcards/services/flashcardService'
import { useAlert } from '@/shared/composables/useAlert'
import { useAuthStore } from '@/stores/auth'
import { enviarPendentes, pendentes } from './revisaoOffline'

/** Envia as revisões feitas sem internet e avisa quantas foram */
const sincronizar = async (): Promise<void> => {
  if (!pendentes().length || !useAuthStore().isAuthenticated) return
  const n = await enviarPendentes(flashcardService.revisar)
  if (n > 0) useAlert().success(i18n.global.t('offline.enviadas', n), 5000)
}

/**
 * PWA: registra o service worker (só no build de produção) e cuida da volta da conexão.
 * Se o app abriu sem internet (modo offline), recarrega para renovar a sessão; senão, só envia
 * as avaliações guardadas.
 */
export const iniciarPwa = (): void => {
  if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/sw.js').catch(() => undefined)
    })
  }

  window.addEventListener('online', () => {
    if (useAuthStore().modoOffline) {
      window.location.reload()
      return
    }
    void sincronizar()
  })

  void sincronizar()
}
