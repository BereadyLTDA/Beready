<template>
  <!-- Some quando o navegador não tem síntese de voz -->
  <div v-if="suportado && destaque" class="ui-ouvir ui-ouvir--destaque flex flex-wrap items-center gap-3">
    <BaseButton variant="secondary" icon="speaker" :aria-pressed="falando" @click="tocar">
      {{ $t('pronuncia.ouvirPronuncia') }}
    </BaseButton>
    <div class="ui-ouvir__velocidades flex flex-wrap items-center gap-1" role="group" :aria-labelledby="rotuloId">
      <span :id="rotuloId" class="me-1 basis-full text-sm text-text-muted sm:basis-auto">{{ $t('pronuncia.velocidade') }}</span>
      <BaseButton
        v-for="v in VELOCIDADES_FALA"
        :key="v"
        size="sm"
        :variant="v === velocidade ? 'primary' : 'ghost'"
        :aria-pressed="v === velocidade"
        @click="mudarVelocidade(v)"
      >
        {{ rotulo(v) }}
      </BaseButton>
    </div>
  </div>

  <span v-else-if="suportado" class="ui-ouvir inline-flex items-center gap-1">
    <BaseButton
      variant="ghost"
      size="sm"
      icon="speaker"
      :aria-label="$t('pronuncia.ouvir')"
      :title="$t('pronuncia.ouvir')"
      :aria-pressed="falando"
      @click="tocar"
    />
    <!-- Cada toque passa para a próxima velocidade (0,5× → 0,75× → 1× → 1,25×) -->
    <BaseButton
      v-if="comVelocidade"
      variant="ghost"
      size="sm"
      :aria-label="$t('pronuncia.trocarVelocidade', { velocidade: rotulo(velocidade) })"
      :title="$t('pronuncia.trocarVelocidade', { velocidade: rotulo(velocidade) })"
      @click="proximaVelocidade"
    >
      <span aria-hidden="true" class="text-xs font-semibold tabular-nums">{{ rotulo(velocidade) }}</span>
    </BaseButton>
  </span>
</template>

<script setup lang="ts">
import { useId } from 'vue'
import BaseButton from './BaseButton.vue'
import { VELOCIDADES_FALA, useFala } from '@/shared/composables/useFala'
import { getIntlLocale } from '@/shared/utils/intl'

const props = withDefaults(
  defineProps<{
    texto: string
    lang?: string
    /** Mostra o botão de trocar a velocidade ao lado do de ouvir */
    comVelocidade?: boolean
    /** Versão grande, com texto e as velocidades à vista (tela de pronúncia) */
    destaque?: boolean
  }>(),
  { lang: 'en-US', comVelocidade: true, destaque: false },
)

const { suportado, falando, falar, velocidade, mudarVelocidade, proximaVelocidade } = useFala()
const rotuloId = `ouvir-velocidade-${useId()}`

const rotulo = (v: number) => `${v.toLocaleString(getIntlLocale())}×`

const tocar = () => falar(props.texto, { lang: props.lang })
</script>
