import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'
import { makeAdmin, makeUser } from './support/data'
import { expect, open, test } from './support/fixtures'
import { t } from './support/i18n'

/** Violações graves do axe na tela atual (as mesmas regras do a11y.spec) */
const semViolacoesGraves = async (page: Page, tela: string) => {
  await page.waitForTimeout(300)
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('.ui-toasts').analyze()
  const graves = violations.filter((v) => v.impact === 'critical' || v.impact === 'serious').map((v) => ({ regra: v.id, alvos: v.nodes.map((n) => n.target.join(' ')) }))
  expect(graves, `${tela}: violações graves de acessibilidade`).toEqual([])
}

/** Reconhecimento de voz falso: "entende" o texto de window.__fala (muda a cada item) */
const simularVoz = async (page: Page) => {
  await page.addInitScript(() => {
    const w = window as unknown as Record<string, unknown>
    w.__fala = ''
    class Reconhecedor {
      lang = ''
      interimResults = false
      maxAlternatives = 1
      onresult: ((e: unknown) => void) | null = null
      onerror: ((e: unknown) => void) | null = null
      onend: (() => void) | null = null
      start() {
        setTimeout(() => {
          this.onresult?.({ results: [[{ transcript: String(w.__fala) }]] })
          this.onend?.()
        }, 30)
      }
      stop() {
        this.onend?.()
      }
      abort() {}
    }
    w.SpeechRecognition = Reconhecedor
    w.webkitSpeechRecognition = Reconhecedor
  })
}

const responderGramatica = async (page: Page, vezes: number) => {
  for (let n = 0; n < vezes; n++) {
    await page.getByRole('button', { name: 'is', exact: true }).click()
  }
}

test.describe('Nivelamento', () => {
  test('dashboard convida quem ainda não fez o teste e mostra o nível declarado', async ({ page, api }) => {
    api.asUser(makeUser({ nivel_cefr: 'A2', nivel_origem: 'autodeclarado' }))
    await open(page, '/dashboard')

    await expect(page.getByRole('heading', { name: t('nivelamento.convite') })).toBeVisible()
    await expect(page.getByText(t('nivelamento.conviteDeclarado', { nivel: `A2 · ${t('nivelamento.niveis.A2.nome')}` }))).toBeVisible()
    await page.getByRole('link', { name: t('nivelamento.comecar') }).click()
    await expect(page).toHaveURL(/\/nivelamento$/)
  })

  test('fez o teste e depois declarou outro nível: o perfil mostra o teste e volta para o nível dele', async ({ page, api }) => {
    api.asUser(makeUser()).withPreferencias().withNivelamentoFeito()
    // Depois do teste (B1), o aluno trocou o nível no perfil para B2
    api.state.user = { ...api.state.user!, nivel_cefr: 'B2', nivel_origem: 'autodeclarado', nivel_ingles: 'intermediario' }
    await open(page, '/profile')

    const nivel = page.locator('.nivel-do-aluno')
    await expect(nivel.getByText(t('nivelamento.origemAutodeclarado'))).toBeVisible()
    await expect(nivel.getByText(t('nivelamento.ultimoTeste', { nivel: 'B1', data: '20/11/2026' }))).toBeVisible()
    // Já fez o teste: não convida a "fazer o teste para confirmar"
    await expect(nivel.getByText(t('nivelamento.convitePerfil'))).toHaveCount(0)

    const usar = api.waitFor('POST', '/nivelamento/usar-resultado')
    await nivel.getByRole('button', { name: t('nivelamento.usarResultado') }).click()
    await usar
    await expect(nivel.getByText(t('nivelamento.origemTeste', { data: '20/11/2026' }))).toBeVisible()
    await expect(nivel.getByText(`B1 · ${t('nivelamento.niveis.B1.nome')}`)).toBeVisible()
    await expect(nivel.getByRole('button', { name: t('nivelamento.usarResultado') })).toHaveCount(0)
  })

  test('quem já fez vê o nível, o nível por habilidade e a evolução', async ({ page, api }) => {
    api.asUser(makeUser()).withNivelamentoFeito()
    await open(page, '/dashboard')

    await expect(page.getByText(t('dashboard.flashcardsCount'))).toBeVisible()
    await expect(page.getByRole('heading', { name: t('nivelamento.convite') })).toHaveCount(0)
    const card = page.locator('.dashboard__nivel')
    await expect(card.getByText(`B1 · ${t('nivelamento.niveis.B1.nome')}`)).toBeVisible()
    await expect(card.getByText(t('nivelamento.origemTeste', { data: '20/11/2026' }))).toBeVisible()
    await expect(card.getByText(`${t('nivelamento.historico')}:`)).toBeVisible()
    const habilidades = card.getByRole('list', { name: t('nivelamento.porHabilidade') })
    await expect(habilidades.getByRole('listitem')).toHaveText([
      `${t('nivelamento.habilidades.gramatica')}B1`,
      `${t('nivelamento.habilidades.leitura')}B2`,
      `${t('nivelamento.habilidades.escrita')}B1`,
    ])
  })

  test('escolhe o modo, volta uma questão e mostra o nível no fim', async ({ page, api }) => {
    api.asUser(makeUser())
    await open(page, '/nivelamento')

    // Rápido vem marcado; escolhe o completo
    await expect(page.getByRole('button', { name: new RegExp(t('nivelamento.modos.rapido.nome')) })).toHaveAttribute('aria-pressed', 'true')
    await page.getByRole('button', { name: new RegExp(t('nivelamento.modos.completo.nome')) }).click()
    const inicio = api.waitFor('POST', '/nivelamento/iniciar')
    await page.getByRole('button', { name: t('nivelamento.comecar') }).click()
    expect((await inicio).postDataJSON()).toEqual({ modo: 'completo', habilidades: [] })

    // Na primeira questão não dá para voltar; o foco vai para o enunciado
    await expect(page.getByText('Question 1: She ___ a teacher.')).toBeFocused()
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

  test('"não sei" pula a questão e "trocar pergunta" pede o motivo, com limite de trocas', async ({ page, api }) => {
    api.asUser(makeUser())
    await open(page, '/nivelamento')
    await page.getByRole('button', { name: t('nivelamento.comecar') }).click()

    // Não sei: conta como resposta (pulada) e avisa
    const pulo = api.waitFor('POST', '/nivelamento/1/responder')
    await page.getByRole('button', { name: t('nivelamento.naoSei') }).click()
    expect((await pulo).postDataJSON()).toEqual({ pular: true })
    await expect(page.getByText(t('nivelamento.puladaRegistrada'))).toBeVisible()
    await expect(page.getByText('Question 2: She ___ a teacher.')).toBeFocused()

    // Voltar para a pulada: o "não sei" aparece marcado
    await page.getByRole('button', { name: t('nivelamento.voltar') }).click()
    await expect(page.getByRole('button', { name: t('nivelamento.naoSei') })).toHaveAttribute('aria-pressed', 'true')

    // Trocar: mostra quantas restam, pede o motivo e troca por outra questão
    await expect(page.getByText(t('nivelamento.trocasRestantes', 1))).toBeVisible()
    await page.getByRole('button', { name: t('nivelamento.trocar') }).click()
    await expect(page.getByRole('button', { name: t('nivelamento.motivos.nao_entendi') })).toBeFocused()
    await semViolacoesGraves(page, 'nivelamento: motivo da troca')
    const troca = api.waitFor('POST', '/nivelamento/1/trocar')
    await page.getByRole('button', { name: t('nivelamento.motivos.com_problema') }).click()
    expect((await troca).postDataJSON()).toEqual({ motivo: 'com_problema' })
    await expect(page.getByText('Question 1 (new): She ___ a teacher.')).toBeFocused()
    await expect(page.getByText(t('nivelamento.trocada'))).toBeVisible()
    await expect(page.getByText(t('nivelamento.trocasRestantes', 0))).toBeVisible()
    await expect(page.getByRole('button', { name: t('nivelamento.trocar') })).toBeDisabled()
  })

  test('com todas as habilidades: leitura, escrita e fala, e o nível por habilidade no fim', async ({ page, api }) => {
    api.asUser(makeUser())
    await simularVoz(page)
    await open(page, '/nivelamento')

    for (const h of ['leitura', 'escrita', 'fala'] as const) {
      await page.getByRole('checkbox', { name: new RegExp(t(`nivelamento.habilidades.${h}`)) }).check({ force: true })
    }
    // Gramática sempre entra (marcada e desabilitada)
    await expect(page.getByRole('checkbox', { name: new RegExp(t('nivelamento.habilidades.gramatica')) })).toBeDisabled()
    const inicio = api.waitFor('POST', '/nivelamento/iniciar')
    await page.getByRole('button', { name: t('nivelamento.comecar') }).click()
    expect((await inicio).postDataJSON()).toEqual({ modo: 'rapido', habilidades: ['leitura', 'escrita', 'fala'] })

    // Etapas visíveis, com a atual marcada
    const etapas = page.getByRole('list', { name: t('nivelamento.etapasTitulo') })
    await expect(etapas.getByRole('listitem')).toHaveCount(4)
    await expect(etapas.locator('[aria-current="step"]')).toContainText(t('nivelamento.habilidades.gramatica'))
    await responderGramatica(page, 3)

    // Leitura: texto e perguntas; "não sei" vira null
    await expect(page.getByRole('heading', { name: 'A Day at the Park' })).toBeFocused()
    await expect(page.getByText(t('nivelamento.etapaConcluida', { nome: t('nivelamento.habilidades.leitura') }))).toBeVisible()
    const enviarLeitura = page.getByRole('button', { name: t('nivelamento.enviarRespostas') })
    await expect(enviarLeitura).toBeDisabled()
    await page.getByRole('radio', { name: 'On Sundays' }).check()
    await page.getByRole('group', { name: /What does he play\?/ }).getByRole('radio', { name: t('nivelamento.naoSei') }).check()
    await semViolacoesGraves(page, 'nivelamento: leitura')
    const leitura = api.waitFor('POST', '/nivelamento/1/responder')
    await enviarLeitura.click()
    expect((await leitura).postDataJSON()).toEqual({ respostas: [0, null] })

    // Escrita: contagem de palavras e envio só dentro do limite
    await expect(page.getByText('Write about your favourite place in your city.')).toBeVisible()
    const enviarTexto = page.getByRole('button', { name: t('nivelamento.enviarTexto') })
    const campo = page.getByRole('textbox', { name: t('nivelamento.suaResposta') })
    await campo.fill('My favourite place is the park.')
    await expect(page.getByText(t('nivelamento.palavras', 6), { exact: false })).toBeVisible()
    await expect(enviarTexto).toBeDisabled()
    const texto = Array.from({ length: 9 }, () => 'I love the big green park.').join(' ')
    await campo.fill(texto)
    await expect(enviarTexto).toBeEnabled()
    await semViolacoesGraves(page, 'nivelamento: escrita')
    const escrita = api.waitFor('POST', '/nivelamento/1/responder')
    await enviarTexto.click()
    expect((await escrita).postDataJSON()).toEqual({ texto })

    // Fala: lê a frase em voz alta e depois responde a pergunta falando
    await expect(page.getByRole('heading', { name: t('nivelamento.falaLeitura') })).toBeFocused()
    await page.evaluate(() => ((window as unknown as Record<string, unknown>).__fala = 'I like to read books at night'))
    await page.getByRole('button', { name: t('nivelamento.falar') }).click()
    await expect(page.getByText('"I like to read books at night"')).toBeVisible()
    await semViolacoesGraves(page, 'nivelamento: fala')
    let fala = api.waitFor('POST', '/nivelamento/1/responder')
    await page.getByRole('button', { name: t('nivelamento.enviarFala') }).click()
    expect((await fala).postDataJSON()).toEqual({ reconhecido: 'I like to read books at night' })

    await expect(page.getByRole('heading', { name: t('nivelamento.falaPergunta') })).toBeVisible()
    await page.evaluate(() => ((window as unknown as Record<string, unknown>).__fala = 'I play football with my friends'))
    await page.getByRole('button', { name: t('nivelamento.falar') }).click()
    fala = api.waitFor('POST', '/nivelamento/1/responder')
    await page.getByRole('button', { name: t('nivelamento.enviarFala') }).click()
    expect((await fala).postDataJSON()).toEqual({ reconhecido: 'I play football with my friends' })

    // Resultado: nível geral, por habilidade e a avaliação da escrita e da fala
    await expect(page.getByRole('heading', { name: t('nivelamento.seuNivel') })).toBeFocused()
    const porHabilidade = page.locator('.resultado-nivelamento__habilidades')
    await expect(porHabilidade.getByRole('listitem')).toHaveCount(4)
    await expect(porHabilidade).toContainText(`${t('nivelamento.habilidades.escrita')}B2`)
    await expect(porHabilidade).toContainText(t('nivelamento.leituraAcertos', { acertos: 1, total: 2 }))
    await expect(page.getByText('Good use of linking words.')).toBeVisible()
    await expect(page.getByText(t('nivelamento.leituraEmVoz', { nota: 90 }))).toBeVisible()
    await expect(page.getByText(t('nivelamento.criterios.coerencia')).first()).toBeVisible()
    await semViolacoesGraves(page, 'nivelamento: resultado')
  })

  test('navegador sem reconhecimento de voz pula a etapa de fala', async ({ page, api }) => {
    api.asUser(makeUser())
    await page.addInitScript(() => {
      const w = window as unknown as Record<string, unknown>
      delete w.SpeechRecognition
      delete w.webkitSpeechRecognition
    })
    await open(page, '/nivelamento')

    await page.getByRole('checkbox', { name: new RegExp(t('nivelamento.habilidades.fala')) }).check({ force: true })
    await expect(page.getByText(t('nivelamento.falaSemReconhecimento'))).toBeVisible()
    await page.getByRole('button', { name: t('nivelamento.comecar') }).click()
    await responderGramatica(page, 3)

    await expect(page.getByText(t('nivelamento.semReconhecimento'))).toBeVisible()
    const pular = api.waitFor('POST', '/nivelamento/1/pular-etapa')
    await page.getByRole('button', { name: t('nivelamento.pularEtapa') }).click()
    await pular
    await expect(page.locator('.resultado-nivelamento__habilidades')).toContainText(t('nivelamento.falaPulada'))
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

  test('admin vê as questões mais trocadas', async ({ page, api }) => {
    api.asUser(makeAdmin())
    await open(page, '/admin?tab=nivelamento')

    await expect(page.getByRole('heading', { name: t('admin.trocadas.titulo') })).toBeVisible()
    const linha = page.getByRole('row').filter({ hasText: 'If I ___ rich, I would travel.' })
    await expect(linha).toContainText('B1')
    await expect(linha.getByRole('cell')).toHaveText(['7', 'B1', 'If I ___ rich, I would travel.', '4', '1', '3'])
    await semViolacoesGraves(page, 'admin: questões trocadas')
  })
})
