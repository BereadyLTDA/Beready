import { ref, reactive } from 'vue'
import { preferenciaService } from '../services/preferenciaService'
import { useAlert } from '@/shared/composables/useAlert'
import { useI18n } from 'vue-i18n'
import { applyTheme, themeFromPreferences } from '@/shared/composables/useTheme'
import { definirSotaque, isSotaque, type Sotaque } from '@/shared/composables/useFala'

// Tipo para erro da API
interface ApiError {
  response?: {
    status?: number
    data?: {
      message?: string
    }
  }
  message?: string
}

export function usePreferencias() {
  const { t } = useI18n()
  const loading = ref(false)
  const saving = ref(false)
  const { success, error } = useAlert()

  const form = reactive({
    tema: 'claro' as 'claro' | 'escuro',
    modo_daltonico: false,
    notificacoes_ativas: true,
    som_ativo: true,
    traducao_automatica: true,
    preferencia_dificuldade: 'intermediario' as
      | 'iniciante'
      | 'intermediario'
      | 'avancado'
      | 'adaptativo',
    meta_diaria_minutos: 45,
    meta_diaria_cards: 10,
    sotaque: 'en-US' as Sotaque,
    erros_viram_flashcards: true,
  })

  // Classes de tema são escritas só por useTheme.applyTheme (fonte única)
  const aplicarPreferenciasGlobais = () => {
    applyTheme(themeFromPreferences(form))
  }

  const fetchPreferencias = async (usuarioId: number) => {
    loading.value = true
    try {
      const response = await preferenciaService.getByUsuario(usuarioId)
      if (response.data.success && response.data.data) {
        const data = response.data.data
        form.tema = data.tema || 'claro'
        form.modo_daltonico = data.modo_daltonico || false
        form.notificacoes_ativas =
          data.notificacoes_ativas !== undefined ? data.notificacoes_ativas : true
        form.som_ativo = data.som_ativo !== undefined ? data.som_ativo : true
        form.traducao_automatica =
          data.traducao_automatica !== undefined ? data.traducao_automatica : true
        form.preferencia_dificuldade = data.preferencia_dificuldade || 'intermediario'
        form.meta_diaria_minutos = data.meta_diaria_minutos || 45
        form.meta_diaria_cards = data.meta_diaria_cards || 10
        form.sotaque = isSotaque(data.sotaque) ? data.sotaque : 'en-US'
        form.erros_viram_flashcards = data.erros_viram_flashcards ?? true
        definirSotaque(form.sotaque)
        aplicarPreferenciasGlobais()
      }
      return form
    } catch (err: unknown) {
      console.error('Erro ao carregar preferências:', err)
      const apiError = err as ApiError
      if (apiError.response?.status !== 404) {
        error(apiError.response?.data?.message || t('errors.serverError'))
      }
      throw err
    } finally {
      loading.value = false
    }
  }

  /**
   * Aparência (tema e modo daltônico): aplica na hora e grava só esses campos, como o idioma.
   * O resto do formulário continua esperando o botão Salvar. Se a gravação falhar, desfaz.
   */
  const salvarAparencia = async (mudanca: Partial<{ tema: 'claro' | 'escuro'; modo_daltonico: boolean }>) => {
    const anterior = { tema: form.tema, modo_daltonico: form.modo_daltonico }
    Object.assign(form, mudanca)
    aplicarPreferenciasGlobais()
    try {
      const response = await preferenciaService.salvarCampos({ tema: form.tema, modo_daltonico: form.modo_daltonico })
      if (!response.data.success) throw new Error(response.data.message)
    } catch (err: unknown) {
      console.error('Erro ao salvar a aparência:', err)
      Object.assign(form, anterior)
      aplicarPreferenciasGlobais()
      error(t('preferencias.aparenciaNaoSalva'))
    }
  }

  /** Sotaque: como a aparência, vale e é salvo na hora; se a gravação falhar, desfaz */
  const salvarSotaque = async (novo: Sotaque) => {
    const anterior = form.sotaque
    form.sotaque = novo
    definirSotaque(novo)
    try {
      const response = await preferenciaService.salvarCampos({ sotaque: novo })
      if (!response.data.success) throw new Error(response.data.message)
    } catch (err: unknown) {
      console.error('Erro ao salvar o sotaque:', err)
      form.sotaque = anterior
      definirSotaque(anterior)
      error(t('preferencias.sotaqueNaoSalvo'))
    }
  }

  const savePreferencias = async (usuarioId: number) => {
    saving.value = true
    try {
      const data = {
        usuario_id: usuarioId,
        tema: form.tema,
        modo_daltonico: form.modo_daltonico,
        notificacoes_ativas: form.notificacoes_ativas,
        som_ativo: form.som_ativo,
        traducao_automatica: form.traducao_automatica,
        preferencia_dificuldade: form.preferencia_dificuldade,
        meta_diaria_minutos: form.meta_diaria_minutos,
        meta_diaria_cards: form.meta_diaria_cards,
        sotaque: form.sotaque,
        erros_viram_flashcards: form.erros_viram_flashcards,
      }

      const response = await preferenciaService.save(data)
      if (response.data.success) {
        aplicarPreferenciasGlobais()
        success(t('preferencias.salvarSucesso'))
      } else {
        error(response.data.message || t('preferencias.errorSave'))
      }
    } catch (err: unknown) {
      console.error('Erro ao salvar preferências:', err)
      const apiError = err as ApiError
      error(apiError.response?.data?.message || t('errors.networkError'))
    } finally {
      saving.value = false
    }
  }

  return {
    form,
    loading,
    saving,
    fetchPreferencias,
    savePreferencias,
    salvarAparencia,
    salvarSotaque,
    aplicarPreferenciasGlobais,
  }
}