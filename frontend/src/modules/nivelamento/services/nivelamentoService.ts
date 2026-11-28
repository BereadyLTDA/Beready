import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'

export type NivelamentoEstado = components['schemas']['NivelamentoEstado']
export type NivelamentoResultado = components['schemas']['NivelamentoResultado']
export type NivelamentoModo = components['schemas']['NivelamentoModo']

/** Modos na ordem da tela, com o número de questões (o servidor é quem decide o tamanho) */
export const MODOS_NIVELAMENTO: { modo: NivelamentoModo; questoes: number; minutos: number }[] = [
  { modo: 'rapido', questoes: 15, minutos: 5 },
  { modo: 'moderado', questoes: 30, minutos: 10 },
  { modo: 'completo', questoes: 50, minutos: 20 },
]

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

export const nivelamentoService = {
  // Começa ou continua o teste; a correção é toda feita no servidor
  iniciar(modo: NivelamentoModo) {
    return api.post<Resposta<NivelamentoEstado>>('/nivelamento/iniciar', { modo })
  },
  responder(id: number, alternativa: number) {
    return api.post<Resposta<NivelamentoEstado>>(`/nivelamento/${id}/responder`, { alternativa })
  },
  // Desfaz a última resposta; as questões seguintes são refeitas a partir dali
  voltar(id: number) {
    return api.post<Resposta<NivelamentoEstado & { alternativa_anterior: number | null }>>(`/nivelamento/${id}/voltar`)
  },
  resultado() {
    return api.get<Resposta<NivelamentoResultado | null>>('/nivelamento/resultado')
  },
}
