<template>
  <!-- Correção de um texto: nível, critérios do CEFR, feedback e as correções dos erros -->
  <div class="correcao-escrita flex flex-col gap-3">
    <p class="flex flex-wrap items-center gap-2">
      <span class="font-semibold text-text">{{ $t('escrita.nivelTexto', { nivel: tentativa.nivel }) }}</span>
      <BaseBadge v-if="tentativa.estimado" variant="warning" size="sm">{{ $t('nivelamento.estimado') }}</BaseBadge>
    </p>
    <dl v-if="tentativa.criterios" class="grid grid-cols-fill-36 gap-x-4 gap-y-1 text-sm">
      <div v-for="(nota, c) in tentativa.criterios" :key="c" class="flex justify-between gap-2">
        <dt class="text-text-muted">{{ $t(`nivelamento.criterios.${c}`) }}</dt>
        <dd class="tabular-nums text-text">{{ $t('nivelamento.notaCriterio', { nota }) }}</dd>
      </div>
    </dl>
    <p v-if="tentativa.feedback" class="text-text">{{ tentativa.feedback }}</p>
    <p v-else-if="tentativa.estimado" class="text-sm text-text-muted">{{ $t('nivelamento.estimadoExplicacao') }}</p>

    <template v-if="!tentativa.estimado">
      <h3 class="mt-2 text-sm font-semibold text-text">{{ $t('escrita.correcoes') }}</h3>
      <p v-if="!tentativa.correcoes.length" class="text-sm text-success">{{ $t('escrita.semCorrecoes') }}</p>
      <ul v-else class="flex list-none flex-col gap-2 p-0" role="list">
        <li v-for="(c, i) in tentativa.correcoes" :key="i" class="rounded-lg border-0 border-s-4 border-solid border-warning bg-surface-muted p-3 text-sm">
          <p><span class="font-semibold text-text-muted after:content-colon">{{ $t('escrita.voceEscreveu') }}</span> <s lang="en">{{ c.trecho }}</s></p>
          <p class="mt-1"><span class="font-semibold text-text-muted after:content-colon">{{ $t('escrita.fica') }}</span> <strong class="text-text" lang="en">{{ c.sugestao }}</strong></p>
          <p v-if="c.explicacao" class="mt-1 text-text-muted">{{ c.explicacao }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>

<script setup lang="ts">
import { BaseBadge } from '@/shared/components/ui'
import type { EscritaTentativa } from '../services/escritaService'

defineProps<{ tentativa: EscritaTentativa }>()
</script>
