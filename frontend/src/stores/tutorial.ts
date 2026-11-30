import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '@/core/services/api'
import { TUTORIAIS, temTutorial, type PassoTutorial } from '@/shared/tutoriais/telas'

/** Desliga a abertura automática (testes e2e; também serve para quem não quer tutoriais) */
export const CHAVE_SEM_TUTORIAL = 'beready:sem-tutorial'

export const tutorialDesligado = (): boolean => {
  try {
    return localStorage.getItem(CHAVE_SEM_TUTORIAL) === '1'
  } catch {
    return false
  }
}

const alvoDe = (passo: PassoTutorial): HTMLElement | null => {
  if (!passo.alvo) return null
  for (const seletor of passo.alvo.split(',')) {
    const el = document.querySelector<HTMLElement>(seletor.trim())
    if (el && el.getClientRects().length > 0) return el
  }
  return null
}

/**
 * Tutorial de cada tela: os que o aluno já viu (salvos na conta, em preferencias_usuario) e o que
 * está aberto agora (tela e passo).
 */
export const useTutorialStore = defineStore('tutorial', () => {
  const vistos = ref<string[]>([])
  // true quando a lista de vistos já veio do servidor (sem isso, não abre sozinho)
  const carregado = ref(false)
  const tela = ref<string | null>(null)
  // Índices (no TUTORIAIS[tela]) dos passos que têm o alvo na tela agora
  const passos = ref<number[]>([])
  const atual = ref(0)

  const definirVistos = (lista: unknown) => {
    vistos.value = Array.isArray(lista) ? lista.filter((t): t is string => typeof t === 'string') : []
    carregado.value = true
  }

  const iniciar = (nome: string) => {
    if (!temTutorial(nome)) return
    const todos = TUTORIAIS[nome]!
    passos.value = todos.map((p, i) => (p.opcional && !alvoDe(p) ? -1 : i)).filter((i) => i >= 0)
    if (!passos.value.length) return
    atual.value = 0
    tela.value = nome
  }

  /** Passo aberto: o índice dele na tela (para os textos) e o elemento destacado */
  const passoAtual = () => {
    if (!tela.value) return null
    const indice = passos.value[atual.value]
    if (indice === undefined) return null
    return { indice, alvo: alvoDe(TUTORIAIS[tela.value]![indice]!) }
  }

  const marcarVisto = async (nome: string) => {
    if (vistos.value.includes(nome)) return
    vistos.value = [...vistos.value, nome]
    try {
      await api.post('/preferencias/tutoriais', { tela: nome })
    } catch {
      // Sem salvar, o tutorial pode abrir de novo na próxima visita: não atrapalha o uso
    }
  }

  /** Fecha o tutorial (concluído, pulado ou fechado): conta como visto */
  const encerrar = () => {
    const nome = tela.value
    tela.value = null
    if (nome) void marcarVisto(nome)
  }

  const proximo = () => {
    if (atual.value < passos.value.length - 1) atual.value++
    else encerrar()
  }

  const anterior = () => {
    if (atual.value > 0) atual.value--
  }

  /** Mostra os tutoriais de novo em todas as telas (Preferências) */
  const rever = async (): Promise<boolean> => {
    try {
      await api.delete('/preferencias/tutoriais')
      vistos.value = []
      return true
    } catch {
      return false
    }
  }

  const limpar = () => {
    vistos.value = []
    carregado.value = false
    tela.value = null
  }

  return { vistos, carregado, tela, passos, atual, definirVistos, iniciar, passoAtual, proximo, anterior, encerrar, rever, limpar }
})
