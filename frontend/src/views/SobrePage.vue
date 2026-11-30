<template>
  <!-- Página pública: o que é o BeReady, os recursos, como funciona e os depoimentos aprovados -->
  <AppNavbar v-if="authStore.isAuthenticated" />
  <PublicHeader v-else />
  <PageContainer as="main" size="lg" class="sobre">
    <PageHeader :title="$t('sobre.titulo')" :subtitle="$t('sobre.subtitulo')" icon="information-circle" :back-to="authStore.isAuthenticated ? '/dashboard' : '/'" />

    <section class="sobre__missao mt-2" aria-labelledby="sobre-o-que-e">
      <h2 id="sobre-o-que-e" class="text-xl font-bold text-text">{{ $t('sobre.oQueE') }}</h2>
      <p class="mt-2 max-w-measure text-lg leading-relaxed text-text-muted">{{ $t('sobre.missao') }}</p>
    </section>

    <section class="sobre__recursos mt-10" aria-labelledby="sobre-recursos">
      <h2 id="sobre-recursos" class="text-xl font-bold text-text">{{ $t('sobre.recursosTitulo') }}</h2>
      <ul class="mt-4 grid list-none grid-cols-fill-64 gap-4 p-0" role="list">
        <li v-for="r in RECURSOS" :key="r.chave" class="flex">
          <BaseCard as="article" class="flex-1">
            <span class="inline-flex size-12 items-center justify-center rounded-xl bg-primary-soft text-2xl text-primary-soft-text" aria-hidden="true">
              <BaseIcon :name="r.icone" />
            </span>
            <h3 class="mt-3 text-lg font-semibold text-text">{{ $t(`sobre.recursos.${r.chave}.titulo`) }}</h3>
            <p class="mt-1 text-text-muted">{{ $t(`sobre.recursos.${r.chave}.texto`) }}</p>
          </BaseCard>
        </li>
      </ul>
    </section>

    <section class="sobre__como mt-10" aria-labelledby="sobre-como">
      <h2 id="sobre-como" class="text-xl font-bold text-text">{{ $t('sobre.comoTitulo') }}</h2>
      <ol class="mt-4 flex list-none flex-col gap-3 p-0">
        <li v-for="n in [1, 2, 3]" :key="n" class="flex items-start gap-3">
          <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-primary font-bold text-primary-contrast" aria-hidden="true">{{ n }}</span>
          <span class="pt-1.5 text-text">{{ $t(`sobre.passos.${n}`) }}</span>
        </li>
      </ol>
    </section>

    <section class="sobre__depoimentos mt-10" aria-labelledby="sobre-depoimentos">
      <h2 id="sobre-depoimentos" class="text-xl font-bold text-text">{{ $t('sobre.depoimentosTitulo') }}</h2>
      <BaseSpinner v-if="carregando" class="mt-4" show-label :label="$t('common.carregando')" />
      <p v-else-if="!depoimentos.length" class="mt-3 text-text-muted">{{ $t('sobre.semDepoimentos') }}</p>
      <ul v-else class="mt-4 grid list-none grid-cols-fill-72 gap-4 p-0" role="list">
        <li v-for="d in depoimentos" :key="d.id" class="flex">
          <figure class="m-0 flex flex-1 flex-col gap-3 rounded-xl border border-solid border-border bg-surface p-5">
            <p class="text-warning">
              <span class="sr-only">{{ $t('sobre.nota', { nota: d.nota }) }}</span>
              <span aria-hidden="true">{{ '★'.repeat(d.nota) }}{{ '☆'.repeat(5 - d.nota) }}</span>
            </p>
            <blockquote class="m-0 flex-1 text-text">“{{ d.texto }}”</blockquote>
            <figcaption class="text-sm font-semibold text-text-muted">
              {{ d.nome }}<template v-if="d.nivel"> · {{ d.nivel }}</template>
            </figcaption>
          </figure>
        </li>
      </ul>
    </section>

    <div v-if="!authStore.isAuthenticated" class="mt-10 flex flex-wrap gap-3">
      <BaseButton to="/register" icon="user">{{ $t('sobre.criarConta') }}</BaseButton>
      <BaseButton to="/login" variant="secondary">{{ $t('common.entrar') }}</BaseButton>
    </div>
  </PageContainer>
  <footer class="border-0 border-t border-solid border-border px-gutter py-4">
    <LinksLegais />
  </footer>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import AppNavbar from '@/components/layout/AppNavbar.vue'
import LinksLegais from '@/components/layout/LinksLegais.vue'
import PublicHeader from '@/components/layout/PublicHeader.vue'
import { BaseButton, BaseCard, BaseIcon, BaseSpinner, PageContainer, PageHeader, type IconName } from '@/shared/components/ui'
import { useAuthStore } from '@/stores/auth'
import { depoimentoService, type DepoimentoPublico } from '@/modules/depoimentos/services/depoimentoService'

const RECURSOS: { chave: string; icone: IconName }[] = [
  { chave: 'trilha', icone: 'academic-cap' },
  { chave: 'nivelamento', icone: 'chart-bar' },
  { chave: 'flashcards', icone: 'document' },
  { chave: 'ia', icone: 'sparkles' },
  { chave: 'pronuncia', icone: 'microphone' },
  { chave: 'progresso', icone: 'trophy' },
]

const authStore = useAuthStore()
const carregando = ref(true)
const depoimentos = ref<DepoimentoPublico[]>([])

onMounted(async () => {
  try {
    depoimentos.value = (await depoimentoService.publicos()).data.data
  } catch {
    depoimentos.value = []
  } finally {
    carregando.value = false
  }
})
</script>
