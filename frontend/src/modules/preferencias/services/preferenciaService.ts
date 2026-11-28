import api from '@/core/services/api'
import type { Preferencia } from '@/core/types'

export const preferenciaService = {
  getByUsuario: (usuarioId: number) => {
    return api.get(`/preferencias/usuario/${usuarioId}`)
  },

  save: (data: Omit<Preferencia, 'id'>) => {
    return api.post('/preferencias', data)
  },

  // Só alguns campos (o servidor atualiza o que vier): usado pela aparência, salva na hora
  salvarCampos: (data: Partial<Omit<Preferencia, 'id'>>) => {
    return api.post('/preferencias', data)
  },
}
