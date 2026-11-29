<?php

namespace App\Services;

use App\Contracts\GeradorTextoInterface;
use App\Exceptions\ValidationException;
use App\Models\NivelamentoItemFala;
use App\Models\NivelamentoTarefaEscrita;
use App\Models\NivelamentoTexto;
use App\Models\User;
use App\Support\EstimativaTexto;
use App\Support\NivelCefr;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Etapas de leitura, escrita e fala do teste de nivelamento, e a combinação das habilidades no
 * nível final. O estado de cada etapa fica em nivelamentos.etapas[etapa] (o NivelamentoService
 * guarda e decide a ordem); este serviço só sabe começar, responder e dar o nível de uma etapa.
 *
 * - Leitura: blocos de um texto com 3 perguntas. Acertar as 3 sobe um nível para o próximo bloco;
 *   1 ou nenhuma desce. O nível da etapa é o do último bloco (com 2 ou 3 acertos) ou o de baixo.
 * - Escrita: resposta de 40 a 120 palavras, avaliada pela IA pelos critérios do CEFR. Sem a IA,
 *   uma estimativa simples (EstimativaTexto), marcada como estimada.
 * - Fala: frases lidas em voz alta (nota pela comparação de palavras, como na pronúncia) e
 *   perguntas respondidas livremente (a transcrição é avaliada como a escrita).
 */
class NivelamentoHabilidadesService
{
    public const OPCIONAIS = ['leitura', 'escrita', 'fala'];

    /** Peso de cada habilidade no nível final; o das que não entraram é redistribuído */
    public const PESOS = ['gramatica' => 0.4, 'leitura' => 0.2, 'escrita' => 0.2, 'fala' => 0.2];

    public const MIN_PALAVRAS = 40;

    public const MAX_PALAVRAS = 120;

    /** Resposta falada livre com menos palavras que isso nem vai para a IA (fica em A1) */
    private const MIN_PALAVRAS_FALA = 3;

    public function __construct(
        private GeradorTextoInterface $ia,
        private PronunciaService $pronuncia,
    ) {}

    /**
     * Estado inicial de uma etapa, no nível de partida.
     *
     * @param  array<string, int>  $tamanho  quantidades do modo (leitura, escrita, fala_leitura, fala_pergunta)
     * @return array<string, mixed>
     */
    public function iniciarEtapa(string $etapa, string $nivel, array $tamanho): array
    {
        return match ($etapa) {
            'leitura' => [
                'nivel' => $nivel,
                'total' => $tamanho['leitura'],
                'blocos' => [],
                'atual' => $this->sortear(NivelamentoTexto::class, $nivel, []),
            ],
            'escrita' => [
                'nivel' => $nivel,
                'total' => $tamanho['escrita'],
                'tarefas' => [],
                'atual' => $this->sortear(NivelamentoTarefaEscrita::class, $nivel, []),
            ],
            'fala' => $this->iniciarFala($nivel, $tamanho),
            default => throw new \InvalidArgumentException("Etapa desconhecida: {$etapa}"),
        };
    }

    /**
     * Responde o item atual da etapa. Devolve o estado novo e se a etapa terminou.
     *
     * @param  array<string, mixed>  $estado
     * @param  array<string, mixed>  $dados
     * @return array{0: array<string, mixed>, 1: bool}
     */
    public function responder(string $etapa, array $estado, array $dados, int $usuarioId): array
    {
        return match ($etapa) {
            'leitura' => $this->responderLeitura($estado, $dados),
            'escrita' => $this->responderEscrita($estado, $dados, $usuarioId),
            'fala' => $this->responderFala($estado, $dados, $usuarioId),
            default => throw new \InvalidArgumentException("Etapa desconhecida: {$etapa}"),
        };
    }

    /**
     * Nível que a etapa concluída indica (null se não houve resposta).
     *
     * @param  array<string, mixed>  $estado
     */
    public function nivelDaEtapa(string $etapa, array $estado): ?string
    {
        if ($etapa === 'leitura') {
            $ultimo = end($estado['blocos']);
            if (! $ultimo) {
                return null;
            }
            $i = NivelCefr::indice($ultimo['nivel']);

            return NivelCefr::NIVEIS[$ultimo['acertos'] >= 2 ? $i : max(0, $i - 1)];
        }

        if ($etapa === 'escrita') {
            $indices = array_map(fn ($t) => NivelCefr::indice($t['avaliacao']['nivel']), $estado['tarefas']);

            return $indices ? NivelCefr::NIVEIS[self::arredondar(array_sum($indices) / count($indices))] : null;
        }

        if ($etapa === 'fala') {
            if (! empty($estado['pulada'])) {
                return null;
            }
            $leituras = array_values(array_filter($estado['itens'], fn ($i) => $i['tipo'] === NivelamentoItemFala::LEITURA));
            $perguntas = array_values(array_filter($estado['itens'], fn ($i) => $i['tipo'] === NivelamentoItemFala::PERGUNTA));
            $partes = [];
            if ($leituras) {
                // Ler em voz alta mostra a pronúncia no nível das frases: nota baixa desce o nível
                $media = array_sum(array_column($leituras, 'nota')) / count($leituras);
                $queda = $media >= 85 ? 0 : ($media >= 70 ? 1 : ($media >= 50 ? 2 : 3));
                $partes[] = max(0, NivelCefr::indice($estado['nivel']) - $queda);
            }
            if ($perguntas) {
                $indices = array_map(fn ($p) => NivelCefr::indice($p['avaliacao']['nivel']), $perguntas);
                $partes[] = array_sum($indices) / count($indices);
            }

            return $partes ? NivelCefr::NIVEIS[self::arredondar(array_sum($partes) / count($partes))] : null;
        }

        return null;
    }

    /**
     * Nível final: média ponderada das habilidades avaliadas (A1 = 0 ... C2 = 5), arredondada.
     *
     * @param  array<string, string|null>  $niveis  habilidade => nível (null = não avaliada)
     */
    public function combinar(array $niveis): string
    {
        $soma = 0.0;
        $pesos = 0.0;
        foreach ($niveis as $habilidade => $nivel) {
            if ($nivel === null || ! isset(self::PESOS[$habilidade])) {
                continue;
            }
            $soma += self::PESOS[$habilidade] * NivelCefr::indice($nivel);
            $pesos += self::PESOS[$habilidade];
        }

        return NivelCefr::NIVEIS[$pesos > 0 ? self::arredondar($soma / $pesos) : 0];
    }

    /**
     * O que o aluno vê da etapa atual (sem gabarito).
     *
     * @param  array<string, mixed>  $estado
     * @return array<string, mixed>|null
     */
    public function publico(string $etapa, array $estado): ?array
    {
        if ($etapa === 'leitura') {
            $texto = NivelamentoTexto::find((int) $estado['atual']);

            return $texto ? [
                'texto_id' => (int) $texto->getKey(),
                'titulo' => (string) $texto->getAttribute('titulo'),
                'texto' => (string) $texto->getAttribute('texto'),
                'perguntas' => array_map(fn ($p) => [
                    'enunciado' => (string) $p['enunciado'],
                    'alternativas' => array_values($p['alternativas']),
                ], (array) $texto->getAttribute('perguntas')),
                'bloco' => count($estado['blocos']) + 1,
                'blocos' => (int) $estado['total'],
            ] : null;
        }

        if ($etapa === 'escrita') {
            $tarefa = NivelamentoTarefaEscrita::find((int) $estado['atual']);

            return $tarefa ? [
                'tarefa_id' => (int) $tarefa->getKey(),
                'enunciado' => (string) $tarefa->getAttribute('enunciado'),
                'min_palavras' => self::MIN_PALAVRAS,
                'max_palavras' => self::MAX_PALAVRAS,
                'tarefa' => count($estado['tarefas']) + 1,
                'tarefas' => (int) $estado['total'],
            ] : null;
        }

        if ($etapa === 'fala') {
            $item = NivelamentoItemFala::find((int) ($estado['fila'][0] ?? 0));

            return $item ? [
                'item_id' => (int) $item->getKey(),
                'tipo' => (string) $item->getAttribute('tipo'),
                'texto' => (string) $item->getAttribute('texto'),
                'item' => count($estado['itens']) + 1,
                'itens' => count($estado['itens']) + count($estado['fila']),
            ] : null;
        }

        return null;
    }

    // ------------------------------------------------------------------------------------ etapas

    /**
     * @param  array<string, mixed>  $estado
     * @param  array<string, mixed>  $dados
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function responderLeitura(array $estado, array $dados): array
    {
        $texto = NivelamentoTexto::findOrFail((int) $estado['atual']);
        $perguntas = (array) $texto->getAttribute('perguntas');
        $respostas = $dados['respostas'] ?? null;
        if (! is_array($respostas) || count($respostas) !== count($perguntas)) {
            throw new ValidationException('Responda as perguntas do texto', [
                'respostas' => ['quantidade' => 'Envie uma resposta (ou null, "não sei") para cada pergunta'],
            ]);
        }

        $acertos = 0;
        $marcadas = [];
        foreach (array_values($respostas) as $i => $resposta) {
            if ($resposta === null) {
                $marcadas[] = null; // "não sei"

                continue;
            }
            if (! is_numeric($resposta) || (int) $resposta < 0 || (int) $resposta >= count($perguntas[$i]['alternativas'])) {
                throw new ValidationException('Alternativa inválida', ['respostas' => ['invalida' => 'Alternativa inválida na pergunta '.($i + 1)]]);
            }
            $marcadas[] = (int) $resposta;
            $acertos += (int) $resposta === (int) $perguntas[$i]['correta'] ? 1 : 0;
        }

        $nivel = (string) $estado['nivel'];
        $estado['blocos'][] = [
            'texto_id' => (int) $texto->getKey(),
            'nivel' => (string) $texto->getAttribute('nivel'),
            'respostas' => $marcadas,
            'acertos' => $acertos,
            'total' => count($perguntas),
        ];

        if (count($estado['blocos']) >= (int) $estado['total']) {
            return [$estado, true];
        }

        // Próximo bloco: 3 de 3 sobe, 1 ou menos desce
        $i = NivelCefr::indice($nivel);
        $i = $acertos >= count($perguntas) ? min(5, $i + 1) : ($acertos <= 1 ? max(0, $i - 1) : $i);
        $estado['nivel'] = NivelCefr::NIVEIS[$i];
        $estado['atual'] = $this->sortear(NivelamentoTexto::class, $estado['nivel'], array_column($estado['blocos'], 'texto_id'));

        return [$estado, false];
    }

    /**
     * @param  array<string, mixed>  $estado
     * @param  array<string, mixed>  $dados
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function responderEscrita(array $estado, array $dados, int $usuarioId): array
    {
        $texto = trim(is_string($dados['texto'] ?? null) ? $dados['texto'] : '');
        $palavras = count(EstimativaTexto::palavras($texto));
        if ($palavras < self::MIN_PALAVRAS || $palavras > self::MAX_PALAVRAS) {
            throw new ValidationException('Escreva entre '.self::MIN_PALAVRAS.' e '.self::MAX_PALAVRAS.' palavras', [
                'texto' => ['palavras' => "Seu texto tem {$palavras} palavras"],
            ]);
        }

        $tarefa = NivelamentoTarefaEscrita::findOrFail((int) $estado['atual']);
        $nivelTarefa = (string) $tarefa->getAttribute('nivel');
        $avaliacao = $this->avaliar('escrita', (string) $tarefa->getAttribute('enunciado'), $texto, $nivelTarefa, $usuarioId);

        $estado['tarefas'][] = [
            'tarefa_id' => (int) $tarefa->getKey(),
            'nivel' => $nivelTarefa,
            'texto' => $texto,
            'palavras' => $palavras,
            'avaliacao' => $avaliacao,
        ];

        if (count($estado['tarefas']) >= (int) $estado['total']) {
            return [$estado, true];
        }

        // A próxima tarefa é do nível que a anterior mostrou
        $estado['nivel'] = $avaliacao['nivel'];
        $estado['atual'] = $this->sortear(NivelamentoTarefaEscrita::class, $estado['nivel'], array_column($estado['tarefas'], 'tarefa_id'));

        return [$estado, false];
    }

    /**
     * @param  array<string, int>  $tamanho
     * @return array<string, mixed>
     */
    private function iniciarFala(string $nivel, array $tamanho): array
    {
        $fila = [];
        foreach ([NivelamentoItemFala::LEITURA => $tamanho['fala_leitura'], NivelamentoItemFala::PERGUNTA => $tamanho['fala_pergunta']] as $tipo => $quantidade) {
            for ($n = 0; $n < $quantidade; $n++) {
                $fila[] = $this->sortear(NivelamentoItemFala::class, $nivel, $fila, $tipo);
            }
        }

        return ['nivel' => $nivel, 'itens' => [], 'fila' => $fila, 'pulada' => false];
    }

    /**
     * @param  array<string, mixed>  $estado
     * @param  array<string, mixed>  $dados
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function responderFala(array $estado, array $dados, int $usuarioId): array
    {
        $reconhecido = trim(is_scalar($dados['reconhecido'] ?? null) ? (string) $dados['reconhecido'] : '');
        if (mb_strlen($reconhecido) > 2000) {
            throw new ValidationException('Resposta longa demais', ['reconhecido' => ['max' => 'Até 2000 caracteres']]);
        }

        $item = NivelamentoItemFala::findOrFail((int) array_shift($estado['fila']));
        $registro = [
            'item_id' => (int) $item->getKey(),
            'tipo' => (string) $item->getAttribute('tipo'),
            'nivel' => (string) $item->getAttribute('nivel'),
            'reconhecido' => $reconhecido,
        ];

        if ($registro['tipo'] === NivelamentoItemFala::LEITURA) {
            $registro['nota'] = $this->pronuncia->avaliar((string) $item->getAttribute('texto'), $reconhecido)['nota'];
        } elseif (count(EstimativaTexto::palavras($reconhecido)) < self::MIN_PALAVRAS_FALA) {
            // Quase nada reconhecido: não há o que avaliar
            $registro['avaliacao'] = ['nivel' => 'A1', 'criterios' => null, 'feedback' => null, 'estimado' => false, 'curta' => true];
        } else {
            $registro['avaliacao'] = $this->avaliar('fala', (string) $item->getAttribute('texto'), $reconhecido, $registro['nivel'], $usuarioId);
        }

        $estado['itens'][] = $registro;

        return [$estado, $estado['fila'] === []];
    }

    // ---------------------------------------------------------------------------------- apoio

    /**
     * Avaliação pela IA; se ela não estiver disponível, a estimativa simples (marcada).
     *
     * @return array<string, mixed>
     */
    private function avaliar(string $habilidade, string $enunciado, string $resposta, string $nivel, int $usuarioId): array
    {
        $idioma = (string) (User::whereKey($usuarioId)->value('idioma_preferido') ?: 'pt-BR');
        try {
            return $this->ia->avaliarProducao($habilidade, $enunciado, $resposta, $nivel, $idioma) + ['estimado' => false];
        } catch (\Throwable $e) {
            Log::warning("Nivelamento: avaliação de {$habilidade} sem IA ({$e->getMessage()})");

            return EstimativaTexto::estimar($resposta, $nivel);
        }
    }

    /**
     * Item ainda não usado do nível; se o nível acabou, o do nível mais próximo.
     *
     * @param  class-string<Model>  $classe
     * @param  list<int>  $excluir
     */
    private function sortear(string $classe, string $nivel, array $excluir, ?string $tipo = null): int
    {
        $i = max(0, NivelCefr::indice($nivel));
        $ordem = [NivelCefr::NIVEIS[$i]];
        for ($d = 1; $d < count(NivelCefr::NIVEIS); $d++) {
            foreach ([$i - $d, $i + $d] as $j) {
                if (isset(NivelCefr::NIVEIS[$j])) {
                    $ordem[] = NivelCefr::NIVEIS[$j];
                }
            }
        }

        foreach ($ordem as $n) {
            $consulta = $classe::query()->where('nivel', $n)->whereNotIn('id', $excluir ?: [0]);
            if ($tipo !== null) {
                $consulta->where('tipo', $tipo);
            }
            $id = $consulta->inRandomOrder()->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        throw new \RuntimeException('Conteúdo do nivelamento não cadastrado');
    }

    private static function arredondar(float $valor): int
    {
        return max(0, min(5, (int) floor($valor + 0.5)));
    }
}
