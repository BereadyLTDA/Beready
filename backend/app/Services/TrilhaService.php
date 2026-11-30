<?php

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Models\Certificado;
use App\Models\TrilhaLicao;
use App\Models\TrilhaProgresso;
use App\Models\User;
use App\Support\NivelCefr;
use Illuminate\Support\Facades\DB;

/**
 * Trilha de lições por nível (A1 a C2), a partir do nível do aluno.
 *
 * - Os níveis até o do aluno (do nivelamento ou declarado) ficam liberados; o seguinte libera
 *   quando todas as lições do anterior estão concluídas.
 * - Cada lição tem explicação e 6 exercícios, corrigidos aqui (o gabarito não vai ao navegador).
 *   Conclui com 70% ou mais; a melhor nota fica guardada.
 * - Os exercícios errados viram flashcards (revisão dos erros).
 * - Concluir todas as lições de um nível emite o certificado de conclusão de nível.
 */
class TrilhaService
{
    public const NOTA_PARA_CONCLUIR = 70;

    public function __construct(
        private RevisaoErrosService $revisaoErros,
        private CertificadoService $certificados,
    ) {}

    /**
     * Visão geral: os níveis, o que está liberado e o progresso de cada lição.
     *
     * @return array<string, mixed>
     */
    public function visaoGeral(int $usuarioId): array
    {
        $licoes = TrilhaLicao::orderBy('nivel')->orderBy('ordem')->get(['id', 'nivel', 'ordem', 'titulo', 'objetivo']);
        $progresso = TrilhaProgresso::where('usuario_id', $usuarioId)->get()->keyBy('licao_id');
        $certificados = Certificado::where('usuario_id', $usuarioId)->where('tipo', 'trilha')->pluck('codigo', 'nivel');

        $niveis = [];
        $anteriorConcluido = true;
        foreach (NivelCefr::NIVEIS as $nivel) {
            $doNivel = $licoes->where('nivel', $nivel)->values();
            $itens = $doNivel->map(fn (TrilhaLicao $l) => [
                'id' => (int) $l->getKey(),
                'ordem' => (int) $l->getAttribute('ordem'),
                'titulo' => (string) $l->getAttribute('titulo'),
                'objetivo' => (string) $l->getAttribute('objetivo'),
                'concluida' => $progresso->get($l->getKey())?->getAttribute('concluida_em') !== null,
                'melhor_nota' => (int) ($progresso->get($l->getKey())?->getAttribute('melhor_nota') ?? 0),
            ])->all();
            $concluidas = count(array_filter($itens, fn ($i) => $i['concluida']));
            $concluido = $itens !== [] && $concluidas === count($itens);
            $liberado = NivelCefr::indice($nivel) <= NivelCefr::indice($this->nivelDoAluno($usuarioId)) || $anteriorConcluido;

            $niveis[] = [
                'nivel' => $nivel,
                'liberado' => $liberado,
                'concluido' => $concluido,
                'concluidas' => $concluidas,
                'total' => count($itens),
                'certificado' => $certificados->get($nivel),
                'licoes' => $itens,
            ];
            $anteriorConcluido = $concluido;
        }

        return ['nivel_aluno' => $this->nivelDoAluno($usuarioId), 'niveis' => $niveis];
    }

    /**
     * Uma lição para estudar (sem o gabarito dos exercícios).
     *
     * @return array<string, mixed>
     */
    public function licao(int $usuarioId, int $licaoId): array
    {
        $licao = $this->licaoLiberada($usuarioId, $licaoId);
        $progresso = TrilhaProgresso::where('usuario_id', $usuarioId)->where('licao_id', $licaoId)->first();
        $proxima = TrilhaLicao::where('nivel', $licao->getAttribute('nivel'))
            ->where('ordem', '>', $licao->getAttribute('ordem'))
            ->orderBy('ordem')
            ->value('id');

        return [
            'id' => (int) $licao->getKey(),
            'nivel' => (string) $licao->getAttribute('nivel'),
            'ordem' => (int) $licao->getAttribute('ordem'),
            'titulo' => (string) $licao->getAttribute('titulo'),
            'objetivo' => (string) $licao->getAttribute('objetivo'),
            'explicacao' => (string) $licao->getAttribute('explicacao'),
            'exercicios' => array_map(fn (array $e) => array_filter([
                'tipo' => (string) $e['tipo'],
                'enunciado' => (string) $e['enunciado'],
                'alternativas' => $e['tipo'] === 'multipla_escolha' ? array_values($e['alternativas']) : null,
            ], fn ($v) => $v !== null), (array) $licao->getAttribute('exercicios')),
            'concluida' => $progresso?->getAttribute('concluida_em') !== null,
            'melhor_nota' => (int) ($progresso?->getAttribute('melhor_nota') ?? 0),
            'proxima_id' => $proxima ? (int) $proxima : null,
        ];
    }

    /**
     * Corrige as respostas da lição, guarda o progresso e devolve a correção de cada exercício.
     *
     * @return array<string, mixed>
     */
    public function responder(int $usuarioId, int $licaoId, mixed $respostas): array
    {
        $licao = $this->licaoLiberada($usuarioId, $licaoId);
        $exercicios = (array) $licao->getAttribute('exercicios');
        if (! is_array($respostas) || count($respostas) !== count($exercicios)) {
            throw new ValidationException('Responda todos os exercícios', ['respostas' => ['quantidade' => 'Envie uma resposta (ou null) por exercício']]);
        }

        $correcao = [];
        $erros = [];
        foreach (array_values($exercicios) as $i => $ex) {
            $resposta = $respostas[$i] ?? null;
            if ($ex['tipo'] === 'multipla_escolha') {
                $correta = is_numeric($resposta) && (int) $resposta === (int) $ex['correta'];
                $certa = (string) $ex['alternativas'][(int) $ex['correta']];
            } else {
                $aceitas = array_merge([(string) $ex['resposta']], (array) ($ex['aceitas'] ?? []));
                $dada = is_scalar($resposta) ? QuizTentativaService::normalizarTexto((string) $resposta) : '';
                $correta = $dada !== '' && in_array($dada, array_map([QuizTentativaService::class, 'normalizarTexto'], $aceitas), true);
                $certa = (string) $ex['resposta'];
            }
            $correcao[] = ['correta' => $correta, 'resposta_certa' => $certa, 'explicacao' => (string) ($ex['explicacao'] ?? '')];
            if (! $correta) {
                $erros[] = ['frente' => (string) $ex['enunciado'], 'verso' => $certa.(empty($ex['explicacao']) ? '' : "\n\n".$ex['explicacao'])];
            }
        }

        $acertos = count(array_filter($correcao, fn ($c) => $c['correta']));
        $nota = (int) round($acertos / max(1, count($correcao)) * 100);
        $aprovada = $nota >= self::NOTA_PARA_CONCLUIR;
        $nivel = (string) $licao->getAttribute('nivel');

        $certificado = DB::transaction(function () use ($usuarioId, $licaoId, $nota, $aprovada, $nivel) {
            $progresso = TrilhaProgresso::firstOrNew(['usuario_id' => $usuarioId, 'licao_id' => $licaoId]);
            $progresso->fill([
                'melhor_nota' => max($nota, (int) $progresso->getAttribute('melhor_nota')),
                'tentativas' => (int) $progresso->getAttribute('tentativas') + 1,
            ]);
            if ($aprovada && $progresso->getAttribute('concluida_em') === null) {
                $progresso->setAttribute('concluida_em', now());
            }
            $progresso->saveOrFail();

            // Todas as lições do nível concluídas: certificado de conclusão do nível
            $total = TrilhaLicao::where('nivel', $nivel)->count();
            $concluidas = TrilhaProgresso::where('usuario_id', $usuarioId)
                ->whereNotNull('concluida_em')
                ->whereIn('licao_id', TrilhaLicao::where('nivel', $nivel)->select('id'))
                ->count();

            return $total > 0 && $concluidas === $total ? $this->certificados->emitirTrilha($usuarioId, $nivel)->getAttribute('codigo') : null;
        });

        return [
            'nota' => $nota,
            'acertos' => $acertos,
            'total' => count($correcao),
            'aprovada' => $aprovada,
            'correcao' => $correcao,
            'flashcards_criados' => $this->revisaoErros->registrar($usuarioId, $erros, $nivel),
            'certificado' => $certificado,
        ];
    }

    private function nivelDoAluno(int $usuarioId): string
    {
        $nivel = User::whereKey($usuarioId)->value('nivel_cefr');

        return NivelCefr::valido($nivel) ? (string) $nivel : 'A1';
    }

    private function licaoLiberada(int $usuarioId, int $licaoId): TrilhaLicao
    {
        $licao = TrilhaLicao::findOrFail($licaoId);
        $nivel = null;
        foreach ($this->visaoGeral($usuarioId)['niveis'] as $n) {
            if ($n['nivel'] === $licao->getAttribute('nivel')) {
                $nivel = $n;
            }
        }
        if (! $nivel || ! $nivel['liberado']) {
            throw new ValidationException('Conclua o nível anterior para liberar esta lição', ['licao' => ['bloqueada' => 'Nível bloqueado']]);
        }

        return $licao;
    }
}
