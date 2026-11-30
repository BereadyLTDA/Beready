import { describe, expect, it } from 'vitest'
import { compararResposta, normalizarResposta, respostaDoVerso } from './compararResposta'

describe('compararResposta', () => {
  it('ignora maiúsculas, acentos, pontuação e espaços', () => {
    expect(compararResposta('  hello,   WORLD! ', 'Hello world.')).toBe('certo')
    expect(compararResposta('cafe', 'Café')).toBe('certo')
  })

  it('aceita a contração e a forma longa', () => {
    expect(compararResposta("I'm tired", 'I am tired')).toBe('certo')
    expect(compararResposta('she does not like it', "She doesn’t like it")).toBe('certo')
  })

  it('um erro pequeno de digitação ou da voz é "quase"', () => {
    expect(compararResposta('I am tird', 'I am tired')).toBe('quase')
    expect(compararResposta('beautful', 'beautiful')).toBe('quase')
  })

  it('palavra curta errada e resposta vazia são "errado"', () => {
    expect(compararResposta('cat', 'dog')).toBe('errado')
    expect(compararResposta('is', 'am')).toBe('errado')
    expect(compararResposta('   ', 'hello')).toBe('errado')
  })

  it('normaliza para comparar', () => {
    expect(normalizarResposta("It's  Ok!")).toBe('it is ok')
  })

  it('a resposta esperada é o começo do verso, sem a explicação', () => {
    expect(respostaDoVerso('is\n\nWe use is with he, she and it.')).toBe('is')
    expect(respostaDoVerso('apple')).toBe('apple')
  })
})
