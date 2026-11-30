import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'
import { makeAdmin, makeFlashcards, makeUser } from './support/data'
import { expect, open, test } from './support/fixtures'
import { t } from './support/i18n'

/** Trilha de lições, escrita corrigida, depoimentos (Sobre), notificações e revisão offline */

const semViolacoesGraves = async (page: Page, tela: string) => {
  await page.waitForLoadState('networkidle')
  await page.waitForTimeout(300)
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('.ui-toasts').analyze()
  const graves = violations.filter((v) => v.impact === 'critical' || v.impact === 'serious').map((v) => ({ regra: v.id, alvos: v.nodes.map((n) => n.target.join(' ')) }))
  expect(graves, `${tela}: violações graves de acessibilidade`).toEqual([])
}

test.describe('Trilha de lições', () => {
  test('mostra os níveis, faz uma lição e mostra a correção', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/trilha')
    await expect(page.getByRole('heading', { level: 1, name: t('trilha.titulo') })).toBeVisible()
    await expect(page.getByText('The Verb To Be')).toBeVisible()
    await semViolacoesGraves(page, 'trilha')

    await page.getByRole('link', { name: /The Verb To Be/ }).click()
    await expect(page.getByRole('heading', { level: 1, name: 'The Verb To Be' })).toBeVisible()
    await expect(page.getByText('She is from Spain.')).toBeVisible()

    // Uma certa e uma errada: 50%, não passa, e o erro vira flashcard
    await page.getByRole('radio', { name: 'is', exact: true }).check()
    await page.getByLabel(t('trilha.suaResposta')).fill('are')
    const responder = api.waitFor('POST', '/trilha/licoes/1/responder')
    await page.getByRole('button', { name: t('trilha.corrigir') }).click()
    expect((await responder).postDataJSON()).toEqual({ respostas: [1, 'are'] })

    await expect(page.getByText(t('trilha.reprovada', { nota: 50 }))).toBeVisible()
    await expect(page.getByText(t('trilha.errada', { resposta: 'am' }))).toBeVisible()
    await expect(page.getByText(t('trilha.errosViraramCards', 1))).toBeVisible()
    await semViolacoesGraves(page, 'lição corrigida')

    // De novo, tudo certo: passa e oferece a próxima lição
    await page.getByRole('button', { name: t('trilha.tentarDeNovo') }).click()
    await page.getByRole('radio', { name: 'is', exact: true }).check()
    await page.getByLabel(t('trilha.suaResposta')).fill('am')
    await page.getByRole('button', { name: t('trilha.corrigir') }).click()
    await expect(page.getByText(t('trilha.aprovada', { nota: 100 }))).toBeVisible()
    await page.getByRole('link', { name: t('trilha.proxima') }).click()
    await expect(page.getByRole('heading', { level: 1, name: 'Present Simple' })).toBeVisible()
  })
})

test.describe('Escrita corrigida', () => {
  test('envia o texto e mostra nota, comentário e correções', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/escrita')
    await expect(page.getByRole('heading', { level: 1, name: t('escrita.titulo') })).toBeVisible()
    await expect(page.getByText('Write about your last weekend.')).toBeVisible()
    await semViolacoesGraves(page, 'escrita')

    const texto = 'Last weekend I go to the beach with my family. We swam in the sea, ate fish and played volleyball. In the evening we watched a film at home and I slept early because I was very tired after the day.'
    await page.getByLabel(t('escrita.suaResposta')).fill(texto)
    const enviar = api.waitFor('POST', '/escrita')
    await page.getByRole('button', { name: t('escrita.corrigir') }).click()
    expect((await enviar).postDataJSON()).toEqual({ tarefa_id: 3, texto })

    await expect(page.getByText('I went to the beach').first()).toBeVisible()
    await expect(page.getByText('Good text. Check the past tense.').first()).toBeVisible()
    await semViolacoesGraves(page, 'escrita corrigida')
  })
})

test.describe('Depoimentos', () => {
  test('página Sobre é pública e mostra os depoimentos aprovados', async ({ page, api }) => {
    const publicos = api.waitFor('GET', '/depoimentos')
    await open(page, '/sobre')
    await publicos
    await expect(page.getByRole('heading', { level: 1, name: t('sobre.titulo') })).toBeVisible()
    await expect(page.getByText('A trilha e os flashcards me ajudaram muito')).toBeVisible()
    await expect(page.getByText('Ana L.')).toBeVisible()
    await semViolacoesGraves(page, 'sobre')
  })

  test('aluno envia o depoimento pelo perfil e ele fica pendente', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/profile')
    const texto = 'Estudo um pouco todo dia e já entendo séries sem legenda.'
    await page.getByLabel(t('depoimento.texto')).fill(texto)
    const salvar = api.waitFor('POST', '/depoimentos/meu')
    await page.getByRole('button', { name: t('depoimento.enviar') }).click()
    expect((await salvar).postDataJSON()).toEqual({ texto, nota: 5 })
    await expect(page.getByText(t('depoimento.status.pendente'))).toBeVisible()
  })

  test('admin aprova um depoimento', async ({ page, api }) => {
    api.asUser(makeAdmin()).withPreferencias()
    await open(page, '/admin?tab=depoimentos')
    await expect(page.getByText('Gostei muito das lições curtas da trilha.')).toBeVisible()
    await semViolacoesGraves(page, 'moderação de depoimentos')
    const moderar = api.waitFor('POST', '/admin/depoimentos/4/moderar')
    await page.getByRole('button', { name: t('admin.depoimentos.aprovar') }).click()
    expect((await moderar).postDataJSON()).toEqual({ status: 'aprovado' })
  })
})

test.describe('Preferências novas', () => {
  test('erros viram flashcards é salvo e as notificações avisam quando não estão configuradas', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/preferencias')
    await expect(page.getByText(t('push.naoConfigurado'))).toBeVisible()

    const chave = page.getByRole('switch', { name: t('erros.titulo') })
    await expect(chave).toBeChecked()
    await chave.uncheck()
    const salvar = api.waitFor('POST', '/preferencias')
    await page.getByRole('button', { name: t('preferencias.salvar') }).click()
    expect((await salvar).postDataJSON()).toMatchObject({ erros_viram_flashcards: false })
  })
})

test.describe('Revisão sem internet', () => {
  test('avaliações feitas offline ficam guardadas e são enviadas quando a conexão volta', async ({ page, api, context }) => {
    api.asUser(makeUser()).withPreferencias().withFlashcards(makeFlashcards(2))
    await open(page, '/flashcards/revisao')
    await expect(page.getByText(t('revisao.faltam', { n: 2 }))).toBeVisible()

    await context.setOffline(true)
    await page.getByRole('button', { pressed: false }).filter({ hasText: 'apple' }).click()
    await page.getByRole('button', { name: t('flashcardStudy.rateGood') }).click()
    await expect(page.getByText(t('offline.aviso'))).toBeVisible()
    await expect(page.getByText(t('revisao.faltam', { n: 1 }))).toBeVisible()
    expect(api.calls('POST', '/flashcards/1/revisao')).toHaveLength(0)

    const enviada = api.waitFor('POST', '/flashcards/1/revisao')
    await context.setOffline(false)
    expect((await enviada).postDataJSON()).toEqual({ nota: 'bom' })
    await expect(page.getByText(t('offline.enviadas', 1))).toBeVisible()
  })
})
