<template>
  <PageContainer size="md" class="escrita">
    <PageHeader :title="$t('escrita.titulo')" :subtitle="$t('escrita.subtitulo')" icon="pencil" back-to="/dashboard" />

    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <template v-else>
      <!-- Tarefa do nível (dá para trocar de nível ou de tarefa) -->
      <BaseCard v-if="tarefa" as="section" class="escrita__tarefa" :title="$t('escrita.tarefa')" title-tag="h2">
        <div class="flex flex-wrap items-end gap-3">
          <BaseSelect
            class="escrita__nivel min-w-40"
            :model-value="nivel"
            :label="$t('escrita.nivel')"
            :options="nivelOptions"
            @update:model-value="trocarNivel(String($event))"
          />
          <BaseButton variant="secondary" icon="refresh" :loading="sorteando" @click="sortear">{{ $t('escrita.outraTarefa') }}</BaseButton>
        </div>
        <p class="mt-4 whitespace-pre-line rounded-lg border border-solid border-border bg-surface-muted p-4 text-text" lang="en">{{ tarefa.enunciado }}</p>

        <form class="mt-4 flex flex-col gap-3" @submit.prevent="enviar">
          <BaseTextarea
            v-model="texto"
            class="escrita__texto"
            :label="$t('escrita.suaResposta')"
            :hint="$t('escrita.instrucao', { min: tarefa.min_palavras, max: tarefa.max_palavras })"
            :rows="8"
            :disabled="enviando"
            lang="en"
            spellcheck="false"
          />
          <p class="text-sm tabular-nums" :class="dentroDoLimite ? 'text-success' : 'text-text-muted'">
            {{ $t('nivelamento.palavras', palavras) }}
            <span v-if="palavras < tarefa.min_palavras"> · {{ $t('nivelamento.faltamPalavras', tarefa.min_palavras - palavras) }}</span>
            <span v-else-if="palavras > tarefa.max_palavras"> · {{ $t('nivelamento.passouPalavras', palavras - tarefa.max_palavras) }}</span>
          </p>
          <p class="text-sm text-text-muted">{{ restantes > 0 ? $t('escrita.restantes', { n: restantes, total: limiteDiario }) : $t('escrita.limite') }}</p>
          <BaseButton type="submit" icon="sparkles" :loading="enviando" :disabled="!dentroDoLimite || restantes <= 0">
            {{ enviando ? $t('escrita.corrigindo') : $t('escrita.corrigir') }}
          </BaseButton>
        </form>
      </BaseCard>

      <!-- Correção -->
      <BaseCard v-if="correcao" id="escrita-correcao" tabindex="-1" as="section" class="escrita__correcao mt-6 outline-hidden" :title="$t('escrita.resultado')" title-tag="h2">
        <CorrecaoEscrita :tentativa="correcao" />
        <p v-if="correcao.flashcards_criados" class="mt-3 text-sm text-text-muted">{{ $t('erros.quiz', correcao.flashcards_criados) }}</p>
        <BaseButton class="mt-4" variant="secondary" icon="pencil" @click="escreverOutro">{{ $t('escrita.escreverOutro') }}</BaseButton>
      </BaseCard>

      <!-- Histórico -->
      <section class="escrita__historico mt-8" aria-labelledby="escrita-historico">
        <h2 id="escrita-historico" class="text-lg font-semibold text-text">{{ $t('escrita.historico') }}</h2>
        <p v-if="!historico.length" class="mt-2 text-text-muted">{{ $t('escrita.semHistorico') }}</p>
        <ul v-else class="mt-3 flex list-none flex-col gap-2 p-0" role="list">
          <li v-for="item in historico" :key="item.id">
            <details class="rounded-lg border border-solid border-border bg-surface">
              <summary class="flex min-h-control cursor-pointer list-none flex-wrap items-center gap-2 px-4 py-3 text-text focus-visible:focus-ring [&::-webkit-details-marker]:hidden">
                <BaseBadge variant="primary" size="sm">{{ item.nivel }}</BaseBadge>
                <span class="min-w-0 flex-1 truncate" lang="en">{{ item.enunciado }}</span>
                <span class="text-sm text-text-muted">{{ formatDate(item.criado_em) }}</span>
              </summary>
              <div class="px-4 pb-4">
                <p class="mb-3 whitespace-pre-line text-sm text-text" lang="en">{{ item.texto }}</p>
                <CorrecaoEscrita :tentativa="item" />
              </div>
            </details>
          </li>
        </ul>
      </section>
    </template>
  </PageContainer>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { useTempoEstudo } from '@/shared/composables/useTempoEstudo'
import { formatDate } from '@/shared/utils/intl'
import { NIVEIS_CEFR, nomeNivelCefr } from '@/shared/utils/nivelCefr'
import { useAuthStore } from '@/stores/auth'
import { BaseBadge, BaseButton, BaseCard, BaseSelect, BaseSpinner, BaseTextarea, PageContainer, PageHeader, type SelectOption } from '@/shared/components/ui'
import CorrecaoEscrita from '../components/CorrecaoEscrita.vue'
import { escritaService, type EscritaCorrecao, type EscritaTarefa, type EscritaTentativa } from '../services/escritaService'

const { t } = useI18n()
const { error } = useAlert()
const authStore = useAuthStore()
useTempoEstudo('escrita')

const carregando = ref(true)
const sorteando = ref(false)
const enviando = ref(false)
const nivel = ref<string>(authStore.user?.nivel_cefr || 'B1')
const tarefa = ref<EscritaTarefa | null>(null)
const texto = ref('')
const correcao = ref<EscritaCorrecao | null>(null)
const historico = ref<EscritaTentativa[]>([])
const restantes = ref(0)
const limiteDiario = ref(0)

const nivelOptions = computed<SelectOption[]>(() => NIVEIS_CEFR.map((n) => ({ value: n, label: nomeNivelCefr(t, n) })))

// Mesma contagem do servidor: sequências de letras (e apóstrofos)
const palavras = computed(() => texto.value.toLowerCase().match(/[\p{L}']+/gu)?.length ?? 0)
const dentroDoLimite = computed(() => !!tarefa.value && palavras.value >= tarefa.value.min_palavras && palavras.value <= tarefa.value.max_palavras)

const sortear = async () => {
  sorteando.value = true
  try {
    tarefa.value = (await escritaService.tarefa(nivel.value)).data.data
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    sorteando.value = false
  }
}

const trocarNivel = (novo: string) => {
  nivel.value = novo
  void sortear()
}

const carregarHistorico = async () => {
  const { data } = await escritaService.historico()
  historico.value = data.data.tentativas
  restantes.value = data.data.restantes_hoje
  limiteDiario.value = data.data.limite_diario
}

onMounted(async () => {
  try {
    await Promise.all([sortear(), carregarHistorico()])
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    carregando.value = false
  }
})

const enviar = async () => {
  if (!tarefa.value || !dentroDoLimite.value) return
  enviando.value = true
  try {
    correcao.value = (await escritaService.enviar(tarefa.value.id, texto.value.trim())).data.data
    restantes.value = correcao.value.restantes_hoje
    historico.value = [correcao.value, ...historico.value].slice(0, 20)
    await nextTick()
    document.getElementById('escrita-correcao')?.focus()
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}

const escreverOutro = async () => {
  correcao.value = null
  texto.value = ''
  await sortear()
  window.scrollTo({ top: 0 })
}
</script>
