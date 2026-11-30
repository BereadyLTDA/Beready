<template>
  <!-- Moderação dos depoimentos: só os aprovados aparecem na página Sobre -->
  <div class="depoimentos-moderacao flex flex-col gap-4">
    <div>
      <h2 class="text-xl font-semibold text-text">{{ $t('admin.depoimentos.titulo') }}</h2>
      <p class="mt-1 text-sm text-text-muted">{{ $t('admin.depoimentos.ajuda') }}</p>
    </div>
    <div class="inline-flex flex-wrap gap-1 self-start rounded-lg bg-surface-muted p-1" role="group" :aria-label="$t('admin.status')">
      <BaseButton
        v-for="s in STATUS"
        :key="s"
        size="sm"
        :variant="status === s ? 'primary' : 'ghost'"
        :aria-pressed="status === s"
        @click="mudarStatus(s)"
      >
        {{ $t(`depoimento.status.${s}`) }}
      </BaseButton>
    </div>

    <BaseSpinner v-if="carregando" center show-label :label="$t('common.carregando')" />
    <EmptyState v-else-if="!lista.length" compact icon="inbox" title-tag="h3" :title="$t('admin.depoimentos.vazio')" />
    <ul v-else class="flex list-none flex-col gap-3 p-0" role="list">
      <li v-for="d in lista" :key="d.id">
        <BaseCard as="article" padding="sm">
          <p class="flex flex-wrap items-center gap-2 text-sm text-text-muted">
            <strong class="text-text">{{ d.nome }}</strong> · {{ d.email }} · <span aria-hidden="true">{{ '★'.repeat(d.nota) }}</span>
            <span class="sr-only">{{ $t('sobre.nota', { nota: d.nota }) }}</span>
          </p>
          <p class="mt-2 text-text">{{ d.texto }}</p>
          <div v-if="status === 'pendente'" class="mt-3 flex flex-wrap gap-2">
            <BaseButton size="sm" icon="check" @click="moderar(d.id, 'aprovado')">{{ $t('admin.depoimentos.aprovar') }}</BaseButton>
            <BaseButton size="sm" variant="secondary" icon="x-mark" @click="moderar(d.id, 'recusado')">{{ $t('admin.depoimentos.recusar') }}</BaseButton>
          </div>
        </BaseCard>
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { BaseButton, BaseCard, BaseSpinner, EmptyState } from '@/shared/components/ui'
import { depoimentoService, type DepoimentoAdmin, type StatusDepoimento } from '@/modules/depoimentos/services/depoimentoService'

const STATUS: StatusDepoimento[] = ['pendente', 'aprovado', 'recusado']
const { t } = useI18n()
const { error } = useAlert()
const status = ref<StatusDepoimento>('pendente')
const lista = ref<DepoimentoAdmin[]>([])
const carregando = ref(true)

const carregar = async () => {
  carregando.value = true
  try {
    lista.value = (await depoimentoService.listar(status.value)).data.data
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    carregando.value = false
  }
}

const mudarStatus = (s: StatusDepoimento) => {
  status.value = s
  void carregar()
}

const moderar = async (id: number, novo: 'aprovado' | 'recusado') => {
  try {
    await depoimentoService.moderar(id, novo)
    lista.value = lista.value.filter((d) => d.id !== id)
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  }
}

onMounted(carregar)
</script>
