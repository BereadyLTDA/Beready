import { onBeforeUnmount, onMounted } from 'vue'
import { API_BASE_URL } from '@/shared/config/env'
import { progressoService } from '@/modules/progresso/services/progressoService'
import { useAuthStore } from '@/stores/auth'

export type AtividadeEstudo = 'flashcards' | 'quiz' | 'pronuncia' | 'trilha' | 'escrita'

// Sem mexer na tela por esse tempo, para de contar (aba aberta esquecida não vira horas de estudo)
const OCIOSO_MS = 2 * 60 * 1000
// De quanto em quanto tempo confere e, com 1 minuto acumulado, envia
const TICK_MS = 15 * 1000
const ENVIO_MINIMO_S = 60

const INTERACOES = ['pointerdown', 'keydown', 'touchstart', 'scroll'] as const

/**
 * Conta o tempo de estudo ativo numa tela e envia ao servidor aos poucos: a cada minuto
 * acumulado, ao sair da tela, ao esconder a aba e ao fechar a página. Assim sair no meio de
 * uma sessão, recarregar ou fechar a aba não perde o tempo já estudado.
 */
export function useTempoEstudo(atividade: AtividadeEstudo) {
  const authStore = useAuthStore()
  let pendenteMs = 0
  let ultimoTick = Date.now()
  let ultimaInteracao = Date.now()
  let timer: ReturnType<typeof setInterval> | null = null

  // Soma o tempo desde o último tick, sem passar de 2 minutos depois da última interação
  const acumular = (): void => {
    const agora = Date.now()
    if (document.visibilityState === 'visible') {
      const limite = Math.min(agora, ultimaInteracao + OCIOSO_MS)
      if (limite > ultimoTick) pendenteMs += limite - ultimoTick
    }
    ultimoTick = agora
  }

  const retirarSegundos = (): number => {
    const segundos = Math.floor(pendenteMs / 1000)
    pendenteMs -= segundos * 1000
    return segundos
  }

  /** Envia o que acumulou (chamado também pelas telas ao terminar ou recomeçar uma sessão) */
  const enviar = (): void => {
    acumular()
    const usuarioId = authStore.user?.id
    const segundos = retirarSegundos()
    if (!usuarioId || segundos <= 0) return
    progressoService.incrementarTempo(segundos, usuarioId, atividade).catch(() => {
      pendenteMs += segundos * 1000 // tenta de novo no próximo envio
    })
  }

  // Página sendo fechada: axios pode não terminar; fetch com keepalive sobrevive ao fechamento
  const enviarAoFechar = (): void => {
    acumular()
    const token = authStore.accessToken
    const segundos = retirarSegundos()
    if (!token || segundos <= 0) return
    try {
      void fetch(`${API_BASE_URL}/progresso/incrementar-tempo`, {
        method: 'POST',
        keepalive: true,
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` },
        body: JSON.stringify({ segundos, atividade }),
      }).catch(() => undefined)
    } catch {
      // Navegador sem keepalive: perde só este último trecho
    }
  }

  const aoInteragir = (): void => {
    // Voltou depois de ficar parado: recomeça a contar daqui
    if (Date.now() - ultimaInteracao > OCIOSO_MS) {
      acumular()
      ultimoTick = Date.now()
    }
    ultimaInteracao = Date.now()
  }

  const aoMudarVisibilidade = (): void => {
    if (document.visibilityState === 'hidden') {
      enviarAoFechar()
    } else {
      ultimoTick = Date.now()
      ultimaInteracao = Date.now()
    }
  }

  onMounted(() => {
    ultimoTick = Date.now()
    ultimaInteracao = Date.now()
    INTERACOES.forEach((e) => window.addEventListener(e, aoInteragir, { passive: true, capture: true }))
    document.addEventListener('visibilitychange', aoMudarVisibilidade)
    window.addEventListener('pagehide', enviarAoFechar)
    timer = setInterval(() => {
      acumular()
      if (pendenteMs >= ENVIO_MINIMO_S * 1000) enviar()
    }, TICK_MS)
  })

  onBeforeUnmount(() => {
    if (timer) clearInterval(timer)
    INTERACOES.forEach((e) => window.removeEventListener(e, aoInteragir, true))
    document.removeEventListener('visibilitychange', aoMudarVisibilidade)
    window.removeEventListener('pagehide', enviarAoFechar)
    enviar()
  })

  return { enviar }
}
