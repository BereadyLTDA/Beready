<?php

namespace App\Contracts;

/**
 * Provedor de geração de texto por IA. A implementação de produção é o ClaudeGeradorTexto;
 * os testes usam um fake (mockService).
 *
 * Falhas do provedor chegam como \App\Exceptions\GeracaoException.
 */
interface GeradorTextoInterface
{
    public const TIPOS_FRASE = ['alternativa', 'sinonimo', 'exemplo', 'relacionada'];

    public const NIVEIS = ['iniciante', 'intermediario', 'avancado'];

    /**
     * Traduz um texto.
     *
     * @param  string|null  $contexto  onde o texto aparece (ajuda a escolher o sentido certo)
     * @param  string|null  $nivelAluno  nível do CEFR do aluno (A1 a C2), para ajustar vocabulário e estruturas
     * @return array{texto_traduzido: string, traducoes_alternativas: list<string>, pontuacao_confianca: float}
     *                                                                                                          pontuacao_confianca é a autoavaliação do modelo, de 0 a 1
     */
    public function traduzir(string $texto, string $idiomaOrigem, string $idiomaDestino, ?string $contexto, ?string $nivelAluno = null): array;

    /**
     * Gera frases no mesmo idioma do texto, com sentido parecido, para praticar variações.
     *
     * @param  string|null  $nivelAluno  nível do CEFR do aluno (A1 a C2): a maioria das frases fica nele
     * @return list<array{frase_semelhante: string, tipo_frase: string, nivel_dificuldade: string, pontuacao_semelhante: float}>
     *                                                                                                                           tipo_frase em TIPOS_FRASE, nivel_dificuldade em NIVEIS, pontuacao_semelhante de 0 a 1
     */
    public function frasesSemelhantes(string $texto, string $idioma, int $quantidade, ?string $contexto, ?string $nivelAluno = null): array;

    /** Critérios do CEFR usados para avaliar escrita e fala (nota de 0 a 5 cada) */
    public const CRITERIOS = ['gramatica', 'vocabulario', 'coerencia', 'adequacao'];

    /**
     * Avalia uma produção do aluno em inglês (texto escrito ou transcrição de uma resposta falada)
     * pelos critérios do CEFR, para o teste de nivelamento.
     *
     * @param  string  $habilidade  escrita ou fala
     * @param  string  $enunciado  a tarefa ou pergunta que o aluno respondeu
     * @param  string  $nivelAlvo  nível (A1 a C2) da tarefa
     * @param  string  $idiomaFeedback  idioma do feedback (ex.: pt-BR), o do aluno
     * @return array{nivel: string, criterios: array{gramatica: int, vocabulario: int, coerencia: int, adequacao: int}, feedback: string, correcoes: list<array{trecho: string, sugestao: string, explicacao: string}>}
     *                                                                                                                                                                                                                  nivel de A1 a C2, critérios de 0 a 5, feedback curto (até 2 frases) e até 5 correções (trecho do aluno, como fica certo e por quê)
     */
    public function avaliarProducao(string $habilidade, string $enunciado, string $resposta, string $nivelAlvo, string $idiomaFeedback): array;
}
