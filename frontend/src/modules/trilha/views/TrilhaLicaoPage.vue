<template>
  <PageContainer size="md" class="trilha-licao">
    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <template v-else-if="licao">
      <PageHeader
        :title="licao.titulo"
        :subtitle="`${licao.nivel} · ${$t('trilha.licao', { n: licao.ordem })}`"
        icon="academic-cap"
        back-to="/trilha"
        :back-label="$t('trilha.voltar')"
      />

      <!-- Explicação: a regra e os exemplos (as linhas com "•" viram lista, com o botão de ouvir) -->
      <BaseCard as="section" class="trilha-licao__explicacao" :title="$t('trilha.explicacao')" title-tag="h2">
        <p class="mb-3 font-semibold text-text" lang="en">{{ licao.objetivo }}</p>
        <template v-for="(bloco, i) in blocos" :key="i">
          <ul v-if="bloco.exemplos" class="my-3 flex list-none flex-col gap-2 p-0">
            <li v-for="(ex, j) in bloco.exemplos" :key="j" class="flex items-center gap-2 rounded-md bg-surface-muted px-3 py-2">
              <span class="min-w-0 flex-1" lang="en">{{ ex }}</span>
              <BotaoOuvir :texto="ex" lang="en" :com-velocidade="false" />
            </li>
          </ul>
          <p v-else class="my-3 leading-relaxed text-text" lang="en">{{ bloco.texto }}</p>
        </template>
      </BaseCard>

      <!-- Exercícios -->
      <BaseCard as="section" class="trilha-licao__exercicios mt-6" :title="$t('trilha.exercicios')" title-tag="h2">
        <p class="mb-4 text-sm text-text-muted">{{ $t('trilha.instrucao') }}</p>
        <form class="flex flex-col gap-6" @submit.prevent="corrigir">
          <fieldset v-for="(ex, i) in licao.exercicios" :key="i" class="m-0 flex min-w-0 flex-col gap-2 border-0 p-0" :disabled="!!resultado || enviando">
            <legend class="mb-2 font-semibold text-text">
              <span class="me-1 text-text-muted">{{ i + 1 }}.</span>
              <span lang="en">{{ ex.enunciado }}</span>
            </legend>
            <template v-if="ex.tipo === 'multipla_escolha'">
              <label
                v-for="(alt, a) in ex.alternativas"
                :key="a"
                class="flex min-h-control cursor-pointer items-center gap-3 rounded-lg border border-solid px-4 py-2 text-text"
                :class="respostas[i] === a ? 'border-primary bg-primary-soft' : 'border-border bg-surface'"
              >
                <input v-model="respostas[i]" type="radio" :name="`ex-${i}`" :value="a" class="size-5 shrink-0 accent-primary" />
                <span class="min-w-0 wrap-anywhere" lang="en">{{ alt }}</span>
              </label>
            </template>
            <BaseInput v-else v-model="respostas[i] as string" :label="$t('trilha.suaResposta')" lang="en" autocomplete="off" spellcheck="false" />

            <!-- Correção deste exercício -->
            <p v-if="resultado" class="flex items-start gap-2 text-sm" :class="resultado.correcao[i]?.correta ? 'text-success' : 'text-danger'">
              <BaseIcon :name="resultado.correcao[i]?.correta ? 'check-circle' : 'x-circle'" class="mt-0.5 size-5 shrink-0" />
              <span>
                <strong>{{ resultado.correcao[i]?.correta ? $t('trilha.certa') : $t('trilha.errada', { resposta: resultado.correcao[i]?.resposta_certa }) }}</strong>
                <span v-if="resultado.correcao[i]?.explicacao" class="block text-text-muted" lang="en">{{ resultado.correcao[i]?.explicacao }}</span>
              </span>
            </p>
          </fieldset>

          <BaseButton v-if="!resultado" type="submit" icon="check" :loading="enviando" :disabled="!completo">{{ $t('trilha.corrigir') }}</BaseButton>
        </form>
      </BaseCard>

      <!-- Resultado -->
      <div v-if="resultado" id="trilha-resultado" tabindex="-1" class="trilha-licao__resultado mt-6 flex flex-col gap-3 outline-hidden" aria-live="polite">
        <BaseAlert
          :variant="resultado.aprovada ? 'success' : 'warning'"
          :message="resultado.aprovada ? $t('trilha.aprovada', { nota: resultado.nota }) : $t('trilha.reprovada', { nota: resultado.nota })"
        />
        <BaseAlert v-if="resultado.certificado" variant="success" :message="$t('trilha.nivelConcluido', { nivel: licao.nivel })" />
        <p v-if="resultado.flashcards_criados" class="text-sm text-text-muted">{{ $t('trilha.errosViraramCards', resultado.flashcards_criados) }}</p>
        <div class="flex flex-wrap gap-3">
          <BaseButton v-if="resultado.certificado" :to="`/certificados/${resultado.certificado}`" icon="academic-cap">{{ $t('trilha.verCertificado') }}</BaseButton>
          <BaseButton v-if="resultado.aprovada && licao.proxima_id" :to="`/trilha/licoes/${licao.proxima_id}`" icon-end="arrow-right">{{ $t('trilha.proxima') }}</BaseButton>
          <BaseButton v-if="!resultado.aprovada" icon="refresh" @click="recomecar">{{ $t('trilha.tentarDeNovo') }}</BaseButton>
          <BaseButton to="/trilha" variant="secondary">{{ $t('trilha.voltar') }}</BaseButton>
        </div>
      </div>
    </template>
  </PageContainer>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { useTempoEstudo } from '@/shared/composables/useTempoEstudo'
import { BaseAlert, BaseButton, BaseCard, BaseIcon, BaseInput, BaseSpinner, BotaoOuvir, PageContainer, PageHeader } from '@/shared/components/ui'
import { trilhaService, type TrilhaLicao, type TrilhaResultado } from '../services/trilhaService'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { error } = useAlert()
useTempoEstudo('trilha')

const carregando = ref(true)
const enviando = ref(false)
const licao = ref<TrilhaLicao | null>(null)
const respostas = ref<(number | string | null)[]>([])
const resultado = ref<TrilhaResultado | null>(null)

// A explicação vem em parágrafos separados por linha em branco; linhas com "•" são exemplos
const blocos = computed(() =>
  (licao.value?.explicacao ?? '').split(/\n\s*\n/).map((p) => {
    const linhas = p.split('\n').map((l) => l.trim()).filter(Boolean)
    const exemplos = linhas.filter((l) => l.startsWith('•')).map((l) => l.replace(/^•\s*/, ''))
    return exemplos.length === linhas.length ? { exemplos } : { texto: linhas.join(' ') }
  }),
)

const completo = computed(() => respostas.value.every((r) => r !== null && r !== ''))

const carregar = async () => {
  carregando.value = true
  resultado.value = null
  try {
    licao.value = (await trilhaService.licao(Number(route.params.id))).data.data
    respostas.value = licao.value.exercicios.map(() => null)
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
    router.replace('/trilha')
  } finally {
    carregando.value = false
  }
}
watch(() => route.params.id, carregar, { immediate: true })

const corrigir = async () => {
  if (!licao.value || !completo.value) return
  enviando.value = true
  try {
    resultado.value = (await trilhaService.responder(licao.value.id, respostas.value)).data.data
    await nextTick()
    document.getElementById('trilha-resultado')?.focus()
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    enviando.value = false
  }
}

const recomecar = () => {
  resultado.value = null
  respostas.value = (licao.value?.exercicios ?? []).map(() => null)
  window.scrollTo({ top: 0 })
}
</script>
