<template>
  <PageContainer size="lg" class="trilha">
    <PageHeader :title="$t('trilha.titulo')" :subtitle="$t('trilha.subtitulo')" icon="academic-cap" back-to="/dashboard" />

    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <template v-else-if="visao">
      <p class="trilha__intro mb-6 text-text-muted">{{ $t('trilha.seuNivel', { nivel: visao.nivel_aluno }) }}</p>

      <div class="trilha__niveis flex flex-col gap-6">
        <BaseCard
          v-for="nivel in visao.niveis"
          :key="nivel.nivel"
          as="section"
          class="trilha__nivel"
          :muted="!nivel.liberado"
          :aria-labelledby="`trilha-${nivel.nivel}`"
        >
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 :id="`trilha-${nivel.nivel}`" class="flex items-center gap-3 text-xl font-bold text-text">
              <span class="inline-flex size-12 items-center justify-center rounded-xl bg-primary-soft text-primary-soft-text">{{ nivel.nivel }}</span>
              {{ $t(`nivelamento.niveis.${nivel.nivel}.nome`) }}
            </h2>
            <span class="flex flex-wrap items-center gap-2">
              <BaseBadge v-if="nivel.concluido" variant="success" icon="check-circle">{{ $t('trilha.concluido') }}</BaseBadge>
              <BaseBadge v-else-if="!nivel.liberado" icon="lock">{{ $t('trilha.bloqueado') }}</BaseBadge>
              <BaseButton v-if="nivel.certificado" :to="`/certificados/${nivel.certificado}`" variant="secondary" size="sm" icon="academic-cap">
                {{ $t('trilha.verCertificado') }}
              </BaseButton>
            </span>
          </div>
          <BaseProgress
            class="mt-4"
            :value="nivel.concluidas"
            :max="nivel.total || 1"
            :label="$t('common.progresso')"
            :value-text="$t('trilha.progresso', { feitas: nivel.concluidas, total: nivel.total })"
            :variant="nivel.concluido ? 'success' : 'primary'"
            show-label
          />

          <ol class="trilha__licoes mt-4 grid list-none grid-cols-fill-64 gap-3 p-0">
            <li v-for="licao in nivel.licoes" :key="licao.id" class="flex">
              <component
                :is="nivel.liberado ? RouterLink : 'div'"
                :to="nivel.liberado ? `/trilha/licoes/${licao.id}` : undefined"
                class="trilha__licao flex flex-1 items-start gap-3 rounded-lg border border-solid border-border bg-surface p-4 text-text no-underline transition-colors"
                :class="nivel.liberado ? 'hover:border-primary hover:bg-surface-hover focus-visible:focus-ring' : 'opacity-70'"
              >
                <span
                  class="inline-flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                  :class="licao.concluida ? 'bg-success text-success-contrast' : 'bg-surface-muted text-text-muted'"
                  aria-hidden="true"
                >
                  <BaseIcon v-if="licao.concluida" name="check" class="size-4" />
                  <template v-else>{{ licao.ordem }}</template>
                </span>
                <span class="flex min-w-0 flex-col gap-1">
                  <span class="text-xs font-semibold uppercase text-text-muted">{{ $t('trilha.licao', { n: licao.ordem }) }}</span>
                  <span class="font-semibold" lang="en">{{ licao.titulo }}</span>
                  <span class="text-sm text-text-muted" lang="en">{{ licao.objetivo }}</span>
                  <span v-if="licao.melhor_nota" class="text-xs text-text-muted">{{ $t('trilha.melhorNota', { nota: licao.melhor_nota }) }}</span>
                </span>
              </component>
            </li>
          </ol>
        </BaseCard>
      </div>
    </template>
  </PageContainer>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { BaseBadge, BaseButton, BaseCard, BaseIcon, BaseProgress, BaseSpinner, PageContainer, PageHeader } from '@/shared/components/ui'
import { trilhaService, type TrilhaVisao } from '../services/trilhaService'

const { t } = useI18n()
const { error } = useAlert()
const carregando = ref(true)
const visao = ref<TrilhaVisao | null>(null)

onMounted(async () => {
  try {
    visao.value = (await trilhaService.visao()).data.data
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    carregando.value = false
  }
})
</script>
