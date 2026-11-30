/**
 * Compara a resposta do aluno (digitada ou reconhecida pela voz) com a esperada, sem considerar
 * maiúsculas, acentos, pontuação e espaços extras. Contrações comuns do inglês valem as duas
 * formas ("I'm" = "I am").
 *  - certo: igual depois de normalizar;
 *  - quase: no máximo um erro a cada 5 letras (digitação ou reconhecimento de voz);
 *  - errado: o resto.
 */
export type ResultadoResposta = 'certo' | 'quase' | 'errado'

const CONTRACOES: Record<string, string> = {
  "i'm": 'i am',
  "you're": 'you are',
  "we're": 'we are',
  "they're": 'they are',
  "he's": 'he is',
  "she's": 'she is',
  "it's": 'it is',
  "that's": 'that is',
  "there's": 'there is',
  "isn't": 'is not',
  "aren't": 'are not',
  "wasn't": 'was not',
  "weren't": 'were not',
  "don't": 'do not',
  "doesn't": 'does not',
  "didn't": 'did not',
  "can't": 'cannot',
  "won't": 'will not',
  "i'll": 'i will',
  "you'll": 'you will',
  "i've": 'i have',
  "i'd": 'i would',
}

export const normalizarResposta = (texto: string): string =>
  texto
    .toLowerCase()
    .normalize('NFD')
    .replace(/\p{Mn}/gu, '')
    .replace(/[’`´]/g, "'")
    .split(/\s+/)
    .map((p) => CONTRACOES[p.replace(/[^\p{L}\p{N}']/gu, '')] ?? p)
    .join(' ')
    .replace(/[^\p{L}\p{N}\s]/gu, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const distancia = (a: string, b: string): number => {
  const linha = Array.from({ length: b.length + 1 }, (_, j) => j)
  for (let i = 1; i <= a.length; i++) {
    let anterior = linha[0]!
    linha[0] = i
    for (let j = 1; j <= b.length; j++) {
      const atual = linha[j]!
      linha[j] = Math.min(linha[j]! + 1, linha[j - 1]! + 1, anterior + (a[i - 1] === b[j - 1] ? 0 : 1))
      anterior = atual
    }
  }
  return linha[b.length]!
}

/** A resposta esperada é o começo do verso: cards de "erros para revisar" trazem a explicação depois de uma linha em branco */
export const respostaDoVerso = (verso: string): string => verso.split(/\n\s*\n/)[0]?.trim() ?? verso.trim()

export const compararResposta = (dada: string, esperada: string): ResultadoResposta => {
  const a = normalizarResposta(dada)
  const b = normalizarResposta(esperada)
  if (!a) return 'errado'
  if (a === b) return 'certo'
  const tolerancia = Math.floor(b.length / 5)
  return tolerancia > 0 && distancia(a, b) <= tolerancia ? 'quase' : 'errado'
}
