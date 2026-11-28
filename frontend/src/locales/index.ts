import { watch } from 'vue'
import { createI18n } from 'vue-i18n'
// Só o português (idioma padrão e de fallback) vai no pacote inicial; os outros 13 idiomas
// são baixados sob demanda, quando escolhidos (cada um tem ~50 KB)
import ptBR from './pt-BR'

// Códigos de idioma do app (chaves das mensagens e de `idiomas.*`)
export const SUPPORTED_LOCALES = ['pt', 'en', 'es', 'fr', 'de', 'it', 'ja', 'ko', 'ru', 'nl', 'sv', 'pl', 'tr', 'ar'] as const
export type AppLocale = (typeof SUPPORTED_LOCALES)[number]

/**
 * Converte um valor de idioma (do banco, do navegador ou do localStorage) para o
 * código do app: 'pt-BR' / 'pt_BR' / 'pt' -> 'pt', 'en-US' -> 'en'. Null se não suportado.
 */
export const toAppLocale = (value?: string | null): AppLocale | null => {
  const code = (String(value ?? '').split(/[-_]/)[0] ?? '').toLowerCase()
  return (SUPPORTED_LOCALES as readonly string[]).includes(code) ? (code as AppLocale) : null
}

/**
 * Valor gravado em users.idioma_preferido. Mantém 'pt-BR' (padrão do banco) para o português.
 */
export const toUserLanguage = (locale: AppLocale): string => (locale === 'pt' ? 'pt-BR' : locale)

/**
 * Opções de idioma do usuário (cadastro e perfil): os 14 idiomas do app, com o valor
 * no formato de users.idioma_preferido e o rótulo traduzido (`idiomas.*`).
 */
export const userLanguageOptions = (t: (key: string) => string): { value: string; label: string }[] =>
  SUPPORTED_LOCALES.map((code) => ({ value: toUserLanguage(code), label: t(`idiomas.${code}`) }))

// Rótulo traduzido de um valor de idioma salvo (ex.: 'pt-BR' -> "Português")
export const userLanguageLabel = (t: (key: string) => string, value?: string | null): string | null => {
  const locale = toAppLocale(value)
  return locale ? t(`idiomas.${locale}`) : null
}

// Antes do login: idioma salvo no localStorage ou o do navegador.
// Logado, vale users.idioma_preferido (aplicado pelo store de auth).
const getSavedLocale = (): AppLocale => {
  let saved: string | null = null
  try {
    saved = localStorage.getItem('app_locale')
  } catch {
    // Armazenamento indisponível
  }
  return toAppLocale(saved) ?? toAppLocale(navigator.language) ?? 'pt'
}

type Mensagens = typeof ptBR

const CARREGADORES: Record<Exclude<AppLocale, 'pt'>, () => Promise<{ default: Mensagens }>> = {
  en: () => import('./en-US'),
  es: () => import('./es-ES'),
  fr: () => import('./fr-FR'),
  de: () => import('./de'),
  it: () => import('./it'),
  ja: () => import('./ja'),
  ko: () => import('./ko'),
  ru: () => import('./ru'),
  nl: () => import('./nl'),
  sv: () => import('./sv'),
  pl: () => import('./pl'),
  tr: () => import('./tr'),
  ar: () => import('./ar'),
}

const i18n = createI18n({
  legacy: false,
  // Começa em português; main.ts carrega o idioma salvo antes de montar o app
  locale: 'pt',
  fallbackLocale: 'pt',
  messages: { pt: ptBR },
})

// Idiomas escritos da direita para a esquerda
const RTL_LOCALES = ['ar']

/**
 * Ajusta lang e dir do <html> para o idioma atual (árabe => rtl).
 */
export const applyDocumentLocale = (locale: string): void => {
  document.documentElement.lang = locale
  document.documentElement.dir = RTL_LOCALES.includes(locale) ? 'rtl' : 'ltr'
}

const carregados = new Set<AppLocale>(['pt'])
// Última troca pedida: se duas trocas se cruzarem, vale a mais recente
let ultimoPedido: AppLocale | null = null

/** Baixa as mensagens do idioma (uma vez) e registra no i18n */
export const loadLocaleMessages = async (locale: AppLocale): Promise<void> => {
  if (carregados.has(locale) || locale === 'pt') return
  const modulo = await CARREGADORES[locale]()
  i18n.global.setLocaleMessage(locale, modulo.default)
  carregados.add(locale)
}

/**
 * Troca o idioma do app (baixando as mensagens se preciso), persiste a escolha e ajusta
 * lang/dir do documento.
 */
export const setLocale = async (value: string): Promise<void> => {
  const locale = toAppLocale(value)
  if (!locale) return
  ultimoPedido = locale
  try {
    await loadLocaleMessages(locale)
  } catch (err) {
    // Sem rede para baixar o idioma: continua no atual
    console.error('Não foi possível carregar o idioma', locale, err)
    return
  }
  if (ultimoPedido !== locale) return
  // O tipo do i18n só conhece "pt" (o único idioma no pacote inicial)
  ;(i18n.global.locale as unknown as { value: AppLocale }).value = locale
  try {
    localStorage.setItem('app_locale', locale)
  } catch {
    // Armazenamento indisponível: a troca vale só para esta sessão
  }
}

/** Idioma salvo neste navegador (ou o do sistema), aplicado antes de montar o app */
export const initLocale = (): Promise<void> => setLocale(getSavedLocale())

// Boot + qualquer troca posterior de idioma (de onde quer que venha)
applyDocumentLocale(i18n.global.locale.value)
watch(
  () => i18n.global.locale.value,
  (locale) => applyDocumentLocale(locale),
)

export default i18n
