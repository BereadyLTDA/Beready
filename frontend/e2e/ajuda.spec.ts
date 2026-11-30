import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'
import { makeUser } from './support/data'
import { expect, open, test } from './support/fixtures'
import { t } from './support/i18n'

const semViolacoesGraves = async (page: Page, tela: string) => {
  await page.waitForTimeout(300)
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('.ui-toasts').analyze()
  const graves = violations.filter((v) => v.impact === 'critical' || v.impact === 'serious').map((v) => ({ regra: v.id, alvos: v.nodes.map((n) => n.target.join(' ')) }))
  expect(graves, `${tela}: violações graves de acessibilidade`).toEqual([])
}

/** Liga a abertura automática dos tutoriais (o fixture desliga para os outros testes) */
const comTutoriais = (page: Page) => page.addInitScript(() => localStorage.removeItem('beready:sem-tutorial'))

test.describe('Tutorial de cada tela', () => {
  test('abre sozinho na primeira visita, anda pelos passos e fica salvo como visto', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await comTutoriais(page)
    await open(page, '/dashboard')

    const balao = page.getByRole('dialog', { name: t('tutorial.telas.dashboard.1.titulo') })
    await expect(balao).toBeVisible()
    await expect(balao).toContainText(t('tutorial.telas.dashboard.1.texto'))
    // O foco vai para o título do passo
    await expect(balao.getByRole('heading', { name: t('tutorial.telas.dashboard.1.titulo') })).toBeFocused()
    await semViolacoesGraves(page, 'tutorial do dashboard')

    await balao.getByRole('button', { name: t('tutorial.ui.proximo') }).click()
    const passo2 = page.getByRole('dialog')
    await expect(passo2.getByRole('heading', { level: 2 })).not.toHaveText(t('tutorial.telas.dashboard.1.titulo'))
    await passo2.getByRole('button', { name: t('tutorial.ui.anterior') }).click()
    await expect(page.getByRole('dialog', { name: t('tutorial.telas.dashboard.1.titulo') })).toBeVisible()

    // Pular conta como visto e é salvo na conta
    const salvo = api.waitFor('POST', '/preferencias/tutoriais')
    await page.getByRole('button', { name: t('tutorial.ui.pular') }).click()
    expect((await salvo).postDataJSON()).toEqual({ tela: 'dashboard' })
    await expect(page.getByRole('dialog')).toHaveCount(0)

    // Na próxima visita não abre sozinho; o "?" abre quando o aluno quiser, e Esc fecha
    await open(page, '/dashboard')
    await page.waitForTimeout(1200)
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await page.getByRole('button', { name: t('tutorial.ui.botao') }).click()
    await expect(page.getByRole('dialog', { name: t('tutorial.telas.dashboard.1.titulo') })).toBeVisible()
    await page.keyboard.press('Escape')
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect(page.getByRole('button', { name: t('tutorial.ui.botao') })).toBeFocused()
  })

  test('preferências mostram os tutoriais de novo', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias()
    await open(page, '/preferencias')

    const rever = api.waitFor('DELETE', '/preferencias/tutoriais')
    await page.getByRole('button', { name: t('tutorial.rever') }).click()
    await rever
    await expect(page.getByText(t('tutorial.revistos'))).toBeVisible()
  })
})

test.describe('Ajuda (FAQ)', () => {
  test('menu leva à ajuda e a busca filtra as perguntas', async ({ page, api }) => {
    api.asUser(makeUser())
    await open(page, '/dashboard')
    await page.getByRole('navigation').getByRole('link', { name: t('menuAjuda') }).first().click()
    await expect(page.getByRole('heading', { level: 1, name: t('faq.titulo') })).toBeVisible()
    await expect(page.getByRole('heading', { name: t('faq.categorias.nivelamento') })).toBeVisible()

    const busca = page.getByRole('searchbox', { name: t('faq.busca') })
    await busca.fill('certificado')
    await expect(page.getByText(t('faq.perguntas.certificado.pergunta'))).toBeVisible()
    // Com busca, as encontradas abrem e a resposta aparece
    await expect(page.getByText(t('faq.perguntas.certificado.resposta'))).toBeVisible()
    await expect(page.getByText(t('faq.perguntas.plano.pergunta'))).toHaveCount(0)
    await semViolacoesGraves(page, 'ajuda')

    await busca.fill('xyzabc')
    await expect(page.getByText(t('faq.semResultado', { termo: 'xyzabc' })).first()).toBeVisible()
  })
})

test.describe('Certificados', () => {
  test('qualquer pessoa confere o certificado pelo link, sem login', async ({ page, api }) => {
    api.asAnonymous()
    await open(page, '/certificados/br-7kq2-m9xa')

    await expect(page.getByText(t('certificado.valido'))).toBeVisible()
    const certificado = page.getByRole('article', { name: t('certificado.tipos.nivelamento') })
    await expect(certificado).toContainText('Maria Silva')
    await expect(certificado).toContainText('BR-7KQ2-M9XA')
    await expect(certificado).toContainText(`${t('nivelamento.habilidades.leitura')}: B2`)
    await expect(page.getByRole('button', { name: t('certificado.baixar') })).toBeVisible()
    await semViolacoesGraves(page, 'certificado')

    await open(page, '/certificados/BR-0000-0000')
    await expect(page.getByRole('heading', { name: t('certificado.invalido') })).toBeVisible()
  })

  test('perfil lista os certificados e o resultado do nivelamento leva ao certificado', async ({ page, api }) => {
    api.asUser(makeUser()).withNivelamentoFeito()
    await open(page, '/profile')

    const lista = page.locator('.user-profile__certificados')
    await expect(lista).toContainText('BR-7KQ2-M9XA')
    await lista.getByRole('link', { name: t('certificado.ver') }).click()
    await expect(page).toHaveURL(/\/certificados\/BR-7KQ2-M9XA$/)

    await open(page, '/nivelamento')
    await page.getByRole('link', { name: t('certificado.ver') }).click()
    await expect(page).toHaveURL(/\/certificados\/BR-7KQ2-M9XA$/)
  })
})
