<template>
  <PageContainer size="md" class="ajuda">
    <PageHeader :title="$t('faq.titulo')" :subtitle="$t('faq.subtitulo')" icon="question-mark-circle" back-to="/dashboard" />

    <BaseInput
      v-model="busca"
      class="ajuda__busca"
      type="search"
      :label="$t('faq.busca')"
      :placeholder="$t('faq.busca')"
      autocomplete="off"
    />
    <p class="sr-only" aria-live="polite">{{ busca.trim() && !totalEncontradas ? $t('faq.semResultado', { termo: busca.trim() }) : '' }}</p>

    <p v-if="busca.trim() && !totalEncontradas" class="mt-6 text-text-muted">{{ $t('faq.semResultado', { termo: busca.trim() }) }}</p>

    <section v-for="grupo in grupos" :key="grupo.categoria" class="ajuda__categoria mt-8" :aria-labelledby="`ajuda-${grupo.categoria}`">
      <h2 :id="`ajuda-${grupo.categoria}`" class="text-lg font-semibold text-text">{{ $t(`faq.categorias.${grupo.categoria}`) }}</h2>
      <ul class="mt-3 flex list-none flex-col gap-2 p-0" role="list">
        <li v-for="id in grupo.perguntas" :key="id">
          <!-- Com busca, as encontradas já vêm abertas -->
          <details class="ajuda__pergunta group rounded-lg border border-solid border-border bg-surface" :open="!!busca.trim()">
            <summary class="flex min-h-control cursor-pointer list-none items-center justify-between gap-3 rounded-lg px-4 py-3 font-semibold text-text focus-visible:focus-ring [&::-webkit-details-marker]:hidden">
              <span>{{ $t(`faq.perguntas.${id}.pergunta`) }}</span>
              <BaseIcon name="chevron-down" class="size-5 shrink-0 text-text-muted transition-transform group-open:rotate-180" />
            </summary>
            <p class="px-4 pb-4 text-text-muted">{{ $t(`faq.perguntas.${id}.resposta`) }}</p>
          </details>
        </li>
      </ul>
    </section>

    <p class="mt-10 text-sm text-text-muted">{{ $t('faq.naoAchou') }}</p>
  </PageContainer>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseIcon, BaseInput, PageContainer, PageHeader } from '@/shared/components/ui'

/** Perguntas por tema, na ordem da tela (os textos ficam em faq.perguntas.{id}) */
const CATEGORIAS: Record<string, string[]> = {
  comecar: ['oQueE', 'porOnde', 'tutorial'],
  estudo: ['trilha', 'escrita', 'repeticao', 'erros', 'meta', 'quizModo', 'pronuncia', 'tempo', 'offline', 'notificacoes'],
  ia: ['iaFaz', 'iaLimite', 'iaDados'],
  nivelamento: ['comoFunciona', 'naoSei', 'refazer', 'certificado', 'verificar'],
  conta: ['plano', 'relatorio', 'depoimento', 'exportar', 'excluir', 'idioma'],
}

const { t } = useI18n()
const busca = ref('')

// Busca sem acentos e sem diferenciar maiúsculas, na pergunta e na resposta (no idioma da tela)
const normalizar = (s: string) =>
  s
    .normalize('NFD')
    .replace(/\p{Mn}/gu, '')
    .toLowerCase()

const grupos = computed(() => {
  const termo = normalizar(busca.value.trim())
  return Object.entries(CATEGORIAS)
    .map(([categoria, ids]) => ({
      categoria,
      perguntas: termo
        ? ids.filter((id) => normalizar(`${t(`faq.perguntas.${id}.pergunta`)} ${t(`faq.perguntas.${id}.resposta`)}`).includes(termo))
        : ids,
    }))
    .filter((g) => g.perguntas.length)
})
const totalEncontradas = computed(() => grupos.value.reduce((s, g) => s + g.perguntas.length, 0))
</script>
