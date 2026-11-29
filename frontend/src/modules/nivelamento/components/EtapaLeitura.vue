<template>
  <!-- Leitura: um texto do nível atual e as perguntas de compreensão (cada uma com "não sei") -->
  <form class="etapa-leitura flex flex-col gap-6" @submit.prevent="enviar">
    <div>
      <p class="text-sm text-text-muted">{{ $t('nivelamento.bloco', { atual: leitura.bloco, total: leitura.blocos }) }}</p>
      <h2 id="nivelamento-foco" tabindex="-1" class="mt-1 text-xl font-semibold text-text outline-hidden" lang="en">{{ leitura.titulo }}</h2>
      <p class="mt-1 text-sm text-text-muted">{{ $t('nivelamento.leituraInstrucao') }}</p>
    </div>

    <article class="etapa-leitura__texto whitespace-pre-line rounded-lg border border-solid border-border bg-surface-muted p-4 leading-relaxed text-text" lang="en">
      {{ leitura.texto }}
    </article>

    <fieldset
      v-for="(pergunta, p) in leitura.perguntas"
      :key="`${leitura.texto_id}-${p}`"
      class="etapa-leitura__pergunta m-0 flex min-w-0 flex-col gap-2 border-0 p-0"
      :disabled="enviando"
    >
      <legend class="mb-2 font-semibold text-text">
        <span class="sr-only">{{ $t('nivelamento.pergunta', { n: p + 1 }) }}:</span>
        <span lang="en">{{ pergunta.enunciado }}</span>
      </legend>
      <label
        v-for="(alt, i) in pergunta.alternativas"
        :key="i"
        class="flex min-h-control cursor-pointer items-center gap-3 rounded-lg border border-solid px-4 py-2 text-text"
        :class="respostas[p] === i ? 'border-primary bg-primary-soft' : 'border-border bg-surface'"
      >
        <input v-model="respostas[p]" type="radio" :name="`leitura-${leitura.texto_id}-${p}`" :value="i" class="size-5 shrink-0 accent-primary" />
        <span class="min-w-0 wrap-anywhere" lang="en">{{ alt }}</span>
      </label>
      <label
        class="flex min-h-control cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 py-2 text-text-muted"
        :class="respostas[p] === NAO_SEI ? 'border-primary bg-primary-soft text-text' : 'border-border'"
      >
        <input v-model="respostas[p]" type="radio" :name="`leitura-${leitura.texto_id}-${p}`" :value="NAO_SEI" class="size-5 shrink-0 accent-primary" />
        <span>{{ $t('nivelamento.naoSei') }}</span>
      </label>
    </fieldset>

    <BaseButton type="submit" icon-end="arrow-right" :loading="enviando" :disabled="!completo">
      {{ $t('nivelamento.enviarRespostas') }}
    </BaseButton>
  </form>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { BaseButton } from '@/shared/components/ui'
import type { NivelamentoEstado, RespostaEtapa } from '../services/nivelamentoService'

// Valor do rádio "não sei" (vira null no envio)
const NAO_SEI = -1

const props = defineProps<{ estado: NivelamentoEstado; enviando: boolean }>()
const emit = defineEmits<{ responder: [dados: RespostaEtapa] }>()

const leitura = computed(() => props.estado.leitura!)
const respostas = ref<(number | undefined)[]>([])

// Texto novo: limpa as respostas
watch(
  () => leitura.value.texto_id,
  () => (respostas.value = leitura.value.perguntas.map(() => undefined)),
  { immediate: true },
)

const completo = computed(() => respostas.value.every((r) => r !== undefined))

const enviar = () => {
  if (!completo.value) return
  emit('responder', { respostas: respostas.value.map((r) => (r === NAO_SEI || r === undefined ? null : r)) })
}
</script>
