<template>
  <!-- Questões do nivelamento que os alunos mais trocaram, com o motivo: para revisar o banco -->
  <div class="questoes-trocadas flex flex-col gap-4">
    <div>
      <h2 class="text-xl font-semibold text-text">{{ $t('admin.trocadas.titulo') }}</h2>
      <p class="mt-1 text-sm text-text-muted">{{ $t('admin.trocadas.ajuda') }}</p>
    </div>

    <BaseSpinner v-if="carregando" center show-label :label="$t('common.carregando')" />
    <EmptyState v-else-if="!linhas.length" compact icon="inbox" title-tag="h3" :title="$t('admin.trocadas.vazio')" />
    <BaseCard v-else padding="none">
      <BaseTable :columns="colunas" :rows="linhas" row-key="questao_id" :caption="$t('admin.trocadas.titulo')" caption-hidden min-width="44rem">
        <template #cell-enunciado="{ row }">
          <span class="wrap-anywhere" lang="en">{{ row.enunciado }}</span>
        </template>
      </BaseTable>
    </BaseCard>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { BaseCard, BaseSpinner, BaseTable, EmptyState, type TableColumn } from '@/shared/components/ui'
import { nivelamentoService, type QuestaoTrocada } from '@/modules/nivelamento/services/nivelamentoService'

const { t } = useI18n()
const { error } = useAlert()
const carregando = ref(true)
const linhas = ref<QuestaoTrocada[]>([])

const colunas = computed<TableColumn[]>(() => [
  { key: 'questao_id', label: t('admin.id') },
  { key: 'nivel', label: t('admin.trocadas.nivel') },
  { key: 'enunciado', label: t('admin.trocadas.enunciado') },
  { key: 'total', label: t('admin.trocadas.total') },
  { key: 'nao_entendi', label: t('nivelamento.motivos.nao_entendi') },
  { key: 'com_problema', label: t('nivelamento.motivos.com_problema') },
])

onMounted(async () => {
  try {
    const { data } = await nivelamentoService.questoesTrocadas()
    linhas.value = data.data
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    carregando.value = false
  }
})
</script>
