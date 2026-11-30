import api from '@/core/services/api'
import type { components } from '@/core/types/api.gen'
import type { User } from '@/core/types'

export type NivelamentoEstado = components['schemas']['NivelamentoEstado']
export type NivelamentoResultado = components['schemas']['NivelamentoResultado']
export type NivelamentoModo = components['schemas']['NivelamentoModo']
export type NivelamentoHabilidade = components['schemas']['NivelamentoHabilidade']
export type NivelamentoAvaliacao = components['schemas']['NivelamentoAvaliacao']
export type NivelamentoNiveis = components['schemas']['NivelamentoNiveis']
export type MotivoTroca = 'nao_entendi' | 'com_problema'
export interface QuestaoTrocada {
  questao_id: number
  nivel: string
  categoria: string
  enunciado: string
  total: number
  nao_entendi: number
  com_problema: number
}

/** Habilidades opcionais, na ordem das etapas (gramática e vocabulário sempre vêm antes) */
export const HABILIDADES_OPCIONAIS: NivelamentoHabilidade[] = ['leitura', 'escrita', 'fala']

/**
 * Tamanho de cada modo, espelhando o servidor (NivelamentoService::MODOS/TAMANHOS), só para
 * mostrar na tela; quem decide é o servidor.
 */
export const MODOS_NIVELAMENTO: { modo: NivelamentoModo; soGramatica: number; gramatica: number; minutos: number }[] = [
  { modo: 'rapido', soGramatica: 15, gramatica: 12, minutos: 5 },
  { modo: 'moderado', soGramatica: 30, gramatica: 24, minutos: 10 },
  { modo: 'completo', soGramatica: 50, gramatica: 40, minutos: 20 },
]

/** Minutos a mais, aproximados, de cada habilidade opcional por modo */
const MINUTOS_EXTRA: Record<NivelamentoModo, Record<NivelamentoHabilidade, number>> = {
  rapido: { leitura: 3, escrita: 5, fala: 2 },
  moderado: { leitura: 6, escrita: 5, fala: 3 },
  completo: { leitura: 9, escrita: 10, fala: 5 },
}

export const duracaoDoTeste = (modo: NivelamentoModo, habilidades: NivelamentoHabilidade[]) => {
  const base = MODOS_NIVELAMENTO.find((m) => m.modo === modo) ?? MODOS_NIVELAMENTO[0]!
  const comOutras = habilidades.length > 0
  return {
    questoes: comOutras ? base.gramatica : base.soGramatica,
    minutos: (comOutras ? Math.round(base.minutos * 0.8) : base.minutos) + habilidades.reduce((s, h) => s + MINUTOS_EXTRA[modo][h], 0),
  }
}

interface Resposta<T> {
  success: boolean
  message: string
  data: T
}

/** Corpo do responder conforme a etapa */
export type RespostaEtapa =
  | { alternativa: number }
  | { pular: true }
  | { respostas: (number | null)[] }
  | { texto: string }
  | { reconhecido: string }

export const nivelamentoService = {
  // Começa ou continua o teste; a correção é toda feita no servidor
  iniciar(modo: NivelamentoModo, habilidades: NivelamentoHabilidade[]) {
    return api.post<Resposta<NivelamentoEstado>>('/nivelamento/iniciar', { modo, habilidades })
  },
  responder(id: number, dados: RespostaEtapa) {
    return api.post<Resposta<NivelamentoEstado>>(`/nivelamento/${id}/responder`, dados)
  },
  // Desfaz a última resposta de gramática; as questões seguintes são refeitas a partir dali
  voltar(id: number) {
    return api.post<Resposta<NivelamentoEstado & { alternativa_anterior: number | null; pulada_anterior?: boolean }>>(
      `/nivelamento/${id}/voltar`,
    )
  },
  // Troca a questão atual por outra do mesmo nível (limite por teste)
  trocar(id: number, motivo: MotivoTroca) {
    return api.post<Resposta<NivelamentoEstado>>(`/nivelamento/${id}/trocar`, { motivo })
  },
  // Pula a etapa de fala (navegador sem reconhecimento de voz ou sem microfone)
  pularEtapa(id: number) {
    return api.post<Resposta<NivelamentoEstado>>(`/nivelamento/${id}/pular-etapa`)
  },
  resultado() {
    return api.get<Resposta<NivelamentoResultado | null>>('/nivelamento/resultado')
  },
  // O nível volta a ser o do último teste (depois de o aluno declarar outro no perfil)
  usarResultado() {
    return api.post<Resposta<User>>('/nivelamento/usar-resultado')
  },
  // Admin: questões mais trocadas, por motivo
  questoesTrocadas() {
    return api.get<Resposta<QuestaoTrocada[]>>('/admin/nivelamento/questoes-trocadas')
  },
}
