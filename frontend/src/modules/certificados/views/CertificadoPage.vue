<template>
  <!-- Certificado com verificação pública: abre sem login pelo link/código impresso nele.
       "Baixar PDF" usa a impressão do navegador (Salvar como PDF), só com o certificado. -->
  <AppNavbar v-if="authStore.isAuthenticated" class="print:hidden" />
  <PublicHeader v-else class="print:hidden" />
  <PageContainer as="main" size="lg" class="certificado-pagina">
    <!-- Voltar (padrão das telas): logado, para o perfil, onde ficam os certificados -->
    <BaseButton
      :to="authStore.isAuthenticated ? '/profile' : '/'"
      variant="ghost"
      size="sm"
      icon="arrow-left"
      class="certificado-pagina__voltar mb-4 print:hidden"
    >
      {{ $t('common.voltar') }}
    </BaseButton>
    <BaseSpinner v-if="carregando" center size="lg" show-label :label="$t('common.carregando')" />

    <template v-else-if="certificado">
      <BaseAlert
        variant="success"
        class="mb-6 print:hidden"
        :title="$t('certificado.valido')"
        :message="$t('certificado.validoTexto', { nome: certificado.nome, data: formatDate(certificado.emitido_em) })"
      />

      <article class="certificado relative overflow-hidden rounded-2xl border-4 border-double border-primary bg-surface px-6 py-10 text-center text-text shadow-lg sm:px-12" :aria-label="$t(`certificado.tipos.${certificado.tipo}`)">
        <img src="/logo-48.webp" srcset="/logo-48.webp 1x, /logo.webp 2x" alt="BeReady" width="125" height="48" class="mx-auto h-12 w-auto" />
        <h1 class="mt-6 text-2xl font-bold uppercase tracking-wide text-primary sm:text-3xl">{{ $t(`certificado.tipos.${certificado.tipo}`) }}</h1>

        <p class="mt-8 text-text-muted">{{ $t('certificado.atesta') }}</p>
        <p class="mt-2 text-3xl font-bold sm:text-4xl">{{ certificado.nome }}</p>
        <p class="mx-auto mt-4 max-w-measure text-lg leading-relaxed">
          {{
            $t(certificado.tipo === 'trilha' ? 'certificado.trilhaTexto' : 'certificado.nivelTexto', {
              nivel: certificado.nivel,
              nome: $t(`nivelamento.niveis.${certificado.nivel}.nome`),
            })
          }}
        </p>
        <p class="mt-6 text-6xl font-bold text-primary">{{ certificado.nivel }}</p>

        <!-- Nível por habilidade (quando o teste incluiu leitura, escrita ou fala) -->
        <div v-if="habilidades.length > 1" class="mt-6">
          <h2 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ $t('certificado.porHabilidade') }}</h2>
          <ul class="mt-2 flex list-none flex-wrap justify-center gap-2 p-0" role="list">
            <li v-for="h in habilidades" :key="h.habilidade" class="rounded-md border border-solid border-border px-3 py-1 text-sm">
              {{ $t(`nivelamento.habilidades.${h.habilidade}`) }}: <strong>{{ h.nivel ?? '–' }}</strong>
            </li>
          </ul>
        </div>

        <div class="mt-10 flex flex-wrap items-end justify-between gap-4 border-0 border-t border-solid border-border pt-4 text-start text-sm text-text-muted">
          <div>
            <p>{{ $t('certificado.emitidoEm', { data: formatDate(certificado.emitido_em) }) }}</p>
            <p class="mt-1">{{ $t('certificado.assinatura') }}</p>
          </div>
          <div class="text-end">
            <p>{{ $t('certificado.codigo') }}: <strong class="font-mono text-text">{{ certificado.codigo }}</strong></p>
            <p class="mt-1 wrap-anywhere">{{ $t('certificado.verificarEm', { url: link }) }}</p>
          </div>
        </div>
      </article>

      <div class="mt-6 flex flex-wrap justify-center gap-3 print:hidden">
        <BaseButton icon="download" @click="baixar">{{ $t('certificado.baixar') }}</BaseButton>
        <BaseButton variant="secondary" icon="document" @click="copiar">{{ $t('certificado.copiarLink') }}</BaseButton>
        <!-- LinkedIn: abre "Adicionar licença ou certificado" já preenchido -->
        <BaseButton v-if="authStore.isAuthenticated" variant="secondary" icon="external-link" @click="abrirLinkedin">{{ $t('certificado.linkedin') }}</BaseButton>
      </div>
    </template>

    <EmptyState v-else icon="x-circle" :title="$t('certificado.invalido')" :description="$t('certificado.invalidoTexto')" />
  </PageContainer>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import AppNavbar from '@/components/layout/AppNavbar.vue'
import PublicHeader from '@/components/layout/PublicHeader.vue'
import { BaseAlert, BaseButton, BaseSpinner, EmptyState, PageContainer } from '@/shared/components/ui'
import { useAlert } from '@/shared/composables/useAlert'
import { formatDate } from '@/shared/utils/intl'
import { useAuthStore } from '@/stores/auth'
import { certificadoService, linkDoCertificado, type Certificado } from '../services/certificadoService'

const route = useRoute()
const authStore = useAuthStore()
const { t } = useI18n()
const { success } = useAlert()

const carregando = ref(true)
const certificado = ref<Certificado | null>(null)
const codigo = computed(() => String(route.params.codigo ?? '').toUpperCase())
const link = computed(() => linkDoCertificado(codigo.value))
// Formulário do LinkedIn "Adicionar ao perfil" (seção Licenças e certificados), já preenchido
const abrirLinkedin = () => window.open(linkLinkedin.value, '_blank', 'noopener')
const linkLinkedin = computed(() => {
  const c = certificado.value
  if (!c) return ''
  const data = new Date(c.emitido_em)
  const params = new URLSearchParams({
    startTask: 'CERTIFICATION_NAME',
    name: `${t(`certificado.tipos.${c.tipo}`)} ${c.nivel}`,
    organizationName: 'BeReady',
    issueYear: String(data.getFullYear()),
    issueMonth: String(data.getMonth() + 1),
    certUrl: link.value,
    certId: c.codigo,
  })
  return `https://www.linkedin.com/profile/add?${params.toString()}`
})
const habilidades = computed(() =>
  Object.entries(certificado.value?.niveis ?? {}).map(([habilidade, nivel]) => ({ habilidade, nivel })),
)

onMounted(async () => {
  try {
    const { data } = await certificadoService.verificar(codigo.value)
    certificado.value = data.data
  } catch {
    certificado.value = null
  } finally {
    carregando.value = false
  }
})

// "Salvar como PDF" da impressão do navegador; o @media print deixa só o certificado
const baixar = () => window.print()

const copiar = async () => {
  try {
    await navigator.clipboard.writeText(link.value)
    success(t('certificado.linkCopiado'))
  } catch {
    // Sem permissão de área de transferência: o link continua impresso no certificado
  }
}
</script>

<style>
@media print {
  @page {
    size: A4 landscape;
    margin: 12mm;
  }
  /* Só o certificado, em cores de papel (sem o fundo escuro do tema) */
  html,
  body,
  #app {
    background: #fff !important;
  }
  .certificado-pagina {
    padding: 0 !important;
    max-width: none !important;
  }
  .certificado {
    box-shadow: none !important;
    background: #fff !important;
    color: #111 !important;
    break-inside: avoid;
  }
}
</style>
