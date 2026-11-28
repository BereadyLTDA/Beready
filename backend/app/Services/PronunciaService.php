<?php

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Models\FraseSemelhante;
use App\Models\Prompt;
use App\Models\PronunciaTentativa;
use App\Models\Traducao;
use App\Models\User;
use App\Support\NivelCefr;

/**
 * Exercício "Repita a frase": escolhe frases em inglês do próprio aluno e dá a nota comparando a
 * frase esperada com o que o reconhecimento de voz do navegador entendeu.
 */
class PronunciaService
{
    public const MAX_CARACTERES = 300;

    /**
     * Usadas quando o aluno ainda não tem frases em inglês suficientes, por nível do CEFR.
     */
    private const FRASES_BASICAS = [
        'A1' => [
            'Nice to meet you.',
            'How are you today?',
            'My name is Anna.',
            'I like coffee.',
            'Where is the bathroom?',
            'See you tomorrow.',
            'Thank you very much.',
            'I live in a small city.',
        ],
        'A2' => [
            'Could you help me, please?',
            'I would like a cup of coffee.',
            'Where is the nearest station?',
            'Can you speak a little slower?',
            'I went to the beach last weekend.',
            'The weather is really nice today.',
            'What time does the store open?',
            'I am going to visit my family.',
        ],
        'B1' => [
            'I have been working here for two years.',
            'If it rains tomorrow, we will stay at home.',
            'What time does the meeting start this afternoon?',
            'I am learning English because I want to travel.',
            'She told me that she was feeling much better.',
            'Have you ever been to another country?',
            'I am not used to waking up so early.',
            'The book was written by a famous author.',
        ],
        'B2' => [
            'If I had known about the traffic, I would have left earlier.',
            'By the time we arrived, the movie had already started.',
            'I wish I had more time to practice every day.',
            'The meeting was called off because of the storm.',
            'She must have forgotten about our appointment.',
            'Despite the rain, thousands of people came to the concert.',
            'I am looking forward to hearing from you soon.',
            'He denied having taken the money from the drawer.',
        ],
        'C1' => [
            'Had I realized how important it was, I would have acted sooner.',
            'Not only did she finish the report, but she also presented it.',
            'It is high time we reconsidered our approach to this problem.',
            'The new policy is likely to draw widespread criticism.',
            'Given the circumstances, he handled the situation remarkably well.',
            'What really matters is how we respond to the challenge.',
            'Little did they know that the decision would change everything.',
            'She has a remarkable ability to explain complex ideas clearly.',
        ],
        'C2' => [
            'Were it not for her timely intervention, the project would have collapsed.',
            'The committee insisted that every proposal be reviewed independently.',
            'Far be it from me to question your judgment, but the figures do not add up.',
            'His argument, however persuasive at first glance, does not hold water.',
            'Be that as it may, we still need to reach a consensus by Friday.',
            'The nuances of the negotiation were lost on most of the observers.',
            'Try as he might, he could not shake off the feeling of unease.',
            'Her latest novel is nothing short of a masterpiece.',
        ],
    ];

    /**
     * Tamanho das frases (em palavras) que cabem no nível: [mínimo, máximo].
     */
    private const PALAVRAS_POR_NIVEL = [
        'A1' => [2, 7],
        'A2' => [3, 10],
        'B1' => [4, 13],
        'B2' => [5, 17],
        'C1' => [6, 21],
        'C2' => [6, 25],
    ];

    /**
     * Até $limite frases em inglês: prompts em inglês, frases semelhantes deles e traduções para o
     * inglês, do tamanho que cabe no nível do aluno. Completa com frases básicas do nível dele (B1
     * quando ele não tem nível).
     *
     * @return list<array{texto: string, origem: string}>
     */
    public function frasesParaPraticar(int $usuarioId, int $limite = 10): array
    {
        $limite = max(1, min(30, $limite));
        $nivel = User::whereKey($usuarioId)->value('nivel_cefr');
        $nivel = NivelCefr::valido($nivel) ? (string) $nivel : 'B1';
        [$minPalavras, $maxPalavras] = self::PALAVRAS_POR_NIVEL[$nivel];

        $promptsEmIngles = Prompt::where('usuario_id', $usuarioId)
            ->where('idioma_original', 'ilike', 'en%');

        $candidatas = [];
        foreach ((clone $promptsEmIngles)->pluck('texto_original') as $texto) {
            $candidatas[] = ['texto' => (string) $texto, 'origem' => 'prompt'];
        }
        $frases = FraseSemelhante::whereIn('prompt_id', (clone $promptsEmIngles)->select('id'))->pluck('frase_semelhante');
        foreach ($frases as $texto) {
            $candidatas[] = ['texto' => (string) $texto, 'origem' => 'frase'];
        }
        $traducoes = Traducao::whereIn('prompt_id', Prompt::where('usuario_id', $usuarioId)->select('id'))
            ->where('idioma_destino', 'ilike', 'en%')
            ->pluck('texto_traduzido');
        foreach ($traducoes as $texto) {
            $candidatas[] = ['texto' => (string) $texto, 'origem' => 'traducao'];
        }

        // Frases do tamanho do nível (curtas o bastante para repetir de uma vez), sem repetidas
        $vistas = [];
        $escolhidas = [];
        shuffle($candidatas);
        foreach ($candidatas as $c) {
            $texto = trim($c['texto']);
            $chave = $this->normalizar($texto);
            $palavras = $chave === '' ? 0 : count(explode(' ', $chave));
            if ($palavras < $minPalavras || $palavras > $maxPalavras || isset($vistas[$chave])) {
                continue;
            }
            $vistas[$chave] = true;
            $escolhidas[] = ['texto' => $texto, 'origem' => $c['origem']];
        }

        $basicas = self::FRASES_BASICAS[$nivel];
        shuffle($basicas);
        foreach ($basicas as $texto) {
            if (count($escolhidas) >= $limite) {
                break;
            }
            if (! isset($vistas[$this->normalizar($texto)])) {
                $escolhidas[] = ['texto' => $texto, 'origem' => 'basica'];
            }
        }

        return array_slice($escolhidas, 0, $limite);
    }

    /**
     * Nota de 0 a 100 pela maior sequência comum de palavras (LCS), com as palavras esperadas
     * que não apareceram. Palavras a mais também baixam a nota.
     *
     * @return array{nota: int, faltando: list<string>}
     */
    public function avaliar(string $frase, string $reconhecido): array
    {
        $esperadas = $this->palavras($frase);
        $ditas = $this->palavras($reconhecido);
        $n = count($esperadas);
        $m = count($ditas);

        if ($n === 0 || $m === 0) {
            return ['nota' => 0, 'faltando' => $esperadas];
        }

        // Tabela da LCS por palavras
        $t = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $t[$i][$j] = $esperadas[$i] === $ditas[$j]
                    ? $t[$i + 1][$j + 1] + 1
                    : max($t[$i + 1][$j], $t[$i][$j + 1]);
            }
        }

        // Percorre a tabela para saber quais palavras esperadas foram ditas
        $faltando = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($esperadas[$i] === $ditas[$j]) {
                $i++;
                $j++;
            } elseif ($t[$i + 1][$j] >= $t[$i][$j + 1]) {
                $faltando[] = $esperadas[$i];
                $i++;
            } else {
                $j++;
            }
        }
        for (; $i < $n; $i++) {
            $faltando[] = $esperadas[$i];
        }

        $nota = (int) round(2 * $t[0][0] / ($n + $m) * 100);

        return ['nota' => max(0, min(100, $nota)), 'faltando' => $faltando];
    }

    /**
     * @return array{tentativa: array<string, mixed>, nota: int, faltando: list<string>}
     */
    public function registrar(int $usuarioId, string $frase, string $reconhecido): array
    {
        $frase = trim($frase);
        $reconhecido = trim($reconhecido);
        $erros = [];
        if ($frase === '' || mb_strlen($frase) > self::MAX_CARACTERES) {
            $erros['frase'] = ['invalida' => 'Informe a frase (até '.self::MAX_CARACTERES.' caracteres)'];
        }
        if (mb_strlen($reconhecido) > self::MAX_CARACTERES) {
            $erros['reconhecido'] = ['longo' => 'Texto reconhecido longo demais'];
        }
        if ($erros) {
            throw new ValidationException('Dados inválidos para registrar a pronúncia', $erros);
        }

        $avaliacao = $this->avaliar($frase, $reconhecido);
        $tentativa = PronunciaTentativa::create([
            'usuario_id' => $usuarioId,
            'frase' => $frase,
            'reconhecido' => $reconhecido,
            'nota' => $avaliacao['nota'],
        ]);

        return ['tentativa' => $tentativa->toArray()] + $avaliacao;
    }

    /**
     * @return array{total: int, media: int, melhor: int, recentes: list<array<string, mixed>>}
     */
    public function resumo(int $usuarioId): array
    {
        $base = PronunciaTentativa::where('usuario_id', $usuarioId);

        return [
            'total' => (clone $base)->count(),
            'media' => (int) round((float) (clone $base)->avg('nota')),
            'melhor' => (int) (clone $base)->max('nota'),
            'recentes' => array_values((clone $base)->orderByDesc('criado_em')->orderByDesc('id')->limit(10)->get()->toArray()),
        ];
    }

    /**
     * @return list<string>
     */
    private function palavras(string $texto): array
    {
        $normal = $this->normalizar($texto);

        return $normal === '' ? [] : explode(' ', $normal);
    }

    /**
     * Minúsculas, sem pontuação (mantém o apóstrofo de "don't") e com espaços simples.
     */
    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(str_replace(['’', '‘'], "'", $texto));
        $texto = (string) preg_replace("/[^\p{L}\p{N}' ]+/u", ' ', $texto);

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }
}
