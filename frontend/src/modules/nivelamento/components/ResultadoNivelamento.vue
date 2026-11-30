<template>
  <BaseCard as="section" class="resultado-nivelamento" highlight="success">
    <div class="text-center">
      <h2 id="nivelamento-foco" tabindex="-1" class="text-sm font-semibold text-text-muted outline-hidden">{{ $t('nivelamento.seuNivel') }}</h2>
      <p class="nivelamento__nivel mt-2 text-5xl font-bold text-primary">{{ resultado.nivel }}</p>
      <p class="mt-1 text-lg font-semibold text-text">{{ $t(`nivelamento.niveis.${resultado.nivel}.nome`) }}</p>
      <p class="mx-auto mt-3 max-w-measure text-text-muted">{{ $t(`nivelamento.niveis.${resultado.nivel}.descricao`) }}</p>
      <p class="mt-4 text-sm text-text-muted">
        {{ $t(`nivelamento.modos.${resultado.modo}.nome`) }}
        · {{ $t('nivelamento.acertos', { acertos: resultado.acertos, total: resultado.total }) }}
        <template v-if="resultado.puladas"> · {{ $t('nivelamento.puladas', resultado.puladas) }}</template>
        · {{ $t('nivelamento.refazerEm', { data: formatDate(resultado.pode_refazer_em) }) }}
      </p>
    </div>

    <!-- Nível por habilidade -->
    <div v-if="habilidades.length > 1" class="resultado-nivelamento__habilidades mt-6">
      <h3 class="text-sm font-semibold text-text">{{ $t('nivelamento.porHabilidade') }}</h3>
      <ul class="mt-3 grid list-none grid-cols-fill-40 gap-3" role="list">
        <li v-for="h in habilidades" :key="h" class="flex flex-col gap-1 rounded-lg border border-solid border-border bg-surface-muted p-3">
          <span class="text-sm text-text-muted">{{ $t(`nivelamento.habilidades.${h}`) }}</span>
          <span class="text-xl font-bold text-text">{{ nivelDe(h) ?? $t('nivelamento.naoAvaliada') }}</span>
          <span v-if="h === 'leitura' && resultado.leitura" class="text-xs text-text-muted">
            {{ $t('nivelamento.leituraAcertos', resultado.leitura) }}
          </span>
          <span v-if="h === 'fala' && resultado.fala_pulada" class="text-xs text-text-muted">{{ $t('nivelamento.falaPulada') }}</span>
        </li>
      </ul>
    </div>

    <!-- Avaliação da escrita e da fala (critérios do CEFR e feedback) -->
    <div v-if="avaliacoes.length" class="resultado-nivelamento__avaliacoes mt-6 flex flex-col gap-3">
      <h3 class="text-sm font-semibold text-text">{{ $t('nivelamento.avaliacoesTitulo') }}</h3>
      <article v-for="(a, i) in avaliacoes" :key="i" class="rounded-lg border border-solid border-border p-3">
        <p class="flex flex-wrap items-center gap-2 text-sm">
          <span class="font-semibold text-text">{{ a.titulo }}</span>
          <BaseBadge v-if="a.nivel" variant="primary" size="sm">{{ a.nivel }}</BaseBadge>
          <BaseBadge v-if="a.estimado" variant="warning" size="sm">{{ $t('nivelamento.estimado') }}</BaseBadge>
        </p>
        <dl v-if="a.criterios" class="mt-2 grid grid-cols-fill-36 gap-x-4 gap-y-1 text-sm">
          <div v-for="(nota, c) in a.criterios" :key="c" class="flex justify-between gap-2">
            <dt class="text-text-muted">{{ $t(`nivelamento.criterios.${c}`) }}</dt>
            <dd class="tabular-nums text-text">{{ $t('nivelamento.notaCriterio', { nota }) }}</dd>
          </div>
        </dl>
        <p v-if="a.feedback" class="mt-2 text-sm text-text">{{ a.feedback }}</p>
        <p v-else-if="a.estimado" class="mt-2 text-sm text-text-muted">{{ $t('nivelamento.estimadoExplicacao') }}</p>
      </article>
    </div>

    <!-- Evolução entre os testes -->
    <div v-if="resultado.historico.length > 1" class="nivelamento__historico mt-6 text-center">
      <h3 class="text-sm font-semibold text-text">{{ $t('nivelamento.historico') }}</h3>
      <ol class="mt-2 flex flex-wrap items-center justify-center gap-2 text-sm">
        <li v-for="(item, i) in resultado.historico" :key="item.concluido_em" class="flex items-center gap-2">
          <BaseIcon v-if="i > 0" name="arrow-right" class="size-4 text-text-muted rtl:rotate-180" />
          <span class="rounded-md bg-surface-muted px-2 py-1">
            <span class="font-semibold text-text">{{ item.nivel }}</span>
            <span class="text-text-muted"> · {{ formatDate(item.concluido_em) }}</span>
          </span>
        </li>
      </ol>
    </div>

    <div class="mt-6 flex flex-wrap justify-center gap-3">
      <BaseButton v-if="resultado.certificado" :to="`/certificados/${resultado.certificado}`" variant="secondary" icon="academic-cap">{{ $t('certificado.ver') }}</BaseButton>
      <BaseButton to="/flashcards" icon="document">{{ $t('nivelamento.comecarEstudar') }}</BaseButton>
      <BaseButton to="/dashboard" variant="secondary">{{ $t('common.voltarDashboard') }}</BaseButton>
    </div>
  </BaseCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BaseBadge, BaseButton, BaseCard, BaseIcon } from '@/shared/components/ui'
import { formatDate } from '@/shared/utils/intl'
import type { NivelamentoAvaliacao, NivelamentoResultado } from '../services/nivelamentoService'

const props = defineProps<{ resultado: NivelamentoResultado }>()
const { t } = useI18n()

type Habilidade = 'gramatica' | 'leitura' | 'escrita' | 'fala'
const habilidades = computed(() => props.resultado.habilidades as Habilidade[])
const nivelDe = (h: Habilidade) => (props.resultado.niveis as Partial<Record<Habilidade, string | null>>)[h] ?? null

// Escrita e respostas faladas livres (a leitura em voz alta só mostra a nota)
const avaliacoes = computed(() => {
  const lista: (NivelamentoAvaliacao & { titulo: string })[] = []
  props.resultado.avaliacoes.escrita.forEach((a, i, todas) =>
    lista.push({ ...a, titulo: todas.length > 1 ? t('nivelamento.escritaN', { n: i + 1 }) : t('nivelamento.habilidades.escrita') }),
  )
  const leituras = props.resultado.avaliacoes.fala.filter((a) => a.tipo === 'leitura')
  if (leituras.length) {
    const media = Math.round(leituras.reduce((s, a) => s + (a.nota ?? 0), 0) / leituras.length)
    lista.push({ titulo: t('nivelamento.leituraEmVoz', { nota: media }), nivel: null, criterios: null, feedback: null, estimado: false })
  }
  props.resultado.avaliacoes.fala
    .filter((a) => a.tipo === 'pergunta')
    .forEach((a, i, todas) =>
      lista.push({ ...a, titulo: todas.length > 1 ? t('nivelamento.respostaFaladaN', { n: i + 1 }) : t('nivelamento.respostaFalada') }),
    )
  return lista
})
</script>
