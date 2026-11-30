import { beforeEach, describe, expect, it, vi } from 'vitest'

// Ambiente "node" dos testes unitários: localStorage simples em memória
const dados = new Map<string, string>()
vi.stubGlobal('localStorage', {
  getItem: (k: string) => dados.get(k) ?? null,
  setItem: (k: string, v: string) => void dados.set(k, v),
  removeItem: (k: string) => void dados.delete(k),
})

const { enfileirar, enviarPendentes, filaGuardada, guardarFila, limparRevisaoOffline, pendentes, totalPendentes } = await import('./revisaoOffline')

const card = (id: number) => ({ id, frente: `f${id}`, verso: `v${id}` }) as never

describe('revisão offline', () => {
  beforeEach(() => limparRevisaoOffline())

  it('a fila guardada não repete os cards já avaliados sem conexão', () => {
    guardarFila([card(1), card(2)])
    enfileirar(1, 'bom')
    expect(filaGuardada().map((c) => c.id)).toEqual([2])
    expect(totalPendentes.value).toBe(1)
  })

  it('envia na ordem e para no primeiro erro de rede, guardando o resto', async () => {
    enfileirar(1, 'bom')
    enfileirar(2, 'errei')
    enfileirar(3, 'facil')
    const enviados: number[] = []
    const enviar = vi.fn(async (id: number) => {
      if (id === 2) throw Object.assign(new Error('Network Error'), { code: 'ERR_NETWORK' })
      enviados.push(id)
    })
    expect(await enviarPendentes(enviar)).toBe(1)
    expect(enviados).toEqual([1])
    expect(pendentes()).toEqual([
      { id: 2, nota: 'errei' },
      { id: 3, nota: 'facil' },
    ])
  })

  it('descarta o card que não existe mais (404) e segue', async () => {
    enfileirar(1, 'bom')
    enfileirar(2, 'bom')
    const enviar = vi.fn(async (id: number) => {
      if (id === 1) throw { response: { status: 404 } }
    })
    expect(await enviarPendentes(enviar)).toBe(1)
    expect(pendentes()).toEqual([])
    expect(totalPendentes.value).toBe(0)
  })

  it('sair da conta apaga a fila e as avaliações guardadas', () => {
    guardarFila([card(1)])
    enfileirar(1, 'bom')
    limparRevisaoOffline()
    expect(filaGuardada()).toEqual([])
    expect(pendentes()).toEqual([])
  })
})
