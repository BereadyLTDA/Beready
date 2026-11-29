<template>
  <!-- Fala: ler uma frase em voz alta ou responder uma pergunta falando (reconhecimento de voz) -->
  <div class="etapa-fala flex flex-col gap-4">
    <div>
      <p class="text-sm text-text-muted">{{ $t('nivelamento.itemFala', { atual: fala.item, total: fala.itens }) }}</p>
      <h2 id="nivelamento-foco" tabindex="-1" class="mt-1 text-xl font-semibold text-text outline-hidden">
        {{ fala.tipo === 'leitura' ? $t('nivelamento.falaLeitura') : $t('nivelamento.falaPergunta') }}
      </h2>
    </div>

    <!-- Sem reconhecimento de voz (Firefox, Safari) ou sem microfone: dá para pular a etapa -->
    <template v-if="!reconhecimento.suportado || semMicrofone">
      <BaseAlert variant="warning" :message="semMicrofone ? $t('nivelamento.semPermissaoMicrofone') : $t('nivelamento.semReconhecimento')" />
      <div>
        <BaseButton icon-end="arrow-right" :loading="enviando" @click="emit('pular')">{{ $t('nivelamento.pularEtapa') }}</BaseButton>
      </div>
    </template>

    <template v-else>
      <p class="etapa-fala__texto rounded-lg border border-solid border-border bg-surface-muted p-4 text-xl font-semibold leading-snug text-text" lang="en">
        {{ fala.texto }}
      </p>
      <!-- A pergunta pode ser ouvida; a frase para ler em voz alta, não (seria só repetir) -->
      <BotaoOuvir v-if="fala.tipo === 'pergunta'" :texto="fala.texto" lang="en" />

      <div class="flex flex-wrap items-center gap-3">
        <BaseButton
          :variant="reconhecimento.ouvindo.value ? 'danger' : 'primary'"
          icon="microphone"
          :aria-pressed="reconhecimento.ouvindo.value"
          :disabled="enviando"
          @click="alternarMicrofone"
        >
          {{ reconhecimento.ouvindo.value ? $t('nivelamento.ouvindo') : reconhecido === null ? $t('nivelamento.falar') : $t('nivelamento.falarDeNovo') }}
        </BaseButton>
        <BaseButton v-if="reconhecido !== null" icon-end="arrow-right" :loading="enviando" @click="enviar">
          {{ $t('nivelamento.enviarFala') }}
        </BaseButton>
      </div>

      <div aria-live="polite">
        <p v-if="reconhecido !== null" class="text-sm text-text-muted">
          {{ $t('nivelamento.entendemos') }}
          <span lang="en" class="font-semibold text-text">"{{ reconhecido || '…' }}"</span>
        </p>
        <p v-if="reconhecido === ''" class="text-sm text-warning">{{ $t('nivelamento.nadaEntendido') }}</p>
        <p v-if="erroMicrofone" class="text-sm text-danger" role="alert">{{ erroMicrofone }}</p>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseAlert, BaseButton, BotaoOuvir } from '@/shared/components/ui'
import { useReconhecimentoVoz } from '@/shared/composables/useReconhecimentoVoz'
import type { NivelamentoEstado, RespostaEtapa } from '../services/nivelamentoService'

const props = defineProps<{ estado: NivelamentoEstado; enviando: boolean }>()
const emit = defineEmits<{ responder: [dados: RespostaEtapa]; pular: [] }>()
const { t } = useI18n()
const reconhecimento = useReconhecimentoVoz()

const fala = computed(() => props.estado.fala!)
// null = ainda não falou; '' = falou mas nada foi entendido
const reconhecido = ref<string | null>(null)
const erroMicrofone = ref('')
const semMicrofone = ref(false)

watch(
  () => fala.value.item_id,
  () => {
    reconhecido.value = null
    erroMicrofone.value = ''
  },
)

const alternarMicrofone = async () => {
  if (reconhecimento.ouvindo.value) {
    reconhecimento.parar()
    return
  }
  erroMicrofone.value = ''
  try {
    reconhecido.value = await reconhecimento.ouvir('en-US')
  } catch (err: unknown) {
    const codigo = (err as Error).message
    if (codigo === 'not-allowed' || codigo === 'service-not-allowed' || codigo === 'audio-capture') {
      semMicrofone.value = true
    } else {
      erroMicrofone.value = t('nivelamento.erroMicrofone')
    }
  }
}

const enviar = () => {
  if (reconhecido.value !== null) emit('responder', { reconhecido: reconhecido.value })
}
</script>
