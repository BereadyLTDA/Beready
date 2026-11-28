import { makeUser } from './support/data'
import { expect, open, test } from './support/fixtures'
import { t } from './support/i18n'

test.describe('Nivelamento', () => {
  test('dashboard convida quem ainda não fez o teste e mostra o nível declarado', async ({ page, api }) => {
    api.asUser(makeUser({ nivel_cefr: 'A2', nivel_origem: 'autodeclarado' }))
    await open(page, '/dashboard')

    await expect(page.getByRole('heading', { name: t('nivelamento.convite') })).toBeVisible()
    await expect(page.getByText(t('nivelamento.conviteDeclarado', { nivel: `A2 · ${t('nivelamento.niveis.A2.nome')}` }))).toBeVisible()
    await page.getByRole('link', { name: t('nivelamento.comecar') }).click()
    await expect(page).toHaveURL(/\/nivelamento$/)
  })

  test('quem já fez vê o nível e a evolução no lugar do convite', async ({ page, api }) => {
    api.asUser(makeUser()).withNivelamentoFeito()
    await open(page, '/dashboard')

    await expect(page.getByText(t('dashboard.flashcardsCount'))).toBeVisible()
    await expect(page.getByRole('heading', { name: t('nivelamento.convite') })).toHaveCount(0)
    const card = page.locator('.dashboard__nivel')
    await expect(card.getByText(`B1 · ${t('nivelamento.niveis.B1.nome')}`)).toBeVisible()
    await expect(card.getByText(t('nivelamento.origemTeste', { data: '20/11/2026' }))).toBeVisible()
    await expect(card.getByText(`${t('nivelamento.historico')}:`)).toBeVisible()
  })

  test('escolhe o modo, volta uma questão e mostra o nível no fim', async ({ page, api }) => {
    api.asUser(makeUser())
    await open(page, '/nivelamento')

    // Rápido vem marcado; escolhe o completo
    await expect(page.getByRole('button', { name: new RegExp(t('nivelamento.modos.rapido.nome')) })).toHaveAttribute('aria-pressed', 'true')
    await page.getByRole('button', { name: new RegExp(t('nivelamento.modos.completo.nome')) }).click()
    const inicio = api.waitFor('POST', '/nivelamento/iniciar')
    await page.getByRole('button', { name: t('nivelamento.comecar') }).click()
    expect((await inicio).postDataJSON()).toEqual({ modo: 'completo' })

    // Na primeira questão não dá para voltar
    await expect(page.getByText('Question 1: She ___ a teacher.')).toBeVisible()
    await expect(page.getByRole('button', { name: t('nivelamento.voltar') })).toBeDisabled()

    // Responde errado e volta: a alternativa marcada aparece destacada e dá para trocar
    await page.getByRole('button', { name: 'are', exact: true }).click()
    await expect(page.getByText('Question 2: She ___ a teacher.')).toBeVisible()
    await expect(page.getByText(t('nivelamento.respostaRegistrada'))).toBeVisible()
    await page.getByRole('button', { name: t('nivelamento.voltar') }).click()
    await expect(page.getByText('Question 1: She ___ a teacher.')).toBeVisible()
    await expect(page.getByText(t('nivelamento.voltou', { atual: 1 }))).toBeVisible()
    await expect(page.getByRole('button', { name: 'are', exact: true })).toHaveAttribute('aria-pressed', 'true')

    // A primeira alternativa é a certa no mock
    for (const n of [1, 2, 3]) {
      await expect(page.getByText(`Question ${n}: She ___ a teacher.`)).toBeVisible()
      const resposta = api.waitFor('POST', '/nivelamento/1/responder')
      await page.getByRole('button', { name: 'is', exact: true }).click()
      expect((await resposta).postDataJSON()).toEqual({ alternativa: 0 })
    }

    await expect(page.getByText(t('nivelamento.seuNivel'), { exact: true })).toBeVisible()
    await expect(page.getByText('B2', { exact: true })).toBeVisible()
    await expect(page.getByText(t('nivelamento.niveis.B2.nome'))).toBeVisible()
  })

  test('resultado anterior aparece direto, com a evolução e a data para refazer', async ({ page, api }) => {
    api.asUser(makeUser()).withNivelamentoFeito()
    await open(page, '/nivelamento')

    await expect(page.getByText(t('nivelamento.seuNivel'), { exact: true })).toBeVisible()
    await expect(page.getByRole('heading', { name: t('nivelamento.historico') })).toBeVisible()
    await expect(page.getByRole('button', { name: t('nivelamento.comecar') })).toHaveCount(0)
  })

  test('cadastro oferece os níveis de A1 a C2', async ({ page, api }) => {
    api.asAnonymous()
    await open(page, '/register')

    const select = page.getByLabel(t('profile.nivelIngles'))
    for (const nivel of ['A1', 'A2', 'B1', 'B2', 'C1', 'C2']) {
      await expect(select.locator('option', { hasText: `${nivel} · ${t(`nivelamento.niveis.${nivel}.nome`)}` })).toHaveCount(1)
    }
  })
})
