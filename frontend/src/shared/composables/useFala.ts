import { onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'

/** Velocidades oferecidas para ouvir a pronúncia (1 = normal) */
export const VELOCIDADES_FALA = [0.5, 0.75, 1, 1.25] as const
export type VelocidadeFala = (typeof VELOCIDADES_FALA)[number]

/** Sotaques oferecidos para o inglês (preferência `sotaque`, salva no servidor) */
export const SOTAQUES = ['en-US', 'en-GB'] as const
export type Sotaque = (typeof SOTAQUES)[number]

const CHAVE_VELOCIDADE = 'beready:velocidade-fala'
// A voz fica só neste navegador: cada aparelho tem vozes diferentes
const CHAVE_VOZ = 'beready:voz-fala'

const ler = (chave: string): string | null => {
  try {
    return localStorage.getItem(chave)
  } catch {
    return null
  }
}

const gravar = (chave: string, valor: string | null): void => {
  try {
    if (valor === null) localStorage.removeItem(chave)
    else localStorage.setItem(chave, valor)
  } catch {
    // sem armazenamento (aba anônima etc.): vale só nesta sessão
  }
}

const lerVelocidade = (): VelocidadeFala => {
  const salva = Number(ler(CHAVE_VELOCIDADE))
  return VELOCIDADES_FALA.find((v) => v === salva) ?? 1
}

export const isSotaque = (valor: unknown): valor is Sotaque => SOTAQUES.includes(valor as Sotaque)

// Compartilhados entre as telas: valem para todos os botões de ouvir
const velocidade = ref<VelocidadeFala>(lerVelocidade())
const sotaque = ref<Sotaque>('en-US')
const vozPreferida = ref<string | null>(ler(CHAVE_VOZ))

const temSintese = (): boolean => typeof window !== 'undefined' && 'speechSynthesis' in window

/** Aplica o sotaque das preferências (chamado ao carregar e ao salvar as preferências) */
export const definirSotaque = (valor: unknown): void => {
  sotaque.value = isSotaque(valor) ? valor : 'en-US'
}

/**
 * Idioma que vai de fato para a voz: inglês segue o sotaque preferido; os outros idiomas
 * (ex.: uma tradução para o espanhol) ficam como vieram.
 */
export const idiomaDaFala = (lang?: string): string => {
  const pedido = lang || 'en-US'
  return pedido.toLowerCase().startsWith('en') ? sotaque.value : pedido
}

/**
 * Texto para fala com a voz do próprio navegador (speechSynthesis): sem backend e sem custo.
 */
export function useFala() {
  const suportado = temSintese()
  const falando = ref(false)

  // Voz escolhida nas preferências, se for do idioma pedido; senão a primeira do sotaque/idioma
  const vozPara = (lang: string): SpeechSynthesisVoice | undefined => {
    const vozes = window.speechSynthesis.getVoices()
    const base = lang.split('-')[0] ?? ''
    const escolhida = vozes.find((v) => v.voiceURI === vozPreferida.value)
    if (escolhida && escolhida.lang.replace('_', '-') === lang) return escolhida
    return vozes.find((v) => v.lang.replace('_', '-') === lang) ?? vozes.find((v) => v.lang.startsWith(base))
  }

  const falar = (texto: string, opcoes: { lang?: string } = {}): void => {
    if (!suportado || !texto.trim()) return
    const lang = idiomaDaFala(opcoes.lang)
    window.speechSynthesis.cancel()
    const fala = new SpeechSynthesisUtterance(texto)
    fala.lang = lang
    fala.rate = velocidade.value
    const voz = vozPara(lang)
    if (voz) fala.voice = voz
    fala.onend = () => (falando.value = false)
    fala.onerror = () => (falando.value = false)
    falando.value = true
    window.speechSynthesis.speak(fala)
  }

  const parar = (): void => {
    if (!suportado) return
    window.speechSynthesis.cancel()
    falando.value = false
  }

  const mudarVelocidade = (nova: VelocidadeFala): void => {
    velocidade.value = nova
    gravar(CHAVE_VELOCIDADE, String(nova))
  }

  // Avança para a próxima velocidade da lista (volta para a primeira depois da última)
  const proximaVelocidade = (): void => {
    const i = VELOCIDADES_FALA.indexOf(velocidade.value)
    mudarVelocidade(VELOCIDADES_FALA[(i + 1) % VELOCIDADES_FALA.length] ?? 1)
  }

  /** null = automática (a primeira voz do sotaque) */
  const escolherVoz = (voiceURI: string | null): void => {
    vozPreferida.value = voiceURI || null
    gravar(CHAVE_VOZ, vozPreferida.value)
  }

  onBeforeUnmount(parar)

  return {
    suportado,
    falando,
    falar,
    parar,
    velocidade,
    mudarVelocidade,
    proximaVelocidade,
    sotaque,
    vozPreferida,
    escolherVoz,
  }
}

/**
 * Vozes em inglês instaladas no navegador. Elas chegam de forma assíncrona (evento
 * voiceschanged), por isso a lista é reativa.
 */
export function useVozesIngles() {
  const vozes = shallowRef<SpeechSynthesisVoice[]>([])
  if (!temSintese()) return { vozes }

  const atualizar = () => {
    vozes.value = window.speechSynthesis.getVoices().filter((v) => v.lang.toLowerCase().startsWith('en'))
  }
  onMounted(() => {
    atualizar()
    window.speechSynthesis.addEventListener?.('voiceschanged', atualizar)
  })
  onBeforeUnmount(() => window.speechSynthesis.removeEventListener?.('voiceschanged', atualizar))

  return { vozes }
}
