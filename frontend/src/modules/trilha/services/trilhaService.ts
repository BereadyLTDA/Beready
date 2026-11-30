import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'

export type TrilhaVisao = components['schemas']['TrilhaVisao']
export type TrilhaLicao = components['schemas']['TrilhaLicao']
export type TrilhaResultado = components['schemas']['TrilhaResultado']

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

export const trilhaService = {
  visao() {
    return api.get<Resposta<TrilhaVisao>>('/trilha')
  },
  licao(id: number) {
    return api.get<Resposta<TrilhaLicao>>(`/trilha/licoes/${id}`)
  },
  // Uma resposta por exercício: índice da alternativa, texto (completar) ou null
  responder(id: number, respostas: (number | string | null)[]) {
    return api.post<Resposta<TrilhaResultado>>(`/trilha/licoes/${id}/responder`, { respostas })
  },
}
