import { onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import { RECAPTCHA_JS_URL, RECAPTCHA_SITE_KEY } from '@/shared/config/env'

// Um único carregamento do script por página, compartilhado entre login e cadastro
let carregamento: Promise<void> | null = null

const EVENTOS_INTERACAO = ['pointerdown', 'keydown', 'focusin', 'touchstart'] as const

/**
 * reCAPTCHA v3: gera o token que o backend confere (login e cadastro).
 *
 * O script do Google (~190 KB) só é baixado quando a pessoa começa a interagir com a página
 * ou na hora de enviar, para não pesar no carregamento inicial (Lighthouse).
 */
export function useRecaptcha() {
  const { t } = useI18n()

  const carregar = (): Promise<void> => {
    if (!RECAPTCHA_SITE_KEY || !RECAPTCHA_JS_URL) {
      console.warn('VITE_RECAPTCHA_SITE_KEY/VITE_RECAPTCHA_JS_URL não configurados no .env')
      return Promise.resolve()
    }
    if (carregamento) return carregamento
    if (window.grecaptcha) return (carregamento = Promise.resolve())

    carregamento = new Promise<void>((resolve) => {
      const script = document.createElement('script')
      script.src = `${RECAPTCHA_JS_URL}?render=${RECAPTCHA_SITE_KEY}`
      script.async = true
      script.onload = () => resolve()
      // Falha de rede: gerarToken avisa que o reCAPTCHA não carregou; permite tentar de novo
      script.onerror = () => {
        carregamento = null
        script.remove()
        resolve()
      }
      document.head.appendChild(script)
    })
    return carregamento
  }

  const aoInteragir = (): void => {
    pararDeEsperar()
    void carregar()
  }
  const pararDeEsperar = (): void => {
    EVENTOS_INTERACAO.forEach((e) => document.removeEventListener(e, aoInteragir, true))
  }

  /** Baixa o script na primeira interação com a página (chamar no onMounted) */
  const carregarQuandoInteragir = (): void => {
    if (carregamento || window.grecaptcha) return
    EVENTOS_INTERACAO.forEach((e) => document.addEventListener(e, aoInteragir, { capture: true, passive: true }))
  }
  onBeforeUnmount(pararDeEsperar)

  const gerarToken = async (acao: 'login' | 'register'): Promise<string> => {
    const siteKey = RECAPTCHA_SITE_KEY
    if (!siteKey) throw new Error(t('login.recaptchaNotConfigured'))
    await carregar()
    const recaptcha = typeof window === 'undefined' ? undefined : window.grecaptcha
    if (!recaptcha) throw new Error(t('login.recaptchaNotLoaded'))
    // ready(): o script pode ter carregado mas ainda não estar pronto
    return new Promise((resolve, reject) => {
      recaptcha.ready(() => {
        recaptcha.execute(siteKey, { action: acao }).then(resolve).catch(reject)
      })
    })
  }

  return { carregar, carregarQuandoInteragir, gerarToken }
}
