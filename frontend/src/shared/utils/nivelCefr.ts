import type { SelectOption } from '@/shared/components/ui'

/**
 * Níveis do CEFR (A1 a C2). O aluno declara o dele no cadastro ou no perfil, e o teste de
 * nivelamento o substitui. O backend deriva daqui a dificuldade usada no resto do app
 * (nivel_ingles: iniciante, intermediario, avancado).
 */
export const NIVEIS_CEFR = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'] as const

export type NivelCefr = (typeof NIVEIS_CEFR)[number]

export type OrigemNivel = 'autodeclarado' | 'teste'

type Traduzir = (chave: string, valores?: Record<string, unknown>) => string

export const isNivelCefr = (valor: unknown): valor is NivelCefr =>
  typeof valor === 'string' && (NIVEIS_CEFR as readonly string[]).includes(valor)

/** "B1 · Intermediário" */
export const nomeNivelCefr = (t: Traduzir, nivel: NivelCefr): string => `${nivel} · ${t(`nivelamento.niveis.${nivel}.nome`)}`

export const nivelCefrOptions = (t: Traduzir): SelectOption[] =>
  NIVEIS_CEFR.map((nivel) => ({ value: nivel, label: nomeNivelCefr(t, nivel) }))
