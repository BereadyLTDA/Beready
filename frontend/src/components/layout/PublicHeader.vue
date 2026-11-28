<template>
  <!-- Cabeçalho das páginas públicas (termos, privacidade, planos) para quem não está logado:
       mesma barra do app, com o logo e os atalhos para entrar ou criar conta -->
  <header class="public-header sticky top-0 z-sticky w-full border-0 border-b border-solid border-border bg-surface shadow-sm">
    <div class="mx-auto flex h-navbar max-w-page-xl items-center justify-between gap-3 px-gutter">
      <router-link to="/" class="inline-flex shrink-0 items-center rounded-md">
        <img
          src="/logo-48.webp"
          srcset="/logo-48.webp 1x, /logo.webp 2x"
          alt="BeReady"
          width="125"
          height="48"
          class="block h-10 w-auto max-w-34 object-contain md:h-12 md:max-w-40"
        />
      </router-link>
      <nav class="flex items-center gap-2" :aria-label="$t('ui.mainNavigation')">
        <BaseButton to="/login" variant="secondary" size="sm">{{ $t('common.entrar') }}</BaseButton>
        <BaseButton to="/register" size="sm" class="hidden sm:inline-flex">{{ $t('register.createAccount') }}</BaseButton>
      </nav>
    </div>
  </header>
</template>

<script setup lang="ts">
import { BaseButton } from '@/shared/components/ui'
</script>
