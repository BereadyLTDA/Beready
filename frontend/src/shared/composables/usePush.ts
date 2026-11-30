import { ref } from 'vue'
import api from '@/core/services/api'
import type { ApiResponse } from '@/core/types'

/**
 * Notificações no navegador (Web Push) deste aparelho: o lembrete da meta do dia às 19h.
 * A inscrição é do navegador; cada aparelho liga a sua.
 */
export type EstadoPush = 'carregando' | 'indisponivel' | 'naoConfigurado' | 'negado' | 'ativo' | 'inativo'

const suportado = (): boolean =>
  typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window

// Chave VAPID (base64url) no formato que o pushManager.subscribe aceita
const chaveParaBytes = (base64url: string): Uint8Array<ArrayBuffer> => {
  const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/')
  const bruto = atob(base64)
  const bytes = new Uint8Array(new ArrayBuffer(bruto.length))
  for (let i = 0; i < bruto.length; i++) bytes[i] = bruto.charCodeAt(i)
  return bytes
}

// Sem service worker registrado (ex.: modo dev) o ready nunca resolve: desiste depois de um tempo
const registro = async (): Promise<ServiceWorkerRegistration | null> => {
  const existente = await navigator.serviceWorker.getRegistration()
  if (existente) return existente
  return Promise.race([
    navigator.serviceWorker.ready,
    new Promise<null>((resolve) => setTimeout(() => resolve(null), 3000)),
  ])
}

export function usePush() {
  const estado = ref<EstadoPush>('carregando')
  const ocupado = ref(false)
  let chave: string | null = null

  const verificar = async (): Promise<void> => {
    if (!suportado()) {
      estado.value = 'indisponivel'
      return
    }
    try {
      const { data } = await api.get<ApiResponse<{ chave_publica: string | null }>>('/push/chave')
      chave = data.data?.chave_publica ?? null
    } catch {
      chave = null
    }
    if (!chave) {
      estado.value = 'naoConfigurado'
      return
    }
    if (Notification.permission === 'denied') {
      estado.value = 'negado'
      return
    }
    const reg = await registro()
    const inscricao = reg ? await reg.pushManager.getSubscription() : null
    estado.value = inscricao ? 'ativo' : 'inativo'
  }

  const ativar = async (): Promise<boolean> => {
    if (!chave || ocupado.value) return false
    ocupado.value = true
    try {
      const permissao = await Notification.requestPermission()
      if (permissao !== 'granted') {
        estado.value = permissao === 'denied' ? 'negado' : 'inativo'
        return false
      }
      const reg = await registro()
      if (!reg) {
        estado.value = 'indisponivel'
        return false
      }
      const inscricao = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: chaveParaBytes(chave) })
      await api.post('/push/inscricao', inscricao.toJSON())
      estado.value = 'ativo'
      return true
    } catch {
      return false
    } finally {
      ocupado.value = false
    }
  }

  const desativar = async (): Promise<boolean> => {
    if (ocupado.value) return false
    ocupado.value = true
    try {
      const reg = await registro()
      const inscricao = reg ? await reg.pushManager.getSubscription() : null
      if (inscricao) {
        await api.delete('/push/inscricao', { data: { endpoint: inscricao.endpoint } }).catch(() => undefined)
        await inscricao.unsubscribe()
      }
      estado.value = 'inativo'
      return true
    } catch {
      return false
    } finally {
      ocupado.value = false
    }
  }

  return { estado, ocupado, verificar, ativar, desativar }
}
