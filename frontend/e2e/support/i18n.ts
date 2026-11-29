import ptBR from '../../src/locales/pt-BR'

/**
 * Textos em pt-BR lidos do próprio arquivo de mensagens do app, para os seletores
 * (getByRole/getByLabel/getByText) acompanharem mudanças de texto sem quebrar.
 *
 * Suporta a interpolação usada no app: `{nome}` e literais `{'@'}`, e o plural do vue-i18n
 * ("zero | um | {n} vários") passando um número: t('chave', 3).
 */
export const t = (key: string, parametros: Record<string, string | number> | number = {}): string => {
  const plural = typeof parametros === 'number' ? parametros : null
  const params = plural === null ? (parametros as Record<string, string | number>) : { n: plural, count: plural }
  const value = key.split('.').reduce<unknown>((node, part) => {
    if (node && typeof node === 'object' && part in node) {
      return (node as Record<string, unknown>)[part]
    }
    return undefined
  }, ptBR)

  if (typeof value !== 'string') {
    throw new Error(`Chave i18n inexistente em pt-BR: ${key}`)
  }

  // Plural com 3 formas (como o vue-i18n): 0, 1 e o resto
  const formas = value.split('|').map((f) => f.trim())
  const texto = plural !== null && formas.length > 1 ? (formas[Math.min(plural, formas.length - 1)] ?? value) : value

  return texto.replace(/\{\s*(?:'([^']*)'|(\w+))\s*\}/g, (match, literal: string | undefined, name: string | undefined) => {
    if (literal !== undefined) return literal
    if (name !== undefined && name in params) return String(params[name])
    return match
  })
}

/** Escapa um texto para uso dentro de RegExp. */
export const escapeRegExp = (text: string): string => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/** RegExp que casa o texto traduzido em qualquer parte (ignora o restante do nome acessível). */
export const tx = (key: string, params: Record<string, string | number> = {}): RegExp =>
  new RegExp(escapeRegExp(t(key, params)))
