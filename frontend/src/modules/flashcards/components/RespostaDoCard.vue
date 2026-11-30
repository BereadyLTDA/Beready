<template>
  <!-- Cards "escrever" e "falar": o aluno responde antes de ver o verso; depois o card vira e ele
       se avalia como sempre (Errei / Bom / Fácil) -->
  <div class="fcard-resposta flex flex-col gap-3 rounded-xl border border-solid border-border bg-surface p-4">
    <template v-if="!resultadoVisivel">
      <!-- Falar: reconhecimento de voz em inglês (no sotaque das preferências) -->
      <div v-if="usarVoz" class="flex flex-col items-center gap-2">
        <BaseButton
          :variant="reconhecimento.ouvindo.value ? 'danger' : 'primary'"
          size="lg"
          icon="microphone"
          :aria-pressed="reconhecimento.ouvindo.value"
          class="fcard-resposta__falar"
          @click="falar"
        >
          {{ reconhecimento.ouvindo.value ? $t('flashcardStudy.pararDeOuvir') : $t('flashcardStudy.falar') }}
        </BaseButton>
        <p class="m-0 min-h-5 text-sm text-text-muted" aria-live="polite">
          {{ reconhecimento.ouvindo.value ? $t('flashcardStudy.ouvindo') : aviso }}
        </p>
      </div>

      <!-- Escrever (ou falar sem microfone/sem suporte no navegador) -->
      <form v-else class="flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="verificar">
        <BaseInput
          v-model="texto"
          class="min-w-0 flex-1"
          :label="$t('flashcardStudy.suaResposta')"
          :hint="aviso || undefined"
          autocomplete="off"
          spellcheck="false"
          lang="en"
        />
        <BaseButton type="submit" icon="check" :disabled="!texto.trim()">{{ $t('flashcardStudy.verificar') }}</BaseButton>
      </form>

      <BaseButton variant="ghost" size="sm" class="self-center" @click="emit('responder')">{{ $t('flashcardStudy.verResposta') }}</BaseButton>
    </template>

    <!-- Resultado: certo / quase / errado e a resposta esperada -->
    <div v-else class="fcard-resposta__resultado flex flex-col gap-1" role="status">
      <p class="m-0 flex items-center gap-2 font-semibold" :class="COR[resultado ?? 'errado']">
        <BaseIcon :name="resultado === 'certo' ? 'check-circle' : resultado === 'quase' ? 'exclamation-circle' : 'x-circle'" class="size-5 shrink-0" />
        {{ $t(`flashcardStudy.${resultado}`) }}
      </p>
      <p v-if="disse" class="m-0 text-sm text-text-muted">{{ $t('flashcardStudy.voceDisse', { texto: disse }) }}</p>
      <p v-if="resultado !== 'certo'" class="m-0 text-sm text-text">
        <span lang="en">{{ $t('flashcardStudy.esperada', { resposta: esperadaCurta }) }}</span>
      </p>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseButton, BaseIcon, BaseInput } from '@/shared/components/ui'
import { idiomaDaFala } from '@/shared/composables/useFala'
import { useReconhecimentoVoz } from '@/shared/composables/useReconhecimentoVoz'
import { compararResposta, respostaDoVerso, type ResultadoResposta } from '@/shared/utils/compararResposta'

const props = defineProps<{ modo: 'escrever' | 'falar'; esperada: string; respondida: boolean }>()
const emit = defineEmits<{ responder: [resultado?: ResultadoResposta] }>()

const { t } = useI18n()
const reconhecimento = useReconhecimentoVoz()

const COR: Record<ResultadoResposta, string> = { certo: 'text-success', quase: 'text-warning', errado: 'text-danger' }

const texto = ref('')
const disse = ref('')
const resultado = ref<ResultadoResposta | null>(null)
// Sem suporte ou sem permissão do microfone, o modo falar vira digitar
const semMicrofone = ref(false)
const aviso = ref(props.modo === 'falar' && !reconhecimento.suportado ? t('flashcardStudy.semVoz') : '')

const usarVoz = computed(() => props.modo === 'falar' && reconhecimento.suportado && !semMicrofone.value)
const resultadoVisivel = computed(() => props.respondida && resultado.value !== null)
const esperadaCurta = computed(() => respostaDoVerso(props.esperada))

const concluir = (dada: string) => {
  resultado.value = compararResposta(dada, esperadaCurta.value)
  emit('responder', resultado.value)
}

const verificar = () => {
  if (texto.value.trim()) concluir(texto.value)
}

const falar = async () => {
  if (reconhecimento.ouvindo.value) {
    reconhecimento.parar()
    return
  }
  try {
    const ouvido = await reconhecimento.ouvir(idiomaDaFala('en'))
    if (!ouvido.trim()) {
      aviso.value = t('flashcardStudy.naoEntendi')
      return
    }
    disse.value = ouvido
    concluir(ouvido)
  } catch {
    semMicrofone.value = true
    aviso.value = t('flashcardStudy.semMicrofone')
  }
}
</script>
