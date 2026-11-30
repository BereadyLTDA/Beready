<?php

namespace App\Support;

/**
 * Estimativa simples do nível CEFR de um texto em inglês, sem IA: usada quando a avaliação pela IA
 * não está disponível. Olha só para métricas de superfície (tamanho, variedade de vocabulário,
 * tamanho das frases, palavras longas e conectivos), então o resultado é marcado como estimado.
 */
class EstimativaTexto
{
    /** Conectivos de textos mais elaborados (a partir do B2) */
    private const CONECTIVOS_AVANCADOS = [
        'although', 'however', 'therefore', 'moreover', 'furthermore', 'whereas', 'nevertheless',
        'nonetheless', 'consequently', 'despite', 'whereby', 'thus', 'hence', 'unless', 'meanwhile',
        'otherwise', 'instead', 'besides', 'whether', 'overall',
    ];

    /** Conectivos básicos (A2/B1) */
    private const CONECTIVOS_BASICOS = ['because', 'but', 'so', 'then', 'also', 'when', 'if', 'or', 'after', 'before'];

    /**
     * @return array{nivel: string, criterios: null, feedback: null, correcoes: list<never>, estimado: true}
     */
    public static function estimar(string $texto, string $nivelAlvo): array
    {
        $palavras = self::palavras($texto);
        $total = count($palavras);
        $pontos = 0;

        if ($total >= 25) {
            $pontos++;
        }
        if ($total >= 60) {
            $pontos++;
        }
        // Variedade de vocabulário (palavras diferentes / total)
        if ($total > 0 && count(array_unique($palavras)) / $total >= 0.6) {
            $pontos++;
        }
        // Tamanho médio das frases
        $frases = array_filter(preg_split('/[.!?]+/u', $texto) ?: [], fn ($f) => trim($f) !== '');
        $media = $frases ? $total / count($frases) : 0;
        if ($media >= 10) {
            $pontos++;
        }
        if ($media >= 16) {
            $pontos++;
        }
        // Palavras longas (8 letras ou mais)
        if ($total > 0 && count(array_filter($palavras, fn ($p) => mb_strlen($p) >= 8)) / $total >= 0.12) {
            $pontos++;
        }
        if (array_intersect($palavras, self::CONECTIVOS_BASICOS)) {
            $pontos++;
        }
        $avancados = count(array_intersect($palavras, self::CONECTIVOS_AVANCADOS));
        if ($avancados >= 1) {
            $pontos++;
        }
        if ($avancados >= 3) {
            $pontos++;
        }

        // 0-1 A1, 2-3 A2, 4-5 B1, 6 B2, 7 C1, 8+ C2
        $indice = match (true) {
            $pontos <= 1 => 0,
            $pontos <= 3 => 1,
            $pontos <= 5 => 2,
            $pontos === 6 => 3,
            $pontos === 7 => 4,
            default => 5,
        };
        // Sem a IA, não passa de um nível acima do nível da tarefa
        $teto = NivelCefr::indice($nivelAlvo) + 1;

        return [
            'nivel' => NivelCefr::NIVEIS[min($indice, $teto, 5)],
            'criterios' => null,
            'feedback' => null,
            'correcoes' => [],
            'estimado' => true,
        ];
    }

    /**
     * @return list<string>
     */
    public static function palavras(string $texto): array
    {
        preg_match_all("/[\\p{L}']+/u", mb_strtolower($texto), $m);

        return $m[0];
    }
}
