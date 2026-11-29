<template>
  <!-- Escrita: resposta curta a um enunciado do nível, avaliada pela IA pelos critérios do CEFR -->
  <form class="etapa-escrita flex flex-col gap-4" @submit.prevent="enviar">
    <div>
      <p class="text-sm text-text-muted">{{ $t('nivelamento.tarefa', { atual: escrita.tarefa, total: escrita.tarefas }) }}</p>
      <h2 id="nivelamento-foco" tabindex="-1" class="mt-1 text-xl font-semibold text-text outline-hidden">{{ $t('nivelamento.escritaTitulo') }}</h2>
    </div>
    <p class="etapa-escrita__enunciado whitespace-pre-line rounded-lg border border-solid border-border bg-surface-muted p-4 text-text" lang="en">
      {{ escrita.enunciado }}
    </p>

    <BaseTextarea
      v-model="texto"
      :label="$t('nivelamento.suaResposta')"
      :hint="$t('nivelamento.escritaInstrucao', { min: escrita.min_palavras, max: escrita.max_palavras })"
      :rows="8"
      :disabled="enviando"
      lang="en"
      spellcheck="false"
    />
    <!-- Contagem sempre visível; o leitor de tela só ouve quando o texto entra ou sai do limite -->
    <p class="text-sm tabular-nums" :class="dentroDoLimite ? 'text-success' : 'text-text-muted'">
      {{ $t('nivelamento.palavras', palavras) }}
      <span v-if="palavras < escrita.min_palavras"> · {{ $t('nivelamento.faltamPalavras', escrita.min_palavras - palavras) }}</span>
      <span v-else-if="palavras > escrita.max_palavras"> · {{ $t('nivelamento.passouPalavras', palavras - escrita.max_palavras) }}</span>
    </p>
    <p class="sr-only" aria-live="polite">{{ avisoLimite }}</p>

    <BaseButton type="submit" icon-end="arrow-right" :loading="enviando" :disabled="!dentroDoLimite">
      {{ enviando ? $t('nivelamento.avaliando') : $t('nivelamento.enviarTexto') }}
    </BaseButton>
  </form>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseButton, BaseTextarea } from '@/shared/components/ui'
import type { NivelamentoEstado, RespostaEtapa } from '../services/nivelamentoService'

const props = defineProps<{ estado: NivelamentoEstado; enviando: boolean }>()
const emit = defineEmits<{ responder: [dados: RespostaEtapa] }>()
const { t } = useI18n()

const escrita = computed(() => props.estado.escrita!)
const texto = ref('')

// Mesma contagem do servidor: sequências de letras (e apóstrofos)
const palavras = computed(() => texto.value.toLowerCase().match(/[\p{L}']+/gu)?.length ?? 0)
const dentroDoLimite = computed(() => palavras.value >= escrita.value.min_palavras && palavras.value <= escrita.value.max_palavras)
const avisoLimite = ref('')
watch(dentroDoLimite, (ok) => {
  avisoLimite.value = ok ? t('nivelamento.dentroDoLimite') : t('nivelamento.foraDoLimite')
})

// Tarefa nova: começa em branco
watch(
  () => escrita.value.tarefa_id,
  () => (texto.value = ''),
)

const enviar = () => {
  if (dentroDoLimite.value) emit('responder', { texto: texto.value.trim() })
}
</script>
