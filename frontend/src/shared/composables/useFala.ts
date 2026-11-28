import { onBeforeUnmount, ref } from 'vue'

/** Velocidades oferecidas para ouvir a pronúncia (1 = normal) */
export const VELOCIDADES_FALA = [0.5, 0.75, 1, 1.25] as const
export type VelocidadeFala = (typeof VELOCIDADES_FALA)[number]

const CHAVE_VELOCIDADE = 'beready:velocidade-fala'

const lerVelocidade = (): VelocidadeFala => {
  try {
    const salva = Number(localStorage.getItem(CHAVE_VELOCIDADE))
    return VELOCIDADES_FALA.find((v) => v === salva) ?? 1
  } catch {
    return 1
  }
}

// Compartilhada entre as telas: a velocidade escolhida vale para todos os botões de ouvir
const velocidade = ref<VelocidadeFala>(lerVelocidade())

/**
 * Texto para fala com a voz do próprio navegador (speechSynthesis): sem backend e sem custo.
 */
export function useFala() {
  const suportado = typeof window !== 'undefined' && 'speechSynthesis' in window
  const falando = ref(false)

  // Prefere uma voz do idioma pedido (en-US, en-GB...); sem ela, o navegador escolhe pelo lang
  const vozPara = (lang: string): SpeechSynthesisVoice | undefined => {
    const vozes = window.speechSynthesis.getVoices()
    const base = lang.split('-')[0]
    return vozes.find((v) => v.lang === lang) ?? vozes.find((v) => v.lang.startsWith(base ?? ''))
  }

  const falar = (texto: string, opcoes: { lang?: string } = {}): void => {
    if (!suportado || !texto.trim()) return
    const lang = opcoes.lang || 'en-US'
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
    try {
      localStorage.setItem(CHAVE_VELOCIDADE, String(nova))
    } catch {
      // sem armazenamento (aba anônima etc.): vale só nesta sessão
    }
  }

  // Avança para a próxima velocidade da lista (volta para a primeira depois da última)
  const proximaVelocidade = (): void => {
    const i = VELOCIDADES_FALA.indexOf(velocidade.value)
    mudarVelocidade(VELOCIDADES_FALA[(i + 1) % VELOCIDADES_FALA.length] ?? 1)
  }

  onBeforeUnmount(parar)

  return { suportado, falando, falar, parar, velocidade, mudarVelocidade, proximaVelocidade }
}
