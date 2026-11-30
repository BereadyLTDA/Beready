<template>
  <!-- Lembrete da meta do dia às 19h neste aparelho (Web Push). Liga/desliga na hora. -->
  <BaseCard as="section" padding="lg" :title="$t('push.titulo')">
    <BaseSpinner v-if="estado === 'carregando'" size="sm" />
    <BaseSwitch
      v-else-if="estado === 'ativo' || estado === 'inativo'"
      :model-value="estado === 'ativo'"
      :label="$t('push.titulo')"
      :hint="$t('push.ajuda')"
      :disabled="ocupado"
      @update:model-value="alternar(Boolean($event))"
    />
    <p v-else class="text-sm text-text-muted">{{ $t(`push.${estado}`) }}</p>
    <p class="sr-only" aria-live="polite">{{ aviso }}</p>
  </BaseCard>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseCard, BaseSpinner, BaseSwitch } from '@/shared/components/ui'
import { useAlert } from '@/shared/composables/useAlert'
import { usePush } from '@/shared/composables/usePush'

const { t } = useI18n()
const { success, error } = useAlert()
const { estado, ocupado, verificar, ativar, desativar } = usePush()
const aviso = ref('')

const alternar = async (ligar: boolean) => {
  const ok = ligar ? await ativar() : await desativar()
  if (ok) {
    aviso.value = t(ligar ? 'push.ativado' : 'push.desativado')
    success(aviso.value)
  } else if (estado.value === 'negado') {
    aviso.value = t('push.negado')
  } else if (ligar) {
    error(t('errors.networkError'))
  }
}

onMounted(verificar)
</script>
