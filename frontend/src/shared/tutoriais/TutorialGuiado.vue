<template>
  <!-- Balão do tutorial: aponta para uma parte da tela, com passos, próximo/anterior e pular.
       Não bloqueia a tela (o aluno pode continuar usando); Esc fecha. -->
  <div
    v-if="store.tela && passo"
    ref="balao"
    role="dialog"
    :aria-labelledby="tituloId"
    :aria-describedby="textoId"
    class="tutorial fixed z-tooltip w-toast rounded-xl border border-solid border-border bg-surface p-5 text-text shadow-xl"
    :style="estilo"
    @keydown.esc.stop="fechar"
  >
    <div class="flex items-start gap-3">
      <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-soft text-xl text-primary-soft-text" aria-hidden="true">
        <BaseIcon name="question-mark-circle" />
      </span>
      <h2 :id="tituloId" ref="titulo" tabindex="-1" class="min-w-0 flex-1 pt-1.5 text-lg font-bold leading-tight outline-hidden">
        {{ $t(`tutorial.telas.${store.tela}.${passo.indice + 1}.titulo`) }}
      </h2>
      <BaseButton variant="ghost" size="sm" icon="x-mark" :aria-label="$t('tutorial.ui.fechar')" :title="$t('tutorial.ui.fechar')" @click="fechar" />
    </div>
    <p :id="textoId" class="mt-3 text-sm leading-relaxed text-text-muted">
      {{ $t(`tutorial.telas.${store.tela}.${passo.indice + 1}.texto`) }}
    </p>

    <div class="mt-4 flex items-center justify-between gap-3">
      <span class="flex items-center gap-1.5" aria-hidden="true">
        <span
          v-for="(_, i) in store.passos"
          :key="i"
          class="block h-2 rounded-full transition-all"
          :class="i === store.atual ? 'w-5 bg-primary' : 'w-2 bg-border-strong'"
        />
      </span>
      <span class="sr-only">{{ $t('tutorial.ui.passo', { atual: store.atual + 1, total: store.passos.length }) }}</span>
      <span class="flex gap-2">
        <BaseButton v-if="store.atual > 0" variant="ghost" size="sm" @click="store.anterior()">{{ $t('tutorial.ui.anterior') }}</BaseButton>
        <BaseButton size="sm" :icon-end="ultimo ? 'check' : 'arrow-right'" @click="proximo">
          {{ ultimo ? $t('tutorial.ui.concluir') : $t('tutorial.ui.proximo') }}
        </BaseButton>
      </span>
    </div>
    <button v-if="!ultimo" type="button" class="mt-3 cursor-pointer border-0 bg-transparent p-0 text-sm font-semibold text-text-muted underline hover:text-text focus-visible:focus-ring" @click="fechar">
      {{ $t('tutorial.ui.pular') }}
    </button>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { BaseButton, BaseIcon } from '@/shared/components/ui'
import { useTutorialStore } from '@/stores/tutorial'

const store = useTutorialStore()
const tituloId = `tutorial-titulo-${useId()}`
const textoId = `tutorial-texto-${useId()}`
const balao = ref<HTMLElement | null>(null)
const titulo = ref<HTMLElement | null>(null)
const estilo = ref<Record<string, string>>({})

const passo = computed(() => (store.tela ? store.passoAtual() : null))
const ultimo = computed(() => store.atual >= store.passos.length - 1)

// Foco de antes do tutorial (ex.: o botão "?"), devolvido ao fechar
let focoAnterior: HTMLElement | null = null
let alvoDestacado: HTMLElement | null = null

const MARGEM = 16
const DISTANCIA = 12

const destacar = (alvo: HTMLElement | null) => {
  alvoDestacado?.classList.remove('tutorial-alvo')
  alvoDestacado = alvo
  alvo?.classList.add('tutorial-alvo')
}

/** Posiciona o balão abaixo do alvo (ou acima, se não couber); sem alvo, no centro da tela */
const posicionar = () => {
  const el = balao.value
  if (!el || !passo.value) return
  const alvo = passo.value.alvo
  const largura = el.offsetWidth
  const altura = el.offsetHeight
  if (!alvo) {
    estilo.value = { top: `${Math.max(MARGEM, (innerHeight - altura) / 2)}px`, left: `${Math.max(MARGEM, (innerWidth - largura) / 2)}px` }
    return
  }
  const r = alvo.getBoundingClientRect()
  const cabeAbaixo = r.bottom + DISTANCIA + altura <= innerHeight - MARGEM
  const cabeAcima = r.top - DISTANCIA - altura >= MARGEM
  const topo = cabeAbaixo || !cabeAcima ? Math.min(r.bottom + DISTANCIA, innerHeight - altura - MARGEM) : r.top - DISTANCIA - altura
  const esquerda = Math.min(Math.max(MARGEM, r.left), innerWidth - largura - MARGEM)
  estilo.value = { top: `${Math.max(MARGEM, topo)}px`, left: `${Math.max(MARGEM, esquerda)}px` }
}

const mostrarPasso = async () => {
  const alvo = passo.value?.alvo ?? null
  destacar(alvo)
  const reduzido = matchMedia('(prefers-reduced-motion: reduce)').matches
  alvo?.scrollIntoView({ block: 'center', behavior: reduzido ? 'auto' : 'smooth' })
  await nextTick()
  posicionar()
  // Depois da rolagem suave, reposiciona
  setTimeout(posicionar, reduzido ? 0 : 350)
  titulo.value?.focus()
}

watch(
  () => [store.tela, store.atual] as const,
  ([tela], [telaAntes]) => {
    if (tela && !telaAntes) focoAnterior = document.activeElement as HTMLElement | null
    if (tela) void mostrarPasso()
    else {
      destacar(null)
      focoAnterior?.focus?.()
      focoAnterior = null
    }
  },
)

const proximo = () => store.proximo()
const fechar = () => store.encerrar()

const aoMudarTela = () => {
  if (store.tela) posicionar()
}
addEventListener('resize', aoMudarTela)
addEventListener('scroll', aoMudarTela, true)
onBeforeUnmount(() => {
  removeEventListener('resize', aoMudarTela)
  removeEventListener('scroll', aoMudarTela, true)
  destacar(null)
})
</script>

<style>
/* Destaque do elemento explicado pelo passo atual */
/* Anel duplo: claro por dentro e na cor de destaque por fora, visível sobre o fundo da página e
   sobre o cabeçalho colorido, nos temas claro, escuro e daltônico */
.tutorial-alvo {
  border-radius: 0.75rem;
  box-shadow:
    0 0 0 3px var(--color-surface),
    0 0 0 6px var(--color-primary);
  scroll-margin: 6rem;
}
</style>
