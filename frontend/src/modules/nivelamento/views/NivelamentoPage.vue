<template>
  <PageContainer size="md" class="nivelamento">
    <PageHeader :title="$t('nivelamento.titulo')" :subtitle="$t('nivelamento.subtitulo')" icon="academic-cap" back-to="/dashboard" />

    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <!-- Resultado (acabou de terminar ou já tinha feito) -->
    <BaseCard v-else-if="resultado" as="section" class="nivelamento__resultado text-center" highlight="success">
      <p class="text-sm font-semibold text-text-muted">{{ $t('nivelamento.seuNivel') }}</p>
      <p class="nivelamento__nivel mt-2 text-5xl font-bold text-primary">{{ resultado.nivel }}</p>
      <p class="mt-1 text-lg font-semibold text-text">{{ $t(`nivelamento.niveis.${resultado.nivel}.nome`) }}</p>
      <p class="mx-auto mt-3 max-w-measure text-text-muted">{{ $t(`nivelamento.niveis.${resultado.nivel}.descricao`) }}</p>
      <p class="mt-4 text-sm text-text-muted">
        {{ $t(`nivelamento.modos.${resultado.modo}.nome`) }}
        · {{ $t('nivelamento.acertos', { acertos: resultado.acertos, total: resultado.total }) }}
        · {{ $t('nivelamento.refazerEm', { data: formatDate(resultado.pode_refazer_em) }) }}
      </p>

      <!-- Evolução entre os testes -->
      <div v-if="resultado.historico.length > 1" class="nivelamento__historico mt-6">
        <h2 class="text-sm font-semibold text-text">{{ $t('nivelamento.historico') }}</h2>
        <ol class="mt-2 flex flex-wrap items-center justify-center gap-2 text-sm">
          <li v-for="(item, i) in resultado.historico" :key="item.concluido_em" class="flex items-center gap-2">
            <BaseIcon v-if="i > 0" name="arrow-right" class="size-4 text-text-muted rtl:rotate-180" />
            <span class="rounded-md bg-surface-muted px-2 py-1">
              <span class="font-semibold text-text">{{ item.nivel }}</span>
              <span class="text-text-muted"> · {{ formatDate(item.concluido_em) }}</span>
            </span>
          </li>
        </ol>
      </div>

      <div class="mt-6 flex flex-wrap justify-center gap-3">
        <BaseButton to="/flashcards" icon="document">{{ $t('nivelamento.comecarEstudar') }}</BaseButton>
        <BaseButton to="/dashboard" variant="secondary">{{ $t('common.voltarDashboard') }}</BaseButton>
      </div>
    </BaseCard>

    <!-- Questão atual -->
    <BaseCard v-else-if="estado?.questao" as="section" class="nivelamento__questao" :aria-label="$t('nivelamento.questao')">
      <BaseProgress
        :value="estado.respondidas"
        :max="estado.total"
        :label="$t('nivelamento.progresso')"
        :value-text="$t('nivelamento.posicao', { atual: estado.respondidas + 1, total: estado.total })"
        show-label
      />
      <fieldset class="mt-6 border-0 p-0" :disabled="enviando">
        <legend class="nivelamento__enunciado mb-4 text-xl font-semibold text-text" lang="en">{{ estado.questao.enunciado }}</legend>
        <div class="flex flex-col gap-3">
          <!-- A alternativa marcada antes (ao voltar) aparece destacada; clicar em outra troca a resposta -->
          <BaseButton
            v-for="(alt, i) in estado.questao.alternativas"
            :key="`${estado.questao.id}-${i}`"
            :variant="marcada === i ? 'primary' : 'secondary'"
            :icon-end="marcada === i ? 'check' : undefined"
            :aria-pressed="marcada === i"
            block
            class="justify-start"
            lang="en"
            @click="responder(i)"
          >
            {{ alt }}
          </BaseButton>
        </div>
      </fieldset>
      <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
        <BaseButton
          variant="ghost"
          icon="arrow-left"
          class="nivelamento__voltar"
          :disabled="!estado.pode_voltar || enviando"
          @click="voltar"
        >
          {{ $t('nivelamento.voltar') }}
        </BaseButton>
        <p class="text-sm text-text-muted" aria-live="polite">{{ aviso }}</p>
      </div>
    </BaseCard>

    <!-- Antes de começar: como funciona e o tamanho do teste -->
    <BaseCard v-else as="section" class="nivelamento__intro">
      <h2 class="text-xl font-semibold text-text">{{ $t('nivelamento.introTitulo') }}</h2>
      <ul class="mt-3 flex list-disc flex-col gap-1 ps-5 text-text-muted">
        <li>{{ $t('nivelamento.introQuestoes') }}</li>
        <li>{{ $t('nivelamento.introAdaptativo') }}</li>
        <li>{{ $t('nivelamento.introVoltar') }}</li>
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
          class="nivelamento__modo h-auto justify-between py-3 text-start"
          @click="modo = opcao.modo"
        >
          <span class="flex min-w-0 flex-col">
            <span class="font-semibold">{{ $t(`nivelamento.modos.${opcao.modo}.nome`) }}</span>
            <span class="text-sm font-normal opacity-90">
              {{ $t('nivelamento.modoDetalhe', { questoes: opcao.questoes, minutos: opcao.minutos }) }}
            </span>
          </span>
          <BaseIcon name="check" class="size-5 shrink-0" :class="modo === opcao.modo ? '' : 'invisible'" aria-hidden="true" />
        </BaseButton>
      </div>
      <p class="mt-2 text-sm text-text-muted">{{ $t(`nivelamento.modos.${modo}.descricao`) }}</p>

      <div class="mt-6 flex flex-wrap gap-3">
        <BaseButton icon="arrow-right" :loading="enviando" @click="iniciar">{{ $t('nivelamento.comecar') }}</BaseButton>
        <BaseButton to="/dashboard" variant="secondary">{{ $t('nivelamento.depois') }}</BaseButton>
      </div>
    </BaseCard>
  </PageContainer>
</template>

<script setup lang="ts">
import { onMounted, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { useAuthStore } from '@/stores/auth'
import { formatDate } from '@/shared/utils/intl'
import { BaseButton, BaseCard, BaseIcon, BaseProgress, BaseSpinner, PageContainer, PageHeader } from '@/shared/components/ui'
import {
  MODOS_NIVELAMENTO,
  nivelamentoService,
  type NivelamentoEstado,
  type NivelamentoModo,
  type NivelamentoResultado,
} from '../services/nivelamentoService'

const { t } = useI18n()
const { error } = useAlert()
const authStore = useAuthStore()
const modoLabelId = `nivelamento-modo-${useId()}`

const carregando = ref(true)
const enviando = ref(false)
const modo = ref<NivelamentoModo>('rapido')
const estado = ref<NivelamentoEstado | null>(null)
const resultado = ref<NivelamentoResultado | null>(null)
// Alternativa marcada antes de voltar para a questão (null numa questão nova)
const marcada = ref<number | null>(null)
const aviso = ref('')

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

const iniciar = async () => {
  enviando.value = true
  try {
    const { data } = await nivelamentoService.iniciar(modo.value)
    estado.value = data.data
    marcada.value = null
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}

const responder = async (alternativa: number) => {
  if (!estado.value || enviando.value) return
  enviando.value = true
  try {
    const { data } = await nivelamentoService.responder(estado.value.id, alternativa)
    // Sem dizer se acertou: com o voltar, isso permitiria corrigir as respostas
    aviso.value = t('nivelamento.respostaRegistrada')
    marcada.value = null
    estado.value = data.data
    if (data.data.concluido && data.data.resultado) {
      resultado.value = data.data.resultado
      // O nível do perfil foi substituído pelo resultado do teste
      if (authStore.user) {
        authStore.setUser({
          ...authStore.user,
          nivel_ingles: data.data.resultado.nivel_ingles,
          nivel_cefr: data.data.resultado.nivel,
          nivel_origem: 'teste',
          nivel_atualizado_em: data.data.resultado.concluido_em,
        })
      }
    }
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}

const voltar = async () => {
  if (!estado.value?.pode_voltar || enviando.value) return
  enviando.value = true
  try {
    const { data } = await nivelamentoService.voltar(estado.value.id)
    estado.value = data.data
    marcada.value = data.data.alternativa_anterior
    aviso.value = t('nivelamento.voltou', { atual: data.data.respondidas + 1 })
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}
</script>
