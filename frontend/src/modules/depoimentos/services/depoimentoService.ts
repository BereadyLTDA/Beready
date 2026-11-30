import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'

export type Depoimento = components['schemas']['Depoimento']
export type DepoimentoPublico = components['schemas']['DepoimentoPublico']
export type DepoimentoAdmin = Depoimento & { nome: string; email: string }
export type StatusDepoimento = Depoimento['status']

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

export const depoimentoService = {
  // Pública: os aprovados (página Sobre)
  publicos() {
    return api.get<Resposta<DepoimentoPublico[]>>('/depoimentos', { skipAuthRefresh: true })
  },
  meu() {
    return api.get<Resposta<Depoimento | null>>('/depoimentos/meu')
  },
  salvar(texto: string, nota: number) {
    return api.post<Resposta<Depoimento>>('/depoimentos/meu', { texto, nota })
  },
  excluir() {
    return api.delete<Resposta<null>>('/depoimentos/meu')
  },
  // Admin
  listar(status: StatusDepoimento) {
    return api.get<Resposta<DepoimentoAdmin[]>>('/admin/depoimentos', { params: { status } })
  },
  moderar(id: number, status: 'aprovado' | 'recusado') {
    return api.post<Resposta<Depoimento>>(`/admin/depoimentos/${id}/moderar`, { status })
  },
}
