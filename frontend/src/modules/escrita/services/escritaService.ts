import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'

export type EscritaTarefa = components['schemas']['EscritaTarefa']
export type EscritaTentativa = components['schemas']['EscritaTentativa']
export type EscritaHistorico = components['schemas']['EscritaHistorico']
export type EscritaCorrecao = EscritaTentativa & { flashcards_criados: number; restantes_hoje: number }

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

export const escritaService = {
  historico() {
    return api.get<Resposta<EscritaHistorico>>('/escrita')
  },
  tarefa(nivel?: string) {
    return api.get<Resposta<EscritaTarefa>>('/escrita/tarefa', { params: nivel ? { nivel } : {} })
  },
  enviar(tarefaId: number, texto: string) {
    return api.post<Resposta<EscritaCorrecao>>('/escrita', { tarefa_id: tarefaId, texto })
  },
}
