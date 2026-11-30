import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'
import { makeFlashcard, makeUser } from './support/data'
import { expect, open, test } from './support/fixtures'
import { t } from './support/i18n'

/** Flashcards com modo de estudo (escrever ou falar a resposta), o progresso novo e o "Voltar" */

const semViolacoesGraves = async (page: Page, tela: string) => {
  await page.waitForLoadState('networkidle')
  await page.waitForTimeout(300)
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('.ui-toasts').analyze()
  const graves = violations.filter((v) => v.impact === 'critical' || v.impact === 'serious').map((v) => ({ regra: v.id, alvos: v.nodes.map((n) => n.target.join(' ')) }))
  expect(graves, `${tela}: violações graves de acessibilidade`).toEqual([])
}

const vencido = new Date(Date.now() - 86_400_000).toISOString()

/** Reconhecimento de voz falso: "ouve" a frase pedida e encerra (o navegador do teste não tem microfone) */
const vozFalsa = (page: Page, frase: string) =>
  page.addInitScript((texto) => {
    class Reconhecedor {
      lang = 'en-US'
      interimResults = false
      maxAlternatives = 1
      onresult: ((e: unknown) => void) | null = null
      onerror: ((e: unknown) => void) | null = null
      onend: (() => void) | null = null
      start() {
        setTimeout(() => {
          this.onresult?.({ results: [[{ transcript: texto }]] })
          this.onend?.()
        }, 50)
      }
      stop() {}
      abort() {}
    }
    ;(window as unknown as Record<string, unknown>).SpeechRecognition = Reconhecedor
  }, frase)

test.describe('Flashcards: modo de estudo', () => {
  test('ao criar, escolhe "Escrever" e o card mostra o modo na lista', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias().withFlashcards([])
    await open(page, '/flashcards')
    await page.getByRole('button', { name: t('flashcards.createFirst') }).click()
    const dialog = page.getByRole('dialog', { name: t('flashcards.newFlashcard') })
    await dialog.getByRole('textbox', { name: t('flashcards.pergunta') }).fill('cachorro')
    await dialog.getByRole('textbox', { name: t('flashcards.resposta') }).fill('dog')
    // "Virar" vem marcado; "Falar" avisa que o verso precisa estar em inglês
    await expect(dialog.getByRole('button', { name: new RegExp(t('flashcards.modo.virar.nome')) })).toHaveAttribute('aria-pressed', 'true')
    await dialog.getByRole('button', { name: new RegExp(t('flashcards.modo.falar.nome')) }).click()
    await expect(dialog.getByText(t('flashcards.modo.falarDica'))).toBeVisible()
    await dialog.getByRole('button', { name: new RegExp(t('flashcards.modo.escrever.nome')) }).click()
    await semViolacoesGraves(page, 'formulário do flashcard')

    const criar = api.waitFor('POST', '/flashcards')
    await dialog.getByRole('button', { name: t('common.criar') }).click()
    expect((await criar).postDataJSON()).toMatchObject({ frente: 'cachorro', verso: 'dog', modo_estudo: 'escrever' })
    await expect(page.getByRole('article').filter({ hasText: 'dog' })).toContainText(t('flashcards.modo.escrever.nome'))
  })

  test('modo escrever: digita a resposta, vê se acertou e se avalia', async ({ page, api }) => {
    api
      .asUser(makeUser())
      .withPreferencias()
      .withFlashcards([makeFlashcard(1, { frente: 'cachorro', verso: 'dog', modo_estudo: 'escrever', proxima_revisao: vencido })])
    await open(page, '/flashcards/revisao')

    await page.getByLabel(t('flashcardStudy.suaResposta')).fill('Dog!')
    await page.getByRole('button', { name: t('flashcardStudy.verificar') }).click()
    await expect(page.getByRole('status').filter({ hasText: t('flashcardStudy.certo') })).toBeVisible()
    await semViolacoesGraves(page, 'resposta escrita')

    const revisao = api.waitFor('POST', '/flashcards/1/revisao')
    await page.getByRole('button', { name: t('flashcardStudy.rateEasy') }).click()
    expect((await revisao).postDataJSON()).toEqual({ nota: 'facil' })
  })

  test('modo escrever: resposta errada mostra a esperada (sem a explicação do card de erro)', async ({ page, api }) => {
    api
      .asUser(makeUser())
      .withPreferencias()
      .withFlashcards([makeFlashcard(1, { frente: 'She ___ a doctor.', verso: 'is\n\nWe use is with he, she and it.', modo_estudo: 'escrever', proxima_revisao: vencido })])
    await open(page, '/flashcards/revisao')

    await page.getByLabel(t('flashcardStudy.suaResposta')).fill('are')
    await page.getByRole('button', { name: t('flashcardStudy.verificar') }).click()
    await expect(page.getByText(t('flashcardStudy.errado'))).toBeVisible()
    await expect(page.getByText(t('flashcardStudy.esperada', { resposta: 'is' }))).toBeVisible()
    await expect(page.getByRole('button', { name: t('flashcardStudy.rateHard') })).toBeVisible()
  })

  test('modo falar: responde em voz alta e o card compara com o verso', async ({ page, api }) => {
    await vozFalsa(page, 'good morning')
    api
      .asUser(makeUser())
      .withPreferencias()
      .withFlashcards([makeFlashcard(1, { frente: 'Bom dia', verso: 'Good morning', modo_estudo: 'falar', proxima_revisao: vencido })])
    await open(page, '/flashcards/revisao')

    await page.getByRole('button', { name: t('flashcardStudy.falar') }).click()
    await expect(page.getByText(t('flashcardStudy.voceDisse', { texto: 'good morning' }))).toBeVisible()
    await expect(page.getByRole('status').filter({ hasText: t('flashcardStudy.certo') })).toBeVisible()
    await expect(page.getByRole('button', { name: t('flashcardStudy.rateGood') })).toBeVisible()
  })

  test('"Ver a resposta" vira o card sem responder', async ({ page, api }) => {
    api
      .asUser(makeUser())
      .withPreferencias()
      .withFlashcards([makeFlashcard(1, { frente: 'cachorro', verso: 'dog', modo_estudo: 'escrever', proxima_revisao: vencido })])
    await open(page, '/flashcards/revisao')
    await page.getByRole('button', { name: t('flashcardStudy.verResposta') }).click()
    await expect(page.getByRole('button', { name: t('flashcardStudy.rateHard') })).toBeVisible()
  })
})

test.describe('Progresso com trilha, escrita e certificados', () => {
  test('mostra os números novos, o tempo por atividade e a trilha por nível', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/progresso')
    await expect(page.getByText(t('progresso.trilhaLicoes'))).toBeVisible()
    await expect(page.getByText('4/36')).toBeVisible()
    await expect(page.getByText(t('progresso.textosCorrigidos'), { exact: true })).toBeVisible()
    await expect(page.getByText(t('progresso.certificados'), { exact: true })).toBeVisible()
    await expect(page.getByText(t('progresso.graficos.tempoPorAtividade'), { exact: true })).toBeVisible()
    await expect(page.getByRole('heading', { name: t('progresso.graficos.trilhaPorNivel') })).toBeVisible()
    await expect(page.getByText(t('progresso.nivelUltimoTexto', { nivel: 'B1' }))).toBeVisible()
    await semViolacoesGraves(page, 'progresso')
  })
})

test.describe('Voltar nas telas novas', () => {
  test('Sobre tem Voltar: para o início sem login e para o dashboard logado', async ({ page, api }) => {
    await open(page, '/sobre')
    await expect(page.getByRole('link', { name: t('common.voltar') })).toHaveAttribute('href', '/')

    api.asUser(makeUser()).withPreferencias()
    await open(page, '/sobre')
    await page.getByRole('link', { name: t('common.voltar') }).click()
    await expect(page).toHaveURL(/\/dashboard$/)
  })

  test('certificado tem Voltar para o perfil', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/certificados/BR-7KQ2-M9XA')
    await expect(page.getByRole('link', { name: t('common.voltar') })).toHaveAttribute('href', '/profile')
  })
})
