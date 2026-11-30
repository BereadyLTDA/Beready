import { ref, computed, onMounted } from 'vue'
import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'
import type { MetaDiaria } from '@/modules/conquistas/services/conquistaService'
import type { NivelamentoResultado } from '@/modules/nivelamento/services/nivelamentoService'
import { formatTempoEstudo } from '@/shared/utils/formatTempoEstudo'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'

interface DashboardResumo {
  progresso: components['schemas']['Progresso']
  revisoes_pendentes: number
  meta_diaria: MetaDiaria
  nivelamento: NivelamentoResultado | null
}

interface StatsData {
  flashcardsCount: number
  acertoRate: number
  sequenciaAtual: number
  tempoEstudo: string
  progressoGeral: number
}

/**
 * Dados do dashboard numa chamada só (GET /dashboard/resumo): progresso, revisões pendentes,
 * meta do dia e nivelamento.
 */
export function useDashboard() {
  const { t } = useI18n()
  const authStore = useAuthStore()
  const user = computed(() => authStore.user)
  const loading = ref(false)
  // true quando o resumo respondeu (com sucesso ou erro): o conteúdo entra de uma vez
  const carregado = ref(false)
  const stats = ref<StatsData>({
    flashcardsCount: 0,
    acertoRate: 0,
    sequenciaAtual: 0,
    tempoEstudo: formatTempoEstudo(0),
    progressoGeral: 0,
  })
  const revisoesPendentes = ref(0)
  const meta = ref<MetaDiaria | null>(null)
  const resultadoNivel = ref<NivelamentoResultado | null>(null)
  // Só mostra o convite depois de saber que o aluno não fez o teste (não em caso de erro)
  const semNivelamento = ref(false)

  const userName = computed(() => {
    if (user.value?.nome) {
      return user.value.nome.split(' ')[0]
    }
    return t('common.usuario')
  })

  const motivationalMessage = computed(() => {
    const dias = stats.value.sequenciaAtual
    if (dias >= 7) {
      return t('dashboard.motivacional.alta', { dias })
    }
    if (dias >= 3) {
      return t('dashboard.motivacional.media', { dias })
    }
    return t('dashboard.motivacional.padrao')
  })

  const carregar = async (): Promise<void> => {
    if (!user.value) return

    loading.value = true
    try {
      const { data } = await api.get<{ success: boolean; data: DashboardResumo }>('/dashboard/resumo')
      const resumo = data.data
      const p = resumo.progresso
      stats.value = {
        flashcardsCount: p.flashcards_concluidos ?? 0,
        sequenciaAtual: p.sequencia_atual ?? 0,
        tempoEstudo: formatTempoEstudo(p.tempo_total_estudo ?? 0),
        acertoRate: p.taxa_acerto ?? 0,
        progressoGeral: Math.min(100, p.progresso_geral ?? 0),
      }
      revisoesPendentes.value = resumo.revisoes_pendentes
      meta.value = resumo.meta_diaria
      resultadoNivel.value = resumo.nivelamento
      semNivelamento.value = resumo.nivelamento === null
    } catch {
      // 401 já é tratado pelo interceptor do api (refresh/logout centralizado);
      // demais erros: o dashboard mantém os valores zerados
    } finally {
      loading.value = false
      carregado.value = true
    }
  }

  onMounted(() => {
    carregar()
  })

  return {
    user,
    loading,
    carregado,
    userName,
    stats,
    motivationalMessage,
    revisoesPendentes,
    meta,
    resultadoNivel,
    semNivelamento,
  }
}
