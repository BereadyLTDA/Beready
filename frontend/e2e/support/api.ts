import type { Page, Request, Route } from '@playwright/test'
import type { Flashcard, Preferencia, Progresso, Quiz, QuizCorrecao, QuizQuestao, Tag, User } from '../../src/core/types'
import {
  type AssinaturaFixture,
  type PlanoFixture,
  makeAssinaturaGratuita,
  makePlanos,
  makePreferencias,
  makeProgresso,
  makeTags,
  makeUser,
  userPermissions,
} from './data'

/**
 * Mock da API do BeReady para os testes E2E.
 *
 * Intercepta (page.route) toda requisição para API_URL e responde no formato real do
 * backend: `{ success, message, data }` / `{ success: false, message, errors? }`.
 * Os handlers padrão são "com estado" (criar flashcard aparece na lista, cancelar a
 * assinatura muda o GET /user/assinatura etc.). Cada teste pode sobrescrever uma rota
 * com `api.on(method, path, handler)`; a sobrescrita mais recente vence.
 * Rotas não mockadas respondem 404 e ficam em `api.unhandled` (útil para depurar).
 */

export const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8765'

export interface MockReply {
  status?: number
  body?: unknown
  contentType?: string
  headers?: Record<string, string>
}

export const ok = (data: unknown = null, message = 'success', status = 200): MockReply => ({
  status,
  body: { success: true, message, data },
})

export const fail = (status: number, message: string, errors?: Record<string, unknown>): MockReply => ({
  status,
  body: { success: false, message, ...(errors ? { errors } : {}) },
})

// Quiz do mock: as questões ficam COM gabarito; as rotas de jogar devolvem sem ele
export interface QuizMock extends Quiz {
  questoes: QuizQuestao[]
}

export interface MockState {
  /** null = visitante (POST /auth/refresh -> 401) */
  user: User | null
  accessToken: string
  permissions: string[]
  planos: PlanoFixture[]
  /** null = sem assinatura (GET /user/assinatura -> 404) */
  assinatura: AssinaturaFixture | null
  /** null = usuário sem preferências salvas (404) */
  preferencias: Preferencia | null
  progresso: Progresso
  flashcards: Flashcard[]
  quizes: QuizMock[]
  tags: Tag[]
  metaDiaria: { meta: number; feitos_hoje: number; sequencia_atual: number }
  conquistas: ConquistaMock[]
  /** true = o aluno já fez o nivelamento (o dashboard não mostra o convite) */
  nivelamentoFeito: boolean
  tutoriaisVistos: string[]
}

export interface ConquistaMock {
  codigo: string
  icone: string
  alvo: number
  atual: number
  conquistada: boolean
  conquistada_em: string | null
  nova: boolean
}

/** Catálogo como o backend devolve, com nada conquistado */
export const makeConquistas = (): ConquistaMock[] =>
  [
    ['primeiro_card', 'document', 1],
    ['cards_50', 'refresh', 50],
    ['cards_200', 'star', 200],
    ['sequencia_7', 'clock', 7],
    ['sequencia_30', 'chart-bar', 30],
    ['quiz_gabaritado', 'check-circle', 1],
    ['frases_ia_10', 'chat', 10],
    ['pronuncia_90', 'microphone', 90],
  ].map(([codigo, icone, alvo]) => ({
    codigo: String(codigo),
    icone: String(icone),
    alvo: Number(alvo),
    atual: 0,
    conquistada: false,
    conquistada_em: null,
    nova: false,
  }))

export interface HandlerContext {
  request: Request
  url: URL
  params: Record<string, string>
  body: Record<string, unknown>
  state: MockState
}

export type Handler = (ctx: HandlerContext) => MockReply | Promise<MockReply>

interface RouteDef {
  method: string
  pattern: RegExp
  keys: string[]
  handler: Handler
}

export interface RecordedRequest {
  method: string
  path: string
  body: Record<string, unknown>
  headers: Record<string, string>
}

const compile = (path: string): { pattern: RegExp; keys: string[] } => {
  const keys: string[] = []
  const source = path
    .split('/')
    .map((part) => {
      if (part.startsWith(':')) {
        keys.push(part.slice(1))
        return '([^/]+)'
      }
      return part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
    })
    .join('/')
  return { pattern: new RegExp(`^${source}/?$`), keys }
}

const parseBody = (request: Request): Record<string, unknown> => {
  try {
    const data: unknown = request.postDataJSON()
    return data && typeof data === 'object' ? (data as Record<string, unknown>) : {}
  } catch {
    return {}
  }
}

const normalizar = (texto: string): string =>
  texto
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase()

/** Quiz como o GET /quizes/{id} devolve: questões sem gabarito. */
const semGabarito = (quiz: QuizMock): Quiz => ({
  ...quiz,
  total_questoes: quiz.questoes.length,
  questoes: quiz.questoes.map((q) => ({
    id: q.id,
    quiz_id: q.quiz_id,
    tipo: q.tipo,
    enunciado: q.enunciado,
    ordem: q.ordem,
    alternativas: q.alternativas.map((a) => ({ id: a.id, texto: a.texto, ordem: a.ordem })),
  })),
})

const resumoQuiz = (quiz: QuizMock): Quiz => {
  const { questoes, ...rest } = quiz
  return { ...rest, total_questoes: questoes.length }
}

const corrigir = (questao: QuizQuestao, resposta: { alternativa_id?: unknown; resposta?: unknown }): QuizCorrecao => {
  const correta = questao.alternativas.find((a) => a.correta)
  const alternativaId = resposta.alternativa_id == null ? null : Number(resposta.alternativa_id)
  const texto = resposta.resposta == null ? null : String(resposta.resposta)
  const digitada = questao.tipo === 'multipla_escolha' && alternativaId === null && texto !== null && texto !== ''
  const acertou =
    questao.tipo === 'completar'
      ? texto !== null && normalizar(texto) === normalizar(questao.resposta_esperada ?? '')
      : digitada
        ? normalizar(texto ?? '') === normalizar(correta?.texto ?? '')
        : alternativaId !== null && alternativaId === correta?.id
  return {
    questao_id: questao.id,
    tipo: questao.tipo,
    correta: acertou,
    respondida: alternativaId !== null || (texto !== null && texto !== ''),
    alternativa_id: alternativaId,
    resposta: texto,
    alternativa_correta_id: questao.tipo === 'multipla_escolha' ? (correta?.id ?? null) : null,
    resposta_esperada:
      questao.tipo === 'completar' ? (questao.resposta_esperada ?? null) : digitada ? (correta?.texto ?? null) : null,
    explicacao: questao.explicacao ?? null,
  }
}

export class ApiMock {
  readonly state: MockState
  readonly requests: RecordedRequest[] = []
  readonly unhandled: string[] = []
  private readonly overrides: RouteDef[] = []
  private readonly defaults: RouteDef[] = []
  private nextId = 500

  constructor(private readonly page: Page) {
    this.state = {
      user: null,
      accessToken: 'e2e-access-token',
      permissions: [],
      planos: makePlanos(),
      assinatura: null,
      preferencias: null,
      progresso: makeProgresso(),
      flashcards: [],
      quizes: [],
      tags: makeTags(),
      metaDiaria: { meta: 10, feitos_hoje: 0, sequencia_atual: 0 },
      conquistas: makeConquistas(),
      nivelamentoFeito: false,
      tutoriaisVistos: [],
    }
    this.registerDefaults()
  }

  // ------------------------------------------------------------------ cenários

  /** Visitante: POST /auth/refresh -> 401 (sem cookie de refresh). */
  asAnonymous(): this {
    this.state.user = null
    this.state.permissions = []
    this.state.assinatura = null
    return this
  }

  /**
   * Sessão válida: o boot (POST /auth/refresh) devolve access_token + user, e as rotas
   * de contexto (permissões, assinatura, preferências, progresso) passam a responder.
   */
  asUser(
    user: User = makeUser(),
    options: {
      permissions?: string[]
      assinatura?: AssinaturaFixture | null
      preferencias?: Preferencia | null
    } = {},
  ): this {
    this.state.user = user
    this.state.permissions = options.permissions ?? (user.role === 'admin' ? ['admin.access'] : userPermissions())
    this.state.assinatura =
      options.assinatura === undefined ? makeAssinaturaGratuita({ usuario_id: user.id }) : options.assinatura
    this.state.preferencias = options.preferencias === undefined ? null : options.preferencias
    this.state.progresso = makeProgresso({ usuario_id: user.id })
    return this
  }

  withPreferencias(overrides: Partial<Preferencia> = {}): this {
    this.state.preferencias = makePreferencias({ usuario_id: this.state.user?.id ?? 1, ...overrides })
    return this
  }

  withNivelamentoFeito(): this {
    this.state.nivelamentoFeito = true
    // O resultado do teste vira o nível do aluno
    if (this.state.user) {
      this.state.user = {
        ...this.state.user,
        nivel_cefr: 'B1',
        nivel_origem: 'teste',
        nivel_atualizado_em: '2026-11-20T10:00:00-03:00',
      }
    }
    return this
  }

  withConquistas(conquistas: ConquistaMock[]): this {
    this.state.conquistas = conquistas
    return this
  }

  withMetaDiaria(meta: Partial<MockState['metaDiaria']>): this {
    this.state.metaDiaria = { ...this.state.metaDiaria, ...meta }
    return this
  }

  withFlashcards(flashcards: Flashcard[]): this {
    this.state.flashcards = flashcards
    return this
  }

  withQuizes(quizes: QuizMock[]): this {
    this.state.quizes = quizes
    return this
  }

  // ------------------------------------------------------------------ API pública

  /** Sobrescreve uma rota (path no estilo "/flashcards/:id/revisao"). */
  on(method: string, path: string, handler: Handler | MockReply): this {
    const { pattern, keys } = compile(path)
    const fn: Handler = typeof handler === 'function' ? handler : () => handler
    this.overrides.unshift({ method: method.toUpperCase(), pattern, keys, handler: fn })
    return this
  }

  /** Espera a próxima requisição para `method path` (path exato, sem query string). */
  waitFor(method: string, path: string | RegExp): Promise<Request> {
    return this.page.waitForRequest((request) => {
      if (request.method() !== method.toUpperCase()) return false
      const { pathname } = new URL(request.url())
      if (!request.url().startsWith(API_URL)) return false
      return typeof path === 'string' ? pathname === path : path.test(pathname)
    })
  }

  /** Requisições já feitas para `method path`. */
  calls(method: string, path: string): RecordedRequest[] {
    return this.requests.filter((r) => r.method === method.toUpperCase() && r.path === path)
  }

  async install(): Promise<void> {
    await this.page.route(
      (url) => url.href.startsWith(API_URL),
      (route) => this.handle(route),
    )
  }

  // ------------------------------------------------------------------ internos

  private async handle(route: Route): Promise<void> {
    const request = route.request()
    const url = new URL(request.url())
    const method = request.method().toUpperCase()
    const origin = (await request.headerValue('origin')) ?? '*'
    const cors: Record<string, string> = {
      'access-control-allow-origin': origin,
      'access-control-allow-credentials': 'true',
      'access-control-allow-methods': 'GET,POST,PUT,PATCH,DELETE,OPTIONS',
      'access-control-allow-headers':
        (await request.headerValue('access-control-request-headers')) ?? 'authorization,content-type,accept',
      vary: 'Origin',
    }

    if (method === 'OPTIONS') {
      await route.fulfill({ status: 204, headers: cors })
      return
    }

    const body = parseBody(request)
    this.requests.push({ method, path: url.pathname, body, headers: request.headers() })

    const match = this.match(method, url.pathname)
    let reply: MockReply
    if (match) {
      reply = await match.def.handler({ request, url, params: match.params, body, state: this.state })
    } else {
      this.unhandled.push(`${method} ${url.pathname}`)
      reply = fail(404, `Rota não mockada no E2E: ${method} ${url.pathname}`)
    }

    const contentType = reply.contentType ?? 'application/json'
    await route.fulfill({
      status: reply.status ?? 200,
      headers: { ...cors, ...reply.headers },
      contentType,
      body:
        reply.body === undefined
          ? ''
          : typeof reply.body === 'string'
            ? reply.body
            : JSON.stringify(reply.body),
    })
  }

  private match(method: string, path: string): { def: RouteDef; params: Record<string, string> } | null {
    for (const def of [...this.overrides, ...this.defaults]) {
      if (def.method !== method) continue
      const result = def.pattern.exec(path)
      if (!result) continue
      const params: Record<string, string> = {}
      def.keys.forEach((key, i) => {
        params[key] = decodeURIComponent(result[i + 1] ?? '')
      })
      return { def, params }
    }
    return null
  }

  private def(method: string, path: string, handler: Handler): void {
    const { pattern, keys } = compile(path)
    this.defaults.push({ method, pattern, keys, handler })
  }

  private id(): number {
    return ++this.nextId
  }

  private findQuiz(id: string): QuizMock | undefined {
    return this.state.quizes.find((q) => q.id === Number(id))
  }

  private registerDefaults(): void {
    const s = this.state
    const requireUser = (fn: Handler): Handler => (ctx) =>
      s.user ? fn(ctx) : fail(401, 'Token não fornecido')

    // ---------------- auth
    this.def('POST', '/auth/refresh', () =>
      s.user
        ? ok({ access_token: s.accessToken, expires_in: 900, token_type: 'Bearer', user: s.user }, 'Token renovado com sucesso')
        : fail(401, 'Refresh token inválido ou expirado'),
    )
    this.def('POST', '/auth/logout', () => {
      s.user = null
      return ok(null, 'Logout realizado com sucesso')
    })
    this.def('POST', '/auth/login', () => fail(401, 'E-mail ou senha inválidos'))
    this.def('POST', '/auth/register', ({ body }) =>
      ok({ user: makeUser({ id: this.id(), nome: String(body.nome ?? ''), email: String(body.email ?? '') }) }, 'Registro realizado com sucesso', 201),
    )
    this.def('POST', '/auth/resend-verification', () =>
      ok(null, 'Se a conta existir e ainda não estiver confirmada, enviamos um novo link.'),
    )
    this.def('POST', '/auth/verify-email', ({ body }) =>
      body.token === 'token-valido' ? ok(null, 'E-mail confirmado.') : fail(400, 'Link de confirmação inválido ou expirado'),
    )
    // Login social: o navegador é redirecionado para cá; basta uma página qualquer
    this.def('GET', '/auth/login/:provider', ({ params }) => ({
      status: 200,
      contentType: 'text/html',
      body: `<!doctype html><title>OAuth ${params.provider}</title><h1>OAuth ${params.provider} (mock)</h1>`,
    }))
    this.def('GET', '/users/me', requireUser(() => ok(s.user)))
    this.def('GET', '/users/me/exportar', requireUser(() =>
      ok({ gerado_em: '2026-11-20T10:00:00-03:00', termos: { versao_aceita: '2026-11-20', aceitos_em: null }, perfil: s.user, flashcards: s.flashcards, prompts: [], respostas: [] }, 'Dados exportados'),
    ))
    this.def('DELETE', '/users/delete/:id', requireUser(({ body }) =>
      body.senha === 'senhaCerta1' ? ok(null, 'Conta excluída com sucesso') : fail(400, 'Senha incorreta'),
    ))
    this.def(
      'PUT',
      '/users/update/:id',
      requireUser(({ body }) => {
        s.user = { ...(s.user as User), ...(body as Partial<User>) }
        return ok({ user: s.user }, 'Perfil atualizado com sucesso')
      }),
    )

    // ---------------- permissões / planos / assinatura
    this.def('GET', '/user/permissions', requireUser(() => ok(s.permissions)))
    this.def(
      'GET',
      '/user/assinatura',
      requireUser(() => (s.assinatura ? ok(s.assinatura) : fail(404, 'Nenhuma assinatura ativa'))),
    )
    this.def('GET', '/planos', () => ok(s.planos))
    this.def(
      'POST',
      '/planos/:id/assinar',
      requireUser(({ params }) => {
        const plano = s.planos.find((p) => p.id === Number(params.id))
        if (!plano) return fail(404, 'Plano não encontrado')
        if (Number(plano.preco_mensal) > 0) {
          return ok({ requires_payment: true, checkout_url: 'https://checkout.stripe.com/c/pay/e2e' })
        }
        s.assinatura = makeAssinaturaGratuita({ usuario_id: s.user?.id ?? 1, plano_id: plano.id, plano })
        return ok({ requires_payment: false, checkout_url: null, assinatura: s.assinatura }, 'Plano ativado')
      }),
    )
    this.def(
      'POST',
      '/planos/cancelar',
      requireUser(() => {
        const atual = s.assinatura
        if (atual?.recorrente) {
          s.assinatura = { ...atual, cancelar_no_fim_periodo: true }
          return ok({ assinatura: s.assinatura, cancelamento_agendado: true, ativo_ate: atual.data_fim })
        }
        s.assinatura = makeAssinaturaGratuita({ usuario_id: s.user?.id ?? 1 })
        return ok({ assinatura: s.assinatura, cancelamento_agendado: false, ativo_ate: null })
      }),
    )
    this.def(
      'POST',
      '/planos/portal',
      requireUser(() => ok({ url: 'https://billing.stripe.com/p/session/e2e_test' })),
    )

    // ---------------- preferências / progresso
    this.def(
      'GET',
      '/preferencias/usuario/:id',
      requireUser(() => (s.preferencias ? ok({ ...s.preferencias, tutoriais_vistos: s.tutoriaisVistos }) : fail(404, 'Preferências não encontradas'))),
    )
    this.def(
      'POST',
      '/preferencias',
      requireUser(({ body }) => {
        s.preferencias = { ...makePreferencias(), ...s.preferencias, ...(body as Partial<Preferencia>) }
        return ok(s.preferencias, 'Preferências salvas')
      }),
    )
    this.def('GET', '/progresso/usuario/:id', requireUser(() => ok(s.progresso)))
    // Séries fixas: 30 dias (revisões só nos 3 últimos) e 12 semanas a partir de 2026-08-31
    this.def('GET', '/progresso/historico', requireUser(() => {
      const dia = (n: number) => new Date(Date.UTC(2026, 9, 22 + n)).toISOString().slice(0, 10)
      const semana = (n: number) => new Date(Date.UTC(2026, 7, 31 + n * 7)).toISOString().slice(0, 10)
      return ok({
        revisoes_por_dia: Array.from({ length: 30 }, (_, i) => ({ dia: dia(i), total: i >= 27 ? i - 24 : 0 })),
        acertos_por_semana: Array.from({ length: 12 }, (_, i) => ({ semana: semana(i), total: i >= 9 ? 10 : 0, corretas: i >= 9 ? 5 + i - 9 : 0, taxa: i >= 9 ? (5 + i - 9) * 10 : 0 })),
        pronuncia_por_semana: Array.from({ length: 12 }, (_, i) => ({ semana: semana(i), tentativas: i === 11 ? 2 : 0, media: i === 11 ? 85 : 0 })),
        tempo_por_semana: Array.from({ length: 12 }, (_, i) => ({ semana: semana(i), minutos: i >= 10 ? 20 + (i - 10) * 15 : 0 })),
        distribuicao_cards: { novos: 2, aprendendo: 1, dominados: 1 },
        tempo_por_atividade: [
          { atividade: 'flashcards', minutos: 40 },
          { atividade: 'quiz', minutos: 15 },
          { atividade: 'pronuncia', minutos: 0 },
          { atividade: 'trilha', minutos: 25 },
          { atividade: 'escrita', minutos: 10 },
          { atividade: 'outros', minutos: 0 },
        ],
        trilha: {
          concluidas: 4,
          total: 36,
          por_nivel: ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'].map((nivel, i) => ({ nivel, concluidas: i === 0 ? 4 : 0, total: 6 })),
        },
        escrita: { textos: 3, ultimo_nivel: 'B1', por_semana: Array.from({ length: 12 }, (_, i) => ({ semana: semana(i), textos: i >= 10 ? i - 9 : 0 })) },
        certificados: 1,
      })
    }))
    this.def('POST', '/progresso/incrementar-tempo', requireUser(() => ok(s.progresso)))

    // ---------------- nivelamento (mock: 3 questões de gramática e uma amostra de cada habilidade;
    // no backend são 12 a 50 questões, a regra é adaptativa e a IA avalia escrita e fala)
    const niv = {
      respostas: [] as (number | null)[],
      modo: 'rapido',
      habilidades: ['gramatica'] as string[],
      etapa: 'gramatica',
      trocas: 0,
      falaFeitos: 0,
      falaPulada: false,
      leitura: null as (number | null)[] | null,
    }
    const TROCAS_NIV = 1
    const questaoNiv = (n: number) => ({
      id: 100 + n + niv.trocas * 10,
      enunciado: `Question ${n + 1}${niv.trocas ? ' (new)' : ''}: She ___ a teacher.`,
      alternativas: ['is', 'are', 'am', 'be'],
    })
    const FALA_NIV = [
      { item_id: 301, tipo: 'leitura', texto: 'I like to read books at night.' },
      { item_id: 302, tipo: 'pergunta', texto: 'What do you usually do on weekends?' },
    ]
    const acertosNiv = () => niv.respostas.filter((a) => a === 0).length
    const proximaEtapaNiv = () => {
      const i = niv.habilidades.indexOf(niv.etapa)
      niv.etapa = niv.habilidades[i + 1] ?? 'concluido'
    }
    const resultadoNiv = () => {
      if (s.nivelamentoFeito) {
        return {
          nivel: 'B1', nivel_ingles: 'intermediario', modo: 'moderado',
          habilidades: ['gramatica', 'leitura', 'escrita'],
          niveis: { gramatica: 'B1', leitura: 'B2', escrita: 'B1' },
          acertos: 2, puladas: 0, total: 3, leitura: { acertos: 3, total: 3 },
          avaliacoes: { escrita: [], fala: [] }, fala_pulada: false, certificado: 'BR-7KQ2-M9XA',
          concluido_em: '2026-11-20T10:00:00-03:00', pode_refazer_em: '2026-12-20T10:00:00-03:00',
          // Quem já tinha feito tem dois testes, para mostrar a evolução
          historico: [
            { nivel: 'A2', modo: 'rapido', niveis: { gramatica: 'A2' }, concluido_em: '2026-10-01T10:00:00-03:00' },
            { nivel: 'B1', modo: 'moderado', niveis: { gramatica: 'B1', leitura: 'B2', escrita: 'B1' }, concluido_em: '2026-11-20T10:00:00-03:00' },
          ],
        }
      }
      const gramatica = acertosNiv() >= 3 ? 'B2' : 'A2'
      const niveis: Record<string, string | null> = { gramatica }
      if (niv.habilidades.includes('leitura')) niveis.leitura = 'B1'
      if (niv.habilidades.includes('escrita')) niveis.escrita = 'B2'
      if (niv.habilidades.includes('fala')) niveis.fala = niv.falaPulada ? null : 'A2'
      const nivel = niv.habilidades.length > 1 ? 'B1' : gramatica
      const criterios = { gramatica: 4, vocabulario: 4, coerencia: 3, adequacao: 4 }
      return {
        nivel,
        nivel_ingles: nivel === 'A2' ? 'iniciante' : 'intermediario',
        modo: niv.modo,
        habilidades: niv.habilidades,
        niveis,
        acertos: acertosNiv(),
        puladas: niv.respostas.filter((a) => a === null).length,
        total: niv.respostas.length,
        leitura: niv.leitura ? { acertos: niv.leitura.filter((r) => r === 0).length, total: niv.leitura.length } : null,
        avaliacoes: {
          escrita: niv.habilidades.includes('escrita')
            ? [{ nivel: 'B2', criterios, feedback: 'Good use of linking words.', estimado: false, palavras: 45 }]
            : [],
          fala: niv.habilidades.includes('fala') && !niv.falaPulada
            ? [
                { tipo: 'leitura', nota: 90, nivel: null, criterios: null, feedback: null, estimado: false },
                { tipo: 'pergunta', nota: null, nivel: 'A2', criterios, feedback: 'Clear and simple answer.', estimado: false },
              ]
            : [],
        },
        fala_pulada: niv.falaPulada,
        concluido_em: '2026-11-20T10:00:00-03:00',
        pode_refazer_em: '2026-12-20T10:00:00-03:00',
        historico: [{ nivel, modo: niv.modo, niveis, concluido_em: '2026-11-20T10:00:00-03:00' }],
      }
    }
    const estadoNiv = () => {
      const concluido = niv.etapa === 'concluido'
      return {
        id: 1,
        modo: niv.modo,
        habilidades: niv.habilidades,
        etapa: niv.etapa,
        concluido,
        respondidas: niv.respostas.length,
        total: 3,
        puladas: niv.respostas.filter((a) => a === null).length,
        pode_voltar: niv.etapa === 'gramatica' && niv.respostas.length > 0,
        trocas_restantes: niv.etapa === 'gramatica' ? TROCAS_NIV - niv.trocas : 0,
        questao: niv.etapa === 'gramatica' ? questaoNiv(niv.respostas.length) : null,
        leitura: niv.etapa === 'leitura'
          ? {
              texto_id: 201, titulo: 'A Day at the Park', bloco: 1, blocos: 1,
              texto: 'Tom goes to the park every Sunday. He plays football with his friends.',
              perguntas: [
                { enunciado: 'When does Tom go to the park?', alternativas: ['On Sundays', 'On Mondays', 'Every day', 'Never'] },
                { enunciado: 'What does he play?', alternativas: ['Football', 'Tennis', 'Chess', 'Golf'] },
              ],
            }
          : null,
        escrita: niv.etapa === 'escrita'
          ? { tarefa_id: 401, enunciado: 'Write about your favourite place in your city.', min_palavras: 40, max_palavras: 120, tarefa: 1, tarefas: 1 }
          : null,
        fala: niv.etapa === 'fala' ? { ...FALA_NIV[niv.falaFeitos]!, item: niv.falaFeitos + 1, itens: FALA_NIV.length } : null,
        resultado: concluido ? resultadoNiv() : null,
      }
    }
    this.def('GET', '/nivelamento/resultado', requireUser(() => ok(s.nivelamentoFeito ? resultadoNiv() : null)))
    this.def('POST', '/nivelamento/usar-resultado', requireUser(() => {
      if (!s.nivelamentoFeito || !s.user) return fail(404, 'Você ainda não concluiu um teste de nivelamento')
      s.user = { ...s.user, nivel_cefr: 'B1', nivel_origem: 'teste', nivel_ingles: 'intermediario', nivel_atualizado_em: '2026-11-20T10:00:00-03:00' }
      return ok(s.user, 'Seu nível voltou a ser o do teste')
    }))
    this.def('POST', '/nivelamento/iniciar', requireUser(({ body }) => {
      if (niv.respostas.length === 0) {
        if (body.modo) niv.modo = String(body.modo)
        const pedidas = Array.isArray(body.habilidades) ? (body.habilidades as string[]) : []
        niv.habilidades = ['gramatica', ...['leitura', 'escrita', 'fala'].filter((h) => pedidas.includes(h))]
      }
      return ok(estadoNiv())
    }))
    this.def('POST', '/nivelamento/:id/responder', requireUser(({ body }) => {
      if (niv.etapa === 'gramatica') {
        niv.respostas.push(body.pular ? null : Number(body.alternativa))
        if (niv.respostas.length >= 3) proximaEtapaNiv()
      } else if (niv.etapa === 'leitura') {
        niv.leitura = body.respostas as (number | null)[]
        proximaEtapaNiv()
      } else if (niv.etapa === 'escrita') {
        const palavras = String(body.texto ?? '').match(/[a-zA-Z']+/g)?.length ?? 0
        if (palavras < 40 || palavras > 120) return fail(422, 'Escreva entre 40 e 120 palavras')
        proximaEtapaNiv()
      } else if (niv.etapa === 'fala') {
        niv.falaFeitos++
        if (niv.falaFeitos >= FALA_NIV.length) proximaEtapaNiv()
      }
      return ok(estadoNiv())
    }))
    this.def('POST', '/nivelamento/:id/voltar', requireUser(() => {
      const desfeita = niv.respostas.pop()
      if (desfeita === undefined) return fail(422, 'Esta já é a primeira questão')
      return ok({ ...estadoNiv(), alternativa_anterior: desfeita, pulada_anterior: desfeita === null })
    }))
    this.def('POST', '/nivelamento/:id/trocar', requireUser(() => {
      if (niv.trocas >= TROCAS_NIV) return fail(422, 'Você já usou todas as trocas deste teste')
      niv.trocas++
      return ok(estadoNiv())
    }))
    this.def('POST', '/nivelamento/:id/pular-etapa', requireUser(() => {
      if (niv.etapa !== 'fala') return fail(422, 'Só a etapa de fala pode ser pulada')
      niv.falaPulada = true
      proximaEtapaNiv()
      return ok(estadoNiv())
    }))
    // ---------------- certificados (o do nivelamento) e tutoriais vistos
    const CERTIFICADO = {
      codigo: 'BR-7KQ2-M9XA',
      tipo: 'nivelamento',
      nome: 'Maria Silva',
      nivel: 'B1',
      niveis: { gramatica: 'B1', leitura: 'B2', escrita: 'B1' },
      modo: 'moderado',
      emitido_em: '2026-11-20T10:00:00-03:00',
      valido: true,
    }
    this.def('GET', '/certificados', requireUser(() => ok(s.nivelamentoFeito ? [CERTIFICADO] : [])))
    this.def('GET', '/certificados/verificar/:codigo', ({ params }) =>
      String(params.codigo).toUpperCase() === CERTIFICADO.codigo ? ok(CERTIFICADO) : fail(404, 'Certificado não encontrado'),
    )
    this.def('POST', '/preferencias/tutoriais', requireUser(({ body }) => {
      s.tutoriaisVistos = [...new Set([...s.tutoriaisVistos, String(body.tela)])]
      return ok({ tutoriais_vistos: s.tutoriaisVistos })
    }))
    this.def('DELETE', '/preferencias/tutoriais', requireUser(() => {
      s.tutoriaisVistos = []
      return ok({ tutoriais_vistos: [] })
    }))

    // ---------------- trilha de lições (a correção real fica no TrilhaService)
    const LICOES = [
      {
        id: 1, nivel: 'A1', ordem: 1, titulo: 'The Verb To Be', objetivo: 'You will learn to use am, is and are.',
        explicacao: 'We use the verb to be to say who people are.\n\n• I am a student.\n• She is from Spain.',
        exercicios: [
          { tipo: 'multipla_escolha', enunciado: 'She ___ a doctor.', alternativas: ['am', 'is', 'are', 'be'] },
          { tipo: 'completar', enunciado: 'I ___ twelve years old.' },
        ],
        certas: [1, 'am'],
      },
      {
        id: 2, nivel: 'A1', ordem: 2, titulo: 'Present Simple', objetivo: 'You will learn to talk about routines.',
        explicacao: 'We use the present simple for habits.\n\n• I work every day.',
        exercicios: [{ tipo: 'multipla_escolha', enunciado: 'He ___ in London.', alternativas: ['live', 'lives', 'living', 'lived'] }],
        certas: [1],
      },
    ]
    const trilha = { notas: {} as Record<number, number> }
    const licaoPublica = (l: (typeof LICOES)[number]) => {
      const { certas: _certas, ...resto } = l
      const proxima = LICOES.find((o) => o.nivel === l.nivel && o.ordem === l.ordem + 1)
      return { ...resto, concluida: (trilha.notas[l.id] ?? 0) >= 70, melhor_nota: trilha.notas[l.id] ?? 0, proxima_id: proxima?.id ?? null }
    }
    this.def('GET', '/trilha', requireUser(() => {
      const concluidas = LICOES.filter((l) => (trilha.notas[l.id] ?? 0) >= 70).length
      return ok({
        nivel_aluno: 'A1',
        niveis: [
          {
            nivel: 'A1', liberado: true, concluido: concluidas === LICOES.length, concluidas, total: LICOES.length,
            certificado: concluidas === LICOES.length ? 'BR-TRIL-HA01' : null,
            licoes: LICOES.map((l) => ({ id: l.id, ordem: l.ordem, titulo: l.titulo, objetivo: l.objetivo, concluida: (trilha.notas[l.id] ?? 0) >= 70, melhor_nota: trilha.notas[l.id] ?? 0 })),
          },
          { nivel: 'A2', liberado: false, concluido: false, concluidas: 0, total: 6, certificado: null, licoes: [] },
        ],
      })
    }))
    this.def('GET', '/trilha/licoes/:id', requireUser(({ params }) => {
      const l = LICOES.find((o) => o.id === Number(params.id))
      return l ? ok(licaoPublica(l)) : fail(404, 'Lição não encontrada')
    }))
    this.def('POST', '/trilha/licoes/:id/responder', requireUser(({ params, body }) => {
      const l = LICOES.find((o) => o.id === Number(params.id))
      if (!l) return fail(404, 'Lição não encontrada')
      const respostas = Array.isArray(body.respostas) ? body.respostas : []
      const correcao = l.certas.map((c, i) => {
        const r = respostas[i]
        const correta = typeof c === 'number' ? Number(r) === c : String(r ?? '').trim().toLowerCase() === c
        return { correta, resposta_certa: typeof c === 'number' ? String(l.exercicios[i]?.alternativas?.[c]) : c, explicacao: 'We use is with he, she and it.' }
      })
      const acertos = correcao.filter((c) => c.correta).length
      const nota = Math.round((acertos / correcao.length) * 100)
      trilha.notas[l.id] = Math.max(trilha.notas[l.id] ?? 0, nota)
      const todas = LICOES.every((o) => (trilha.notas[o.id] ?? 0) >= 70)
      return ok({
        nota, acertos, total: correcao.length, aprovada: nota >= 70, correcao,
        flashcards_criados: correcao.length - acertos,
        certificado: todas && nota >= 70 ? 'BR-TRIL-HA01' : null,
      })
    }))

    // ---------------- escrita corrigida (a avaliação real é da IA, no EscritaService)
    const escrita = { tentativas: [] as Record<string, unknown>[], restantes: 10 }
    const TAREFA = { id: 3, nivel: 'A2', enunciado: 'Write about your last weekend.', min_palavras: 40, max_palavras: 250 }
    this.def('GET', '/escrita', requireUser(() => ok({ tentativas: escrita.tentativas, restantes_hoje: escrita.restantes, limite_diario: 10 })))
    this.def('GET', '/escrita/tarefa', requireUser(() => ok(TAREFA)))
    this.def('POST', '/escrita', requireUser(({ body }) => {
      escrita.restantes--
      const tentativa = {
        id: escrita.tentativas.length + 1, nivel_tarefa: 'A2', enunciado: TAREFA.enunciado, texto: String(body.texto), nivel: 'A2',
        criterios: { gramatica: 70, vocabulario: 65, coerencia: 80 }, feedback: 'Good text. Check the past tense.',
        correcoes: [{ trecho: 'I go to the beach', sugestao: 'I went to the beach', explicacao: 'Use the past simple for finished actions.' }],
        estimado: false, criado_em: new Date().toISOString(),
      }
      escrita.tentativas.unshift(tentativa)
      return ok({ ...tentativa, flashcards_criados: 1, restantes_hoje: escrita.restantes }, 'Texto corrigido', 201)
    }))

    // ---------------- depoimentos (moderados pelo admin) e notificações no navegador
    const depo = { meu: null as Record<string, unknown> | null }
    this.def('GET', '/depoimentos', () =>
      ok([{ id: 1, nome: 'Ana L.', nivel: 'B1', texto: 'A trilha e os flashcards me ajudaram muito a manter a rotina.', nota: 5, criado_em: '2026-11-10T10:00:00-03:00' }]),
    )
    this.def('GET', '/depoimentos/meu', requireUser(() => ok(depo.meu)))
    this.def('POST', '/depoimentos/meu', requireUser(({ body }) => {
      depo.meu = { id: 9, texto: String(body.texto), nota: Number(body.nota), status: 'pendente', criado_em: new Date().toISOString() }
      return ok(depo.meu, 'Depoimento enviado para aprovação', 201)
    }))
    this.def('DELETE', '/depoimentos/meu', requireUser(() => {
      depo.meu = null
      return ok(null)
    }))
    this.def('GET', '/admin/depoimentos', requireUser(() =>
      ok([{ id: 4, texto: 'Gostei muito das lições curtas da trilha.', nota: 4, status: 'pendente', criado_em: '2026-11-28T10:00:00-03:00', nome: 'João Souza', email: 'joao@example.com' }]),
    ))
    this.def('POST', '/admin/depoimentos/:id/moderar', requireUser(({ params, body }) =>
      ok({ id: Number(params.id), texto: 'Gostei muito das lições curtas da trilha.', nota: 4, status: String(body.status), criado_em: '2026-11-28T10:00:00-03:00' }),
    ))
    // Sem chave VAPID: a tela mostra "não configurado" (o navegador do teste não assina push)
    this.def('GET', '/push/chave', requireUser(() => ok({ chave_publica: null })))

    // Dashboard numa chamada (no backend: DashboardController); mesmos dados das rotas separadas
    this.def('GET', '/dashboard/resumo', requireUser(() => {
      const agora = Date.now()
      const devidos = s.flashcards.filter((f) => !f.proxima_revisao || new Date(f.proxima_revisao).getTime() <= agora)
      return ok({
        progresso: s.progresso,
        revisoes_pendentes: devidos.length,
        meta_diaria: s.metaDiaria,
        nivelamento: s.nivelamentoFeito ? resultadoNiv() : null,
      })
    }))
    this.def('GET', '/admin/nivelamento/questoes-trocadas', requireUser(() =>
      ok([
        { questao_id: 7, nivel: 'B1', categoria: 'gramatica', enunciado: 'If I ___ rich, I would travel.', total: 4, nao_entendi: 1, com_problema: 3 },
      ]),
    ))

    // ---------------- gamificação (as regras reais ficam no backend)
    this.def('GET', '/meta-diaria', requireUser(() => ok(s.metaDiaria)))
    this.def('GET', '/conquistas', requireUser(() => ok(s.conquistas)))
    this.def('POST', '/conquistas/vistas', requireUser(() => {
      s.conquistas = s.conquistas.map((c) => ({ ...c, nova: false }))
      return ok(null, 'Conquistas marcadas como vistas')
    }))

    // ---------------- pronúncia (a nota real é calculada pelo backend; aqui, só igual ou diferente)
    const pronuncia = { notas: [] as number[] }
    this.def('GET', '/pronuncia/frases', requireUser(() =>
      ok([
        { texto: 'Where is the station?', origem: 'prompt' },
        { texto: 'Nice to meet you.', origem: 'basica' },
      ]),
    ))
    this.def('POST', '/pronuncia/tentativas', requireUser(({ body }) => {
      const limpar = (v: unknown) => String(v ?? '').toLowerCase().replace(/[^a-z' ]/g, '').trim()
      const igual = limpar(body.frase) === limpar(body.reconhecido)
      const nota = igual ? 100 : 67
      pronuncia.notas.push(nota)
      const tentativa = { id: pronuncia.notas.length, usuario_id: 1, frase: String(body.frase), reconhecido: String(body.reconhecido), nota, criado_em: new Date().toISOString() }
      return ok({ tentativa, nota, faltando: igual ? [] : ['station'] }, 'Tentativa registrada', 201)
    }))
    this.def('GET', '/pronuncia/resumo', requireUser(() => {
      const n = pronuncia.notas
      return ok({
        total: n.length,
        media: n.length ? Math.round(n.reduce((a, b) => a + b, 0) / n.length) : 0,
        melhor: n.length ? Math.max(...n) : 0,
        recentes: [],
      })
    }))

    // ---------------- tags
    this.def('GET', '/tags', requireUser(() => ok(s.tags)))

    // ---------------- flashcards (rotas específicas antes de /flashcards/:id)
    this.def(
      'GET',
      '/flashcards/revisao',
      requireUser(({ url }) => {
        const agora = Date.now()
        const devidos = s.flashcards.filter((f) => !f.proxima_revisao || new Date(f.proxima_revisao).getTime() <= agora)
        const limite = Number(url.searchParams.get('limite')) || undefined
        return ok({ total: devidos.length, flashcards: limite ? devidos.slice(0, limite) : devidos })
      }),
    )
    this.def(
      'POST',
      '/flashcards/:id/revisao',
      requireUser(({ params, body }) => {
        const card = s.flashcards.find((f) => f.id === Number(params.id))
        if (!card) return fail(404, 'Flashcard não encontrado')
        const dias = body.nota === 'errei' ? 0 : body.nota === 'bom' ? 3 : 7
        // "Errei" volta em 10 minutos; Bom/Fácil saem da fila do dia
        card.proxima_revisao = new Date(Date.now() + (dias === 0 ? 600_000 : dias * 86_400_000)).toISOString()
        card.ultima_revisao = new Date().toISOString()
        return ok(card, 'Revisão registrada')
      }),
    )
    this.def('GET', '/flashcards', requireUser(() => ok(s.flashcards)))
    this.def(
      'POST',
      '/flashcards',
      requireUser(({ body }) => {
        const card: Flashcard = {
          id: this.id(),
          usuario_id: s.user?.id ?? 1,
          frente: String(body.frente ?? ''),
          verso: String(body.verso ?? ''),
          nivel_dificuldade: (body.nivel_dificuldade as Flashcard['nivel_dificuldade']) ?? 'iniciante',
          modo_estudo: (body.modo_estudo as Flashcard['modo_estudo']) ?? 'virar',
          proxima_revisao: new Date().toISOString(),
          criado_em: new Date().toISOString(),
        }
        s.flashcards.unshift(card)
        return ok(card, 'Flashcard criado com sucesso', 201)
      }),
    )
    this.def(
      'GET',
      '/flashcards/:id',
      requireUser(({ params }) => {
        const card = s.flashcards.find((f) => f.id === Number(params.id))
        return card ? ok(card) : fail(404, 'Flashcard não encontrado')
      }),
    )
    this.def(
      'PUT',
      '/flashcards/edit/:id',
      requireUser(({ params, body }) => {
        const card = s.flashcards.find((f) => f.id === Number(params.id))
        if (!card) return fail(404, 'Flashcard não encontrado')
        Object.assign(card, body)
        return ok(card, 'Flashcard atualizado')
      }),
    )
    this.def(
      'DELETE',
      '/flashcards/delete/:id',
      requireUser(({ params }) => {
        s.flashcards = s.flashcards.filter((f) => f.id !== Number(params.id))
        return ok(null, 'Flashcard excluído')
      }),
    )

    // ---------------- quizes
    this.def('GET', '/quizes', requireUser(() => ok(s.quizes.map(resumoQuiz))))
    this.def(
      'POST',
      '/quizes/gerar',
      requireUser(({ body }) => {
        const id = this.id()
        const quiz: QuizMock = {
          id,
          usuario_id: s.user?.id ?? 1,
          titulo: String(body.titulo ?? 'Quiz dos meus flashcards'),
          descricao: null,
          tipo_criacao: 'flashcards',
          nivel_dificuldade: 'iniciante',
          total_questoes: 1,
          tempo_limite: null,
          publico: false,
          criado_em: new Date().toISOString(),
          atualizado_em: new Date().toISOString(),
          questoes: [
            {
              id: id * 10,
              quiz_id: id,
              tipo: 'multipla_escolha',
              enunciado: 'apple',
              ordem: 1,
              explicacao: null,
              alternativas: [
                { id: id * 100 + 1, texto: 'maçã', ordem: 1, correta: true },
                { id: id * 100 + 2, texto: 'livro', ordem: 2, correta: false },
                { id: id * 100 + 3, texto: 'casa', ordem: 3, correta: false },
                { id: id * 100 + 4, texto: 'gato', ordem: 4, correta: false },
              ],
            },
          ],
        }
        s.quizes.push(quiz)
        return ok(resumoQuiz(quiz), 'Quiz gerado com sucesso', 201)
      }),
    )
    this.def(
      'POST',
      '/quizes',
      requireUser(({ body }) => {
        const id = this.id()
        const quiz: QuizMock = {
          id,
          usuario_id: s.user?.id ?? 1,
          titulo: String(body.titulo ?? ''),
          descricao: (body.descricao as string) ?? null,
          tipo_criacao: 'manual',
          nivel_dificuldade: 'iniciante',
          total_questoes: 0,
          tempo_limite: null,
          publico: false,
          criado_em: new Date().toISOString(),
          atualizado_em: new Date().toISOString(),
          questoes: [],
        }
        s.quizes.push(quiz)
        return ok(resumoQuiz(quiz), 'Quiz criado com sucesso', 201)
      }),
    )
    this.def(
      'GET',
      '/quizes/:id/questoes',
      requireUser(({ params }) => {
        const quiz = this.findQuiz(params.id ?? '')
        return quiz ? ok(quiz.questoes) : fail(404, 'Quiz não encontrado')
      }),
    )
    this.def(
      'PUT',
      '/quizes/:id/questoes',
      requireUser(({ params, body }) => {
        const quiz = this.findQuiz(params.id ?? '')
        if (!quiz) return fail(404, 'Quiz não encontrado')
        const input = Array.isArray(body.questoes) ? (body.questoes as Record<string, unknown>[]) : []
        quiz.questoes = input.map((q, i) => {
          const qid = this.id()
          const alternativas = Array.isArray(q.alternativas) ? (q.alternativas as { texto: string; correta: boolean }[]) : []
          return {
            id: qid,
            quiz_id: quiz.id,
            tipo: q.tipo === 'completar' ? 'completar' : 'multipla_escolha',
            enunciado: String(q.enunciado ?? ''),
            ordem: i + 1,
            resposta_esperada: (q.resposta_esperada as string) ?? null,
            explicacao: (q.explicacao as string) ?? null,
            alternativas: alternativas.map((a, j) => ({ id: this.id(), texto: a.texto, ordem: j + 1, correta: a.correta })),
          }
        })
        return ok(quiz.questoes, 'Questões salvas com sucesso')
      }),
    )
    this.def(
      'POST',
      '/quizes/:id/questoes/:questaoId/verificar',
      requireUser(({ params, body }) => {
        const quiz = this.findQuiz(params.id ?? '')
        const questao = quiz?.questoes.find((q) => q.id === Number(params.questaoId))
        return questao ? ok(corrigir(questao, body)) : fail(404, 'Questão não encontrada')
      }),
    )
    this.def(
      'POST',
      '/quizes/:id/finalizar',
      requireUser(({ params, body }) => {
        const quiz = this.findQuiz(params.id ?? '')
        if (!quiz) return fail(404, 'Quiz não encontrado')
        const respostas = Array.isArray(body.respostas) ? (body.respostas as Record<string, unknown>[]) : []
        const correcao = quiz.questoes.map((q) => corrigir(q, respostas.find((r) => Number(r.questao_id) === q.id) ?? {}))
        const acertos = correcao.filter((c) => c.correta).length
        const total = correcao.length
        return ok(
          {
            quiz_id: quiz.id,
            total,
            acertos,
            erros: total - acertos,
            percentual: total ? Math.round((acertos / total) * 100) : 0,
            correcao,
            flashcards_criados: total - acertos,
          },
          'Tentativa registrada com sucesso',
        )
      }),
    )
    this.def(
      'GET',
      '/quizes/:id',
      requireUser(({ params }) => {
        const quiz = this.findQuiz(params.id ?? '')
        return quiz ? ok(semGabarito(quiz)) : fail(404, 'Quiz não encontrado')
      }),
    )
    this.def(
      'PUT',
      '/quizes/:id',
      requireUser(({ params, body }) => {
        const quiz = this.findQuiz(params.id ?? '')
        if (!quiz) return fail(404, 'Quiz não encontrado')
        Object.assign(quiz, body)
        return ok(resumoQuiz(quiz), 'Quiz atualizado com sucesso')
      }),
    )
    this.def(
      'DELETE',
      '/quizes/:id',
      requireUser(({ params }) => {
        s.quizes = s.quizes.filter((q) => q.id !== Number(params.id))
        return ok(null, 'Quiz excluído')
      }),
    )
  }
}
