<template>
  <div class="nivel-do-aluno flex min-w-0 flex-col gap-2">
    <p v-if="nivel" class="flex flex-wrap items-center gap-2">
      <span class="nivel-do-aluno__nivel text-base font-semibold text-text">{{ nomeNivelCefr(t, nivel) }}</span>
      <BaseBadge :variant="porTeste ? 'success' : 'neutral'" size="sm">
        {{ porTeste ? $t('nivelamento.origemTeste', { data: dataTeste }) : $t('nivelamento.origemAutodeclarado') }}
      </BaseBadge>
    </p>
    <p v-else class="text-base text-text">{{ $t('profile.naoInformado') }}</p>

    <!-- Nível por habilidade no último teste (quando incluiu leitura, escrita ou fala) -->
    <ul v-if="porHabilidade.length > 1" class="nivel-do-aluno__habilidades flex list-none flex-wrap gap-2 p-0" :aria-label="$t('nivelamento.porHabilidade')">
      <li v-for="item in porHabilidade" :key="item.habilidade" class="rounded-md bg-surface-muted px-2 py-1 text-sm">
        <span class="text-text-muted">{{ $t(`nivelamento.habilidades.${item.habilidade}`) }}</span>
        <span class="ms-1 font-semibold text-text">{{ item.nivel ?? '–' }}</span>
      </li>
    </ul>

    <!-- Evolução entre os testes, do mais antigo para o mais recente -->
    <p v-if="historico && historico.length > 1" class="nivel-do-aluno__historico flex flex-wrap items-center gap-1 text-sm text-text-muted">
      <span>{{ $t('nivelamento.historico') }}:</span>
      <template v-for="(item, i) in historico" :key="item.concluido_em">
        <BaseIcon v-if="i > 0" name="arrow-right" class="size-3 rtl:rotate-180" />
        <span :title="formatDate(item.concluido_em)">{{ item.nivel }}</span>
      </template>
    </p>

    <!-- Fez o teste e depois declarou outro nível no perfil: mostra o teste e deixa voltar a ele -->
    <template v-if="!porTeste && ultimoTeste">
      <p class="nivel-do-aluno__ultimo-teste text-sm text-text-muted">
        {{ $t('nivelamento.ultimoTeste', { nivel: ultimoTeste.nivel, data: formatDate(ultimoTeste.concluido_em) }) }}
      </p>
    </template>
    <p v-else-if="!porTeste" class="text-sm text-text-muted">{{ $t('nivelamento.convitePerfil') }}</p>
    <div class="flex flex-wrap gap-2">
      <BaseButton
        v-if="!porTeste && ultimoTeste"
        size="sm"
        icon="check"
        :loading="usando"
        class="nivel-do-aluno__usar-teste"
        @click="usarTeste"
      >
        {{ $t('nivelamento.usarResultado') }}
      </BaseButton>
      <BaseButton to="/nivelamento" variant="secondary" size="sm" icon="academic-cap">
        {{ porTeste || ultimoTeste ? $t('nivelamento.verTeste') : $t('nivelamento.fazerTeste') }}
      </BaseButton>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { getApiErrorMessage } from '@/core/services/api'
import { useAlert } from '@/shared/composables/useAlert'
import { useAuthStore } from '@/stores/auth'
import { nivelamentoService } from '../services/nivelamentoService'
import { useI18n } from 'vue-i18n'
import type { User } from '@/core/types'
import { BaseBadge, BaseButton, BaseIcon } from '@/shared/components/ui'
import { formatDate } from '@/shared/utils/intl'
import { isNivelCefr, nomeNivelCefr, type NivelCefr } from '@/shared/utils/nivelCefr'
import type { NivelamentoResultado } from '../services/nivelamentoService'

/**
 * Nível do CEFR do aluno com a origem (autodeclarado ou pelo teste, com a data), a evolução entre
 * os testes e o atalho para o teste de nivelamento.
 */
const props = defineProps<{
  user: Partial<User> | null
  historico?: NivelamentoResultado['historico']
}>()

const { t } = useI18n()

const nivel = computed<NivelCefr | null>(() => {
  const valor = props.user?.nivel_cefr
  return isNivelCefr(valor) ? valor : null
})
// Último teste (o histórico vem do mais antigo para o mais recente)
const porHabilidade = computed(() =>
  Object.entries(props.historico?.at(-1)?.niveis ?? {}).map(([habilidade, nivel]) => ({ habilidade, nivel: nivel as string | null })),
)
const porTeste = computed(() => nivel.value !== null && props.user?.nivel_origem === 'teste')
// Último teste concluído (mesmo que o nível atual tenha sido declarado depois)
const ultimoTeste = computed(() => props.historico?.at(-1) ?? null)

const authStore = useAuthStore()
const { success, error } = useAlert()
const usando = ref(false)
const usarTeste = async () => {
  usando.value = true
  try {
    const { data } = await nivelamentoService.usarResultado()
    authStore.setUser(data.data)
    success(t('nivelamento.resultadoUsado'))
  } catch (err: unknown) {
    error(getApiErrorMessage(err) || t('errors.networkError'))
  } finally {
    usando.value = false
  }
}

const dataTeste = computed(() => {
  const data = props.user?.nivel_atualizado_em
  return data ? formatDate(data) : ''
})
</script>
