import { watch } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { tutorialDesligado, useTutorialStore } from '@/stores/tutorial'
import { temTutorial } from './telas'

// Espera a tela terminar de carregar (sem spinner no conteúdo) antes de abrir, até este limite
const ESPERA_MAXIMA_MS = 5000

/**
 * Abre sozinho o tutorial de uma tela na primeira visita (depois, só pelo "?"). Só para quem está
 * logado e depois de a lista de tutoriais vistos chegar do servidor.
 */
export function useTutorialAutomatico() {
  const route = useRoute()
  const authStore = useAuthStore()
  const store = useTutorialStore()

  watch(
    () => [route.name, authStore.isAuthenticated, store.carregado] as const,
    ([nome, logado, carregado]) => {
      if (!logado || !carregado || !temTutorial(nome) || store.vistos.includes(nome) || store.tela || tutorialDesligado()) return

      const inicio = Date.now()
      const tentar = () => {
        // Mudou de tela ou abriu outro tutorial enquanto esperava
        if (route.name !== nome || store.tela || store.vistos.includes(nome)) return
        const carregando = document.querySelector('#conteudo .ui-spinner, main .ui-spinner')
        if (carregando && Date.now() - inicio < ESPERA_MAXIMA_MS) {
          setTimeout(tentar, 250)
          return
        }
        store.iniciar(nome)
      }
      setTimeout(tentar, 600)
    },
    { immediate: true },
  )

  // Saiu da conta: esquece a lista (o próximo usuário carrega a dele)
  watch(
    () => authStore.isAuthenticated,
    (logado) => {
      if (!logado) store.limpar()
    },
  )

  // Trocou de tela com o tutorial aberto: fecha sem marcar como visto
  watch(
    () => route.name,
    () => {
      if (store.tela) store.tela = null
    },
  )
}
