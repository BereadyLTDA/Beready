<template>
  <PageContainer size="md" class="nivelamento">
    <PageHeader :title="$t('nivelamento.titulo')" :subtitle="$t('nivelamento.subtitulo')" icon="academic-cap" back-to="/dashboard" />

    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <!-- Resultado (acabou de terminar ou já tinha feito) -->
    <ResultadoNivelamento v-else-if="resultado" :resultado="resultado" />

    <!-- Teste em andamento: etapas e a etapa atual -->
    <BaseCard v-else-if="estado && !estado.concluido" as="section" class="nivelamento__teste" :aria-label="$t('nivelamento.questao')">
      <ol v-if="estado.habilidades.length > 1" class="nivelamento__etapas mb-6 flex list-none flex-wrap gap-2 p-0" :aria-label="$t('nivelamento.etapasTitulo')">
        <li
          v-for="(h, i) in estado.habilidades"
          :key="h"
          class="rounded-full px-3 py-1 text-xs font-semibold"
          :class="h === estado.etapa ? 'bg-primary text-primary-contrast' : i < indiceEtapa ? 'bg-success-soft text-text' : 'bg-surface-muted text-text-muted'"
          :aria-current="h === estado.etapa ? 'step' : undefined"
        >
          {{ i + 1 }}. {{ $t(`nivelamento.habilidades.${h}`) }}
        </li>
      </ol>

      <EtapaGramatica
        v-if="estado.etapa === 'gramatica' && estado.questao"
        :estado="estado"
        :enviando="enviando"
        :marcada="marcada"
        :pulada-antes="puladaAntes"
        @responder="responder"
        @voltar="voltar"
        @trocar="trocar"
      />
      <EtapaLeitura v-else-if="estado.etapa === 'leitura' && estado.leitura" :estado="estado" :enviando="enviando" @responder="responder" />
      <EtapaEscrita v-else-if="estado.etapa === 'escrita' && estado.escrita" :estado="estado" :enviando="enviando" @responder="responder" />
      <EtapaFala v-else-if="estado.etapa === 'fala' && estado.fala" :estado="estado" :enviando="enviando" @responder="responder" @pular="pularEtapa" />

      <p class="nivelamento__aviso mt-4 text-sm text-text-muted" aria-live="polite">{{ aviso }}</p>
    </BaseCard>

    <!-- Antes de começar: como funciona, o tamanho e as habilidades -->
    <BaseCard v-else as="section" class="nivelamento__intro">
      <h2 class="text-xl font-semibold text-text">{{ $t('nivelamento.introTitulo') }}</h2>
      <ul class="mt-3 flex list-disc flex-col gap-1 ps-5 text-text-muted">
        <li>{{ $t('nivelamento.introQuestoes') }}</li>
        <li>{{ $t('nivelamento.introAdaptativo') }}</li>
        <li>{{ $t('nivelamento.introVoltar') }}</li>
        <li>{{ $t('nivelamento.introNaoSei') }}</li>
        <li>{{ $t('nivelamento.introResultado') }}</li>
      </ul>

      <p :id="modoLabelId" class="mt-6 text-sm font-semibold text-text">{{ $t('nivelamento.escolhaModo') }}</p>
      <div class="nivelamento__modos mt-3 grid grid-cols-fit-48 gap-3" role="group" :aria-labelledby="modoLabelId">
        <BaseButton
          v-for="opcao in MODOS_NIVELAMENTO"
          :key="opcao.modo"
          :variant="modo === opcao.modo ? 'primary' : 'secondary'"
          :aria-pressed="modo === opcao.modo"
          block
          wrap
          class="nivelamento__modo h-auto py-3 text-start [&_.ui-button__label]:w-full"
          @click="modo = opcao.modo"
        >
          <span class="flex w-full items-center justify-between gap-3">
          <span class="flex min-w-0 flex-col">
            <span class="font-semibold">{{ $t(`nivelamento.modos.${opcao.modo}.nome`) }}</span>
            <span class="text-sm font-normal opacity-90">
              {{ $t('nivelamento.modoDetalhe', duracaoDoTeste(opcao.modo, habilidades)) }}
            </span>
          </span>
          <BaseIcon name="check" class="size-5 shrink-0" :class="modo === opcao.modo ? '' : 'invisible'" aria-hidden="true" />
          </span>
        </BaseButton>
      </div>
      <p class="mt-2 text-sm text-text-muted">{{ $t(`nivelamento.modos.${modo}.descricao`) }}</p>

      <!-- Habilidades: gramática e vocabulário sempre; as outras o aluno escolhe -->
      <fieldset class="nivelamento__habilidades mt-6 flex flex-col gap-3 border-0 p-0">
        <legend class="mb-1 p-0 text-sm font-semibold text-text">{{ $t('nivelamento.habilidadesTitulo') }}</legend>
        <p class="text-sm text-text-muted">{{ $t('nivelamento.habilidadesAjuda') }}</p>
        <BaseCheckbox :model-value="true" disabled :label="$t('nivelamento.habilidades.gramatica')" :hint="$t('nivelamento.habilidadesDescricao.gramatica')" />
        <BaseCheckbox
          v-for="h in HABILIDADES_OPCIONAIS"
          :key="h"
          :model-value="habilidades.includes(h)"
          :label="$t(`nivelamento.habilidades.${h}`)"
          :hint="h === 'fala' && !temReconhecimento ? $t('nivelamento.falaSemReconhecimento') : $t(`nivelamento.habilidadesDescricao.${h}`)"
          @update:model-value="alternarHabilidade(h, Boolean($event))"
        />
      </fieldset>

      <div class="mt-6 flex flex-wrap gap-3">
        <BaseButton icon="arrow-right" :loading="enviando" @click="iniciar">{{ $t('nivelamento.comecar') }}</BaseButton>
        <BaseButton to="/dashboard" variant="secondary">{{ $t('nivelamento.depois') }}</BaseButton>
      </div>
    </BaseCard>
  </PageContainer>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { useAuthStore } from '@/stores/auth'
import { useReconhecimentoVoz } from '@/shared/composables/useReconhecimentoVoz'
import { BaseButton, BaseCard, BaseCheckbox, BaseIcon, BaseSpinner, PageContainer, PageHeader } from '@/shared/components/ui'
import EtapaGramatica from '../components/EtapaGramatica.vue'
import EtapaLeitura from '../components/EtapaLeitura.vue'
import EtapaEscrita from '../components/EtapaEscrita.vue'
import EtapaFala from '../components/EtapaFala.vue'
import ResultadoNivelamento from '../components/ResultadoNivelamento.vue'
import {
  HABILIDADES_OPCIONAIS,
  MODOS_NIVELAMENTO,
  duracaoDoTeste,
  nivelamentoService,
  type MotivoTroca,
  type NivelamentoEstado,
  type NivelamentoHabilidade,
  type NivelamentoModo,
  type NivelamentoResultado,
  type RespostaEtapa,
} from '../services/nivelamentoService'

const { t } = useI18n()
const { error } = useAlert()
const authStore = useAuthStore()
const temReconhecimento = useReconhecimentoVoz().suportado
const modoLabelId = `nivelamento-modo-${useId()}`

const carregando = ref(true)
const enviando = ref(false)
const modo = ref<NivelamentoModo>('rapido')
const habilidades = ref<NivelamentoHabilidade[]>([])
const estado = ref<NivelamentoEstado | null>(null)
const resultado = ref<NivelamentoResultado | null>(null)
// Ao voltar: a alternativa marcada antes (ou se tinha pulado)
const marcada = ref<number | null>(null)
const puladaAntes = ref(false)
const aviso = ref('')

const indiceEtapa = computed(() => (estado.value ? estado.value.habilidades.indexOf(estado.value.etapa as never) : 0))

const alternarHabilidade = (h: NivelamentoHabilidade, incluir: boolean) => {
  const outras = habilidades.value.filter((x) => x !== h)
  // Mantém a ordem das etapas
  habilidades.value = HABILIDADES_OPCIONAIS.filter((x) => (x === h ? incluir : outras.includes(x)))
}

/** Foco no título da etapa/questão nova, para o leitor de tela começar dali */
const focar = async () => {
  await nextTick()
  document.getElementById('nivelamento-foco')?.focus()
}

onMounted(async () => {
  try {
    const { data } = await nivelamentoService.resultado()
    resultado.value = data.data
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    carregando.value = false
  }
})

/** Aplica o estado novo; anuncia troca de etapa e o fim do teste */
const aplicar = async (novo: NivelamentoEstado, mensagem: string) => {
  const etapaAntes = estado.value?.etapa
  estado.value = novo
  marcada.value = null
  puladaAntes.value = false
  aviso.value =
    etapaAntes && novo.etapa !== etapaAntes && !novo.concluido
      ? t('nivelamento.etapaConcluida', { nome: t(`nivelamento.habilidades.${novo.etapa}`) })
      : mensagem
  if (novo.concluido && novo.resultado) {
    resultado.value = novo.resultado
    // O nível do perfil foi substituído pelo resultado do teste
    if (authStore.user) {
      authStore.setUser({
        ...authStore.user,
        nivel_ingles: novo.resultado.nivel_ingles,
        nivel_cefr: novo.resultado.nivel,
        nivel_origem: 'teste',
        nivel_atualizado_em: novo.resultado.concluido_em,
      })
    }
  }
  await focar()
}

const executar = async (acao: () => Promise<void>) => {
  if (enviando.value) return
  enviando.value = true
  try {
    await acao()
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}

const iniciar = () =>
  executar(async () => {
    const { data } = await nivelamentoService.iniciar(modo.value, habilidades.value)
    await aplicar(data.data, '')
  })

const responder = (dados: RespostaEtapa) =>
  executar(async () => {
    const id = estado.value!.id
    const { data } = await nivelamentoService.responder(id, dados)
    // Sem dizer se acertou: com o voltar, isso permitiria corrigir as respostas
    await aplicar(data.data, 'pular' in dados ? t('nivelamento.puladaRegistrada') : t('nivelamento.respostaRegistrada'))
  })

const voltar = () =>
  executar(async () => {
    const { data } = await nivelamentoService.voltar(estado.value!.id)
    await aplicar(data.data, t('nivelamento.voltou', { atual: data.data.respondidas + 1 }))
    marcada.value = data.data.alternativa_anterior
    puladaAntes.value = !!data.data.pulada_anterior
  })

const trocar = (motivo: MotivoTroca) =>
  executar(async () => {
    const { data } = await nivelamentoService.trocar(estado.value!.id, motivo)
    await aplicar(data.data, t('nivelamento.trocada'))
  })

const pularEtapa = () =>
  executar(async () => {
    const { data } = await nivelamentoService.pularEtapa(estado.value!.id)
    await aplicar(data.data, t('nivelamento.falaPuladaAviso'))
  })
</script>
