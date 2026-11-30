/**
 * Tutoriais de cada tela (o "?" ao lado do título). A chave é o nome da rota; cada passo aponta
 * para um elemento da tela (seletor CSS) e tem o título e o texto em
 * tutorial.telas.{tela}.{n}.titulo/texto (n começa em 1).
 *
 * Passo sem alvo, ou cujo alvo não está na tela (ex.: a meta do dia antes de carregar), aparece
 * centralizado ou é pulado. Ao mudar a tela, confira se as classes usadas aqui ainda existem.
 */
export interface PassoTutorial {
  /** Seletor do elemento destacado; vários separados por vírgula valem o primeiro que existir */
  alvo?: string
  /** Sem o alvo na tela, o passo é pulado (em vez de aparecer centralizado) */
  opcional?: boolean
}

const TITULO = '.ui-page-header__title'

export const TUTORIAIS: Record<string, PassoTutorial[]> = {
  dashboard: [
    { alvo: TITULO },
    { alvo: '.dashboard__nivelamento, .dashboard__nivel', opcional: true },
    { alvo: '.dashboard__meta', opcional: true },
    { alvo: '.dashboard__stats' },
    { alvo: '.dashboard__features' },
  ],
  flashcards: [{ alvo: TITULO }, { alvo: '.fcard-list__review', opcional: true }, { alvo: '.fcard-list__grid', opcional: true }],
  'flashcard-study': [{ alvo: '.fcard-study__card' }, { alvo: '.fcard-study__body' }, { alvo: '.fcard-study__progress', opcional: true }],
  'flashcard-review': [{ alvo: '.fcard-study__card' }, { alvo: '.fcard-study__body' }],
  quizes: [{ alvo: TITULO }, { alvo: '.quiz-gerar__row', opcional: true }, { alvo: '.quiz-list__grid', opcional: true }],
  'quiz-add': [{ alvo: '.quiz-form__grid' }, { alvo: '.quiz-form__actions' }],
  'quiz-edit': [{ alvo: TITULO }],
  'quiz-play': [{ alvo: '.quiz-play__progress, ' + TITULO }, { alvo: TITULO }],
  prompts: [{ alvo: TITULO }, { alvo: '.prompt-list__create', opcional: true }, { alvo: '.prompt-list__grid', opcional: true }],
  'prompt-detail': [{ alvo: TITULO }, { alvo: '.prompt-detail__panel', opcional: true }],
  pronuncia: [
    { alvo: '.pronuncia__frase', opcional: true },
    { alvo: '.pronuncia__ouvir', opcional: true },
    { alvo: '.pronuncia__acoes', opcional: true },
    { alvo: '.pronuncia__resumo' },
  ],
  nivelamento: [{ alvo: '.nivelamento__modos', opcional: true }, { alvo: '.nivelamento__habilidades', opcional: true }, { alvo: TITULO }],
  progresso: [{ alvo: '.progress-dash__grid' }, { alvo: '.progress-dash__graficos', opcional: true }],
  conquistas: [{ alvo: '.conquistas__total, ' + TITULO }, { alvo: '.conquistas__grid', opcional: true }],
  preferencias: [{ alvo: '.user-preferences__form, ' + TITULO }, { alvo: '.user-preferences__meta', opcional: true }],
  profile: [{ alvo: '.user-profile__identity' }, { alvo: '.user-profile__list' }, { alvo: '.user-profile__delete', opcional: true }],
  'profile-edit': [{ alvo: TITULO }],
  tags: [{ alvo: TITULO }, { alvo: '.tag-list__grid', opcional: true }],
  planos: [{ alvo: '.planos__grid, ' + TITULO }],
  ajuda: [{ alvo: '.ajuda__busca, ' + TITULO }],
  trilha: [{ alvo: TITULO }, { alvo: '.trilha__niveis', opcional: true }],
  'trilha-licao': [{ alvo: '.trilha-licao__explicacao', opcional: true }, { alvo: '.trilha-licao__exercicios', opcional: true }],
  escrita: [{ alvo: '.escrita__tarefa', opcional: true }, { alvo: '.escrita__texto', opcional: true }, { alvo: TITULO }],
  admin: [{ alvo: TITULO }],
}

export const temTutorial = (tela: unknown): tela is string => typeof tela === 'string' && tela in TUTORIAIS
