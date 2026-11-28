<?php

namespace App\Support;

/**
 * Níveis do Quadro Europeu Comum de Referência (CEFR), de A1 a C2.
 *
 * O aluno tem um nível do CEFR (users.nivel_cefr): autodeclarado no cadastro ou no perfil, e
 * substituído pelo resultado do teste de nivelamento. O resto do app (dificuldade de flashcards,
 * quizzes e frases) usa a escala mais grossa de users.nivel_ingles, derivada daqui.
 */
final class NivelCefr
{
    public const NIVEIS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    public const ORIGEM_AUTODECLARADO = 'autodeclarado';

    public const ORIGEM_TESTE = 'teste';

    /** Nível do CEFR => dificuldade usada no resto do app (users.nivel_ingles, nivel_dificuldade) */
    public const PARA_NIVEL_INGLES = [
        'A1' => 'iniciante',
        'A2' => 'iniciante',
        'B1' => 'intermediario',
        'B2' => 'intermediario',
        'C1' => 'avancado',
        'C2' => 'avancado',
    ];

    /** Como o nível aparece no texto enviado à IA */
    private const DESCRICAO = [
        'A1' => 'A1 (iniciante: frases curtas, presente simples, vocabulário do dia a dia)',
        'A2' => 'A2 (básico: passado simples, frases do cotidiano, vocabulário frequente)',
        'B1' => 'B1 (intermediário: tempos verbais comuns, condicionais simples, vocabulário geral)',
        'B2' => 'B2 (intermediário superior: estruturas variadas, phrasal verbs, nuances de sentido)',
        'C1' => 'C1 (avançado: estruturas complexas, expressões idiomáticas, registro formal e informal)',
        'C2' => 'C2 (proficiente: linguagem nativa, nuances sutis, expressões raras)',
    ];

    public static function valido(mixed $nivel): bool
    {
        return is_string($nivel) && in_array($nivel, self::NIVEIS, true);
    }

    public static function paraNivelIngles(string $nivel): string
    {
        return self::PARA_NIVEL_INGLES[$nivel] ?? 'iniciante';
    }

    public static function descricao(string $nivel): string
    {
        return self::DESCRICAO[$nivel] ?? $nivel;
    }

    /**
     * Posição na escala (A1 = 0 ... C2 = 5); -1 se não for um nível.
     */
    public static function indice(?string $nivel): int
    {
        $i = array_search($nivel, self::NIVEIS, true);

        return $i === false ? -1 : (int) $i;
    }
}
