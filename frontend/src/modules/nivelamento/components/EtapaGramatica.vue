<template>
  <!-- Gramática e vocabulário: uma questão por vez, com "não sei", trocar e voltar -->
  <div class="etapa-gramatica flex flex-col gap-6">
    <BaseProgress
      :value="estado.respondidas"
      :max="estado.total"
      :label="$t('nivelamento.progresso')"
      :value-text="$t('nivelamento.posicao', { atual: estado.respondidas + 1, total: estado.total })"
      show-label
    />

    <fieldset class="border-0 p-0" :disabled="enviando">
      <legend id="nivelamento-foco" tabindex="-1" class="nivelamento__enunciado mb-4 text-xl font-semibold text-text outline-hidden" lang="en">
        {{ questao.enunciado }}
      </legend>
      <div class="flex flex-col gap-3">
        <!-- A alternativa marcada antes (ao voltar) aparece destacada; clicar em outra troca a resposta -->
        <BaseButton
          v-for="(alt, i) in questao.alternativas"
          :key="`${questao.id}-${i}`"
          :variant="marcada === i ? 'primary' : 'secondary'"
          :icon-end="marcada === i ? 'check' : undefined"
          :aria-pressed="marcada === i"
          block
          class="justify-start"
          lang="en"
          @click="emit('responder', { alternativa: i })"
        >
          {{ alt }}
        </BaseButton>
        <BaseButton
          variant="ghost"
          block
          class="nivelamento__nao-sei justify-start"
          :aria-pressed="puladaAntes"
          @click="emit('responder', { pular: true })"
        >
          {{ $t('nivelamento.naoSei') }}
        </BaseButton>
      </div>
    </fieldset>

    <!-- Trocar pergunta: pede o motivo (fica gravado para revisar as questões ruins) -->
    <div v-if="escolhendoMotivo" class="nivelamento__motivo rounded-lg border border-solid border-border bg-surface-muted p-4">
      <p :id="motivoId" class="text-sm font-semibold text-text">{{ $t('nivelamento.motivoTroca') }}</p>
      <div class="mt-3 flex flex-wrap gap-2" role="group" :aria-labelledby="motivoId">
        <BaseButton id="nivelamento-motivo-primeiro" size="sm" variant="secondary" :disabled="enviando" @click="escolher('nao_entendi')">
          {{ $t('nivelamento.motivos.nao_entendi') }}
        </BaseButton>
        <BaseButton size="sm" variant="secondary" :disabled="enviando" @click="escolher('com_problema')">
          {{ $t('nivelamento.motivos.com_problema') }}
        </BaseButton>
        <BaseButton size="sm" variant="ghost" @click="cancelarTroca">{{ $t('common.cancelar') }}</BaseButton>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <BaseButton
        variant="ghost"
        icon="arrow-left"
        class="nivelamento__voltar"
        :disabled="!estado.pode_voltar || enviando"
        @click="emit('voltar')"
      >
        {{ $t('nivelamento.voltar') }}
      </BaseButton>
      <span class="flex flex-wrap items-center gap-2">
        <span class="text-sm text-text-muted">{{ $t('nivelamento.trocasRestantes', estado.trocas_restantes) }}</span>
        <BaseButton
          id="nivelamento-trocar"
          variant="secondary"
          size="sm"
          icon="refresh"
          :disabled="estado.trocas_restantes <= 0 || enviando || escolhendoMotivo"
          @click="abrirTroca"
        >
          {{ $t('nivelamento.trocar') }}
        </BaseButton>
      </span>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { BaseButton, BaseProgress } from '@/shared/components/ui'
import type { MotivoTroca, NivelamentoEstado, RespostaEtapa } from '../services/nivelamentoService'

const props = defineProps<{
  estado: NivelamentoEstado
  enviando: boolean
  /** Alternativa marcada antes de voltar para a questão (null numa questão nova) */
  marcada: number | null
  /** A questão tinha sido pulada antes de voltar */
  puladaAntes: boolean
}>()
const emit = defineEmits<{
  responder: [dados: RespostaEtapa]
  voltar: []
  trocar: [motivo: MotivoTroca]
}>()

const questao = computed(() => props.estado.questao!)
const motivoId = `nivelamento-motivo-${useId()}`
const escolhendoMotivo = ref(false)

const abrirTroca = async () => {
  escolhendoMotivo.value = true
  await nextTick()
  document.getElementById('nivelamento-motivo-primeiro')?.focus()
}
const cancelarTroca = async () => {
  escolhendoMotivo.value = false
  await nextTick()
  document.getElementById('nivelamento-trocar')?.focus()
}
const escolher = (motivo: MotivoTroca) => emit('trocar', motivo)

// Questão nova (respondeu, pulou, trocou ou voltou): fecha a escolha do motivo
watch(
  () => questao.value.id,
  () => (escolhendoMotivo.value = false),
)
</script>
