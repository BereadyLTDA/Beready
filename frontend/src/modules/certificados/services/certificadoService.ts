import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'

export type Certificado = components['schemas']['Certificado']

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

export const certificadoService = {
  // Certificados do aluno logado
  meus() {
    return api.get<Resposta<Certificado[]>>('/certificados')
  },
  // Verificação pública pelo código (sem login)
  verificar(codigo: string) {
    return api.get<Resposta<Certificado>>(`/certificados/verificar/${encodeURIComponent(codigo)}`, { skipAuthRefresh: true })
  },
}

/** Link público de verificação do certificado (vai impresso e é o que se compartilha) */
export const linkDoCertificado = (codigo: string): string => `${window.location.origin}/certificados/${codigo}`
