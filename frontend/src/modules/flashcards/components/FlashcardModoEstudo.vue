<template>
  <!-- Como o card vai ser estudado: virar, escrever a resposta ou falar a resposta (em inglês) -->
  <fieldset class="fcard-modo flex min-w-0 flex-col gap-2 border-0 p-0">
    <legend class="mb-1 p-0 text-sm font-semibold text-text">{{ $t('flashcards.modo.titulo') }}</legend>
    <p class="m-0 mb-1 text-xs text-text-muted">{{ $t('flashcards.modo.ajuda') }}</p>
    <div class="flex flex-col gap-2" role="group">
      <BaseButton
        v-for="opcao in OPCOES"
        :key="opcao.valor"
        :variant="modelValue === opcao.valor ? 'primary' : 'secondary'"
        :aria-pressed="modelValue === opcao.valor"
        block
        wrap
        class="fcard-modo__opcao h-auto py-2.5 text-start [&_.ui-button__label]:w-full"
        @click="emit('update:modelValue', opcao.valor)"
      >
        <span class="flex w-full items-start gap-3">
          <BaseIcon :name="opcao.icone" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
          <span class="flex min-w-0 flex-1 flex-col">
            <span class="font-semibold">{{ $t(`flashcards.modo.${opcao.valor}.nome`) }}</span>
            <span class="text-sm font-normal opacity-90">{{ $t(`flashcards.modo.${opcao.valor}.descricao`) }}</span>
          </span>
          <BaseIcon name="check" class="size-5 shrink-0" :class="modelValue === opcao.valor ? '' : 'invisible'" aria-hidden="true" />
        </span>
      </BaseButton>
    </div>
    <p v-if="modelValue === 'falar'" class="m-0 text-xs text-text-muted" aria-live="polite">{{ $t('flashcards.modo.falarDica') }}</p>
  </fieldset>
</template>

<script setup lang="ts">
import { BaseButton, BaseIcon, type IconName } from '@/shared/components/ui'
import type { ModoEstudoFlashcard } from '@/core/types'

const OPCOES: { valor: ModoEstudoFlashcard; icone: IconName }[] = [
  { valor: 'virar', icone: 'refresh' },
  { valor: 'escrever', icone: 'pencil' },
  { valor: 'falar', icone: 'microphone' },
]

defineProps<{ modelValue: ModoEstudoFlashcard }>()
const emit = defineEmits<{ 'update:modelValue': [valor: ModoEstudoFlashcard] }>()
</script>
