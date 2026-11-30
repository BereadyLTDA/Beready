import { ref } from 'vue'
import type { Flashcard, NotaRevisao } from '@/core/types'

/**
 * Revisão de flashcards sem conexão.
 *  - A fila de revisão é guardada neste navegador sempre que é carregada com conexão.
 *  - Sem conexão, a tela usa a fila guardada e as avaliações ficam numa fila de envio.
 *  - Quando a conexão volta, as avaliações são enviadas na ordem em que foram feitas.
 * Fica só o conteúdo dos cards do próprio aluno (pergunta/resposta), apagado ao sair da conta.
 */
const CHAVE_CARDS = 'beready:revisao-offline'
const CHAVE_PENDENTES = 'beready:revisao-pendentes'

export interface AvaliacaoPendente {
  id: number
  nota: NotaRevisao
}

const ler = <T>(chave: string, padrao: T): T => {
  try {
    const bruto = localStorage.getItem(chave)
    return bruto ? (JSON.parse(bruto) as T) : padrao
  } catch {
    return padrao
  }
}
const gravar = (chave: string, valor: unknown): void => {
  try {
    localStorage.setItem(chave, JSON.stringify(valor))
  } catch {
    // Sem armazenamento: a revisão offline só não fica disponível
  }
}

/** Sem conexão agora (o navegador avisa; erro de rede sem resposta também conta) */
export const semConexao = ref(typeof navigator !== 'undefined' && navigator.onLine === false)

export const ehErroDeRede = (err: unknown): boolean => {
  if (semConexao.value) return true
  const e = err as { response?: unknown; code?: string } | null
  return !!e && typeof e === 'object' && !e.response && e.code === 'ERR_NETWORK'
}

export const guardarFila = (cards: Flashcard[]): void => gravar(CHAVE_CARDS, cards)

/** Fila guardada, sem os cards já avaliados offline (que esperam o envio) */
export const filaGuardada = (): Flashcard[] => {
  const avaliados = new Set(pendentes().map((p) => p.id))
  return ler<Flashcard[]>(CHAVE_CARDS, []).filter((c) => !avaliados.has(c.id))
}

export const pendentes = (): AvaliacaoPendente[] => ler<AvaliacaoPendente[]>(CHAVE_PENDENTES, [])
export const totalPendentes = ref(pendentes().length)

export const enfileirar = (id: number, nota: NotaRevisao): void => {
  const lista = [...pendentes(), { id, nota }]
  gravar(CHAVE_PENDENTES, lista)
  totalPendentes.value = lista.length
}

/**
 * Envia as avaliações guardadas. Para no primeiro erro de rede (tenta de novo depois); um card
 * que não existe mais (404) é descartado. Devolve quantas foram enviadas.
 */
export const enviarPendentes = async (enviar: (id: number, nota: NotaRevisao) => Promise<unknown>): Promise<number> => {
  let lista = pendentes()
  let enviadas = 0
  while (lista.length) {
    const [primeira, ...resto] = lista as [AvaliacaoPendente, ...AvaliacaoPendente[]]
    try {
      await enviar(primeira.id, primeira.nota)
      enviadas++
    } catch (err) {
      if (ehErroDeRede(err)) break
      const status = (err as { response?: { status?: number } }).response?.status
      if (status === undefined || status >= 500 || status === 401 || status === 429) break
    }
    lista = resto
    gravar(CHAVE_PENDENTES, lista)
  }
  totalPendentes.value = lista.length
  return enviadas
}

/** Ao sair da conta: nada do aluno fica no navegador */
export const limparRevisaoOffline = (): void => {
  try {
    localStorage.removeItem(CHAVE_CARDS)
    localStorage.removeItem(CHAVE_PENDENTES)
  } catch {
    // ignore
  }
  totalPendentes.value = 0
}

if (typeof window !== 'undefined') {
  window.addEventListener('online', () => (semConexao.value = false))
  window.addEventListener('offline', () => (semConexao.value = true))
}
