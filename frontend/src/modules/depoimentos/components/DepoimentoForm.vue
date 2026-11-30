<template>
  <!-- Depoimento do aluno (no perfil): vai para a moderação e, aprovado, aparece em "Sobre" -->
  <BaseCard as="section" class="depoimento-form" :title="$t('depoimento.titulo')">
    <p class="mb-4 text-sm text-text-muted">{{ $t('depoimento.ajuda') }}</p>
    <BaseBadge v-if="meu" class="mb-4" :variant="meu.status === 'aprovado' ? 'success' : meu.status === 'recusado' ? 'danger' : 'warning'" size="sm">
      {{ $t(`depoimento.status.${meu.status}`) }}
    </BaseBadge>
    <form class="flex flex-col gap-4" @submit.prevent="salvar">
      <BaseTextarea v-model="texto" :label="$t('depoimento.texto')" :rows="4" :maxlength="500" :hint="`${texto.length}/500`" />
      <BaseSelect v-model.number="nota" :label="$t('depoimento.nota')" :options="notas" />
      <div class="flex flex-wrap gap-3">
        <BaseButton type="submit" icon="check" :loading="salvando" :disabled="texto.trim().length < 20">{{ $t('depoimento.enviar') }}</BaseButton>
        <BaseButton v-if="meu" variant="ghost" icon="trash" @click="excluir">{{ $t('depoimento.excluir') }}</BaseButton>
      </div>
    </form>
  </BaseCard>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { BaseBadge, BaseButton, BaseCard, BaseSelect, BaseTextarea, type SelectOption } from '@/shared/components/ui'
import { depoimentoService, type Depoimento } from '../services/depoimentoService'

const { t } = useI18n()
const { success, error } = useAlert()
const meu = ref<Depoimento | null>(null)
const texto = ref('')
const nota = ref(5)
const salvando = ref(false)
const notas = computed<SelectOption[]>(() => [5, 4, 3, 2, 1].map((n) => ({ value: n, label: t('depoimento.notaOpcao', { n }) })))

onMounted(async () => {
  try {
    meu.value = (await depoimentoService.meu()).data.data
    if (meu.value) {
      texto.value = meu.value.texto
      nota.value = meu.value.nota
    }
  } catch {
    // Sem o depoimento carregado, o formulário começa em branco
  }
})

const salvar = async () => {
  salvando.value = true
  try {
    meu.value = (await depoimentoService.salvar(texto.value.trim(), nota.value)).data.data
    success(t('depoimento.enviado'))
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    salvando.value = false
  }
}

const excluir = async () => {
  try {
    await depoimentoService.excluir()
    meu.value = null
    texto.value = ''
    nota.value = 5
    success(t('depoimento.excluido'))
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  }
}
</script>
