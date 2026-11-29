<template>
  <!-- Como o quiz vai ser estudado: escolhido ao criar e pode ser trocado ao editar -->
  <fieldset class="quiz-modo flex min-w-0 flex-col gap-2 border-0 p-0">
    <legend class="mb-2 p-0 text-sm font-semibold text-text">{{ $t('quizes.modoEstudo.titulo') }}</legend>
    <div class="grid grid-cols-fit-48 gap-3" role="group">
      <BaseButton
        v-for="opcao in MODOS_ESTUDO"
        :key="opcao.valor"
        :variant="modelValue === opcao.valor ? 'primary' : 'secondary'"
        :aria-pressed="modelValue === opcao.valor"
        block
        wrap
        class="quiz-modo__opcao h-auto py-3 text-start [&_.ui-button__label]:w-full"
        @click="emit('update:modelValue', opcao.valor)"
      >
        <span class="flex w-full items-center justify-between gap-3">
        <span class="flex min-w-0 items-start gap-3">
          <BaseIcon :name="opcao.icone" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
          <span class="flex min-w-0 flex-col">
            <span class="font-semibold">{{ $t(`quizes.modoEstudo.${opcao.valor}.nome`) }}</span>
            <span class="text-sm font-normal opacity-90">{{ $t(`quizes.modoEstudo.${opcao.valor}.descricao`) }}</span>
          </span>
        </span>
        <BaseIcon name="check" class="size-5 shrink-0" :class="modelValue === opcao.valor ? '' : 'invisible'" aria-hidden="true" />
        </span>
      </BaseButton>
    </div>
  </fieldset>
</template>

<script setup lang="ts">
import { BaseButton, BaseIcon } from '@/shared/components/ui'
import { MODOS_ESTUDO, type QuizModoEstudo } from '@/core/types'

defineProps<{ modelValue: QuizModoEstudo }>()
const emit = defineEmits<{ 'update:modelValue': [valor: QuizModoEstudo] }>()
</script>
