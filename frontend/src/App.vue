<template>
  <router-view />
  <AlertContainer />
  <TutorialGuiado />
</template>

<script setup lang="ts">
import AlertContainer from '@/shared/components/ui/AlertContainer.vue'
import { useTheme } from '@/shared/composables/useTheme'
import TutorialGuiado from '@/shared/tutoriais/TutorialGuiado.vue'
import { useTutorialAutomatico } from '@/shared/tutoriais/useTutorialAutomatico'

// Aplica o tema (claro/escuro/daltônico) conforme rota, sistema e preferências
useTheme()
// Tutorial de cada tela na primeira visita (depois, pelo "?" ao lado do título)
useTutorialAutomatico()
</script>
