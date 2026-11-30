<?php

namespace App\Services;

use App\Contracts\GeradorTextoInterface;
use App\Exceptions\ValidationException;
use App\Models\EscritaTentativa;
use App\Models\NivelamentoTarefaEscrita;
use App\Models\User;
use App\Support\EstimativaTexto;
use App\Support\NivelCefr;
use Illuminate\Support\Facades\Log;

/**
 * Escrita corrigida pela IA (fora do nivelamento): o aluno escolhe uma tarefa do nível, escreve e
 * recebe o nível estimado, a nota nos critérios do CEFR, um feedback e as correções dos erros
 * principais. As correções viram flashcards (revisão dos erros). Sem a IA, sai a estimativa
 * simples, marcada. Limite diário por aluno (cada correção é uma chamada ao Claude).
 */
class EscritaService
{
    public const MIN_PALAVRAS = 40;

    public const MAX_PALAVRAS = 250;

    private const HISTORICO = 20;

    public function __construct(
        private GeradorTextoInterface $ia,
        private RevisaoErrosService $revisaoErros,
    ) {}

    /**
     * Uma tarefa do nível pedido (ou do nível do aluno), diferente da última que ele fez.
     *
     * @return array{id: int, nivel: string, enunciado: string, min_palavras: int, max_palavras: int}
     */
    public function tarefa(int $usuarioId, mixed $nivel = null): array
    {
        $nivel = NivelCefr::valido($nivel) ? (string) $nivel : (string) (User::whereKey($usuarioId)->value('nivel_cefr') ?: 'B1');
        $ultima = EscritaTentativa::where('usuario_id', $usuarioId)->latest('criado_em')->value('enunciado');

        $tarefa = NivelamentoTarefaEscrita::where('nivel', $nivel)
            ->when($ultima, fn ($q) => $q->where('enunciado', '!=', $ultima))
            ->inRandomOrder()
            ->first() ?? NivelamentoTarefaEscrita::where('nivel', $nivel)->inRandomOrder()->firstOrFail();

        return [
            'id' => (int) $tarefa->getKey(),
            'nivel' => (string) $tarefa->getAttribute('nivel'),
            'enunciado' => (string) $tarefa->getAttribute('enunciado'),
            'min_palavras' => self::MIN_PALAVRAS,
            'max_palavras' => self::MAX_PALAVRAS,
        ];
    }

    /**
     * Corrige o texto do aluno e guarda a tentativa.
     *
     * @param  array<string, mixed>  $dados  { tarefa_id, texto }
     * @return array<string, mixed>
     */
    public function enviar(int $usuarioId, array $dados): array
    {
        $tarefa = NivelamentoTarefaEscrita::find(is_numeric($dados['tarefa_id'] ?? null) ? (int) $dados['tarefa_id'] : 0);
        if (! $tarefa) {
            throw new ValidationException('Escolha uma tarefa', ['tarefa_id' => ['obrigatorio' => 'Tarefa inexistente']]);
        }

        $texto = trim(is_string($dados['texto'] ?? null) ? $dados['texto'] : '');
        $palavras = count(EstimativaTexto::palavras($texto));
        if ($palavras < self::MIN_PALAVRAS || $palavras > self::MAX_PALAVRAS) {
            throw new ValidationException('Escreva entre '.self::MIN_PALAVRAS.' e '.self::MAX_PALAVRAS.' palavras', [
                'texto' => ['palavras' => "Seu texto tem {$palavras} palavras"],
            ]);
        }

        if ($this->restantesHoje($usuarioId) <= 0) {
            throw new ValidationException('Você já usou as correções de hoje. Volte amanhã!', ['texto' => ['limite' => 'Limite diário atingido']]);
        }

        $nivelTarefa = (string) $tarefa->getAttribute('nivel');
        $enunciado = (string) $tarefa->getAttribute('enunciado');
        $idioma = (string) (User::whereKey($usuarioId)->value('idioma_preferido') ?: 'pt-BR');
        try {
            $avaliacao = $this->ia->avaliarProducao('escrita', $enunciado, $texto, $nivelTarefa, $idioma) + ['estimado' => false];
        } catch (\Throwable $e) {
            Log::warning('Escrita: correção sem IA ('.$e->getMessage().')');
            $avaliacao = EstimativaTexto::estimar($texto, $nivelTarefa);
        }

        $tentativa = EscritaTentativa::create([
            'usuario_id' => $usuarioId,
            'nivel_tarefa' => $nivelTarefa,
            'enunciado' => $enunciado,
            'texto' => $texto,
            'nivel' => $avaliacao['nivel'],
            'criterios' => $avaliacao['criterios'],
            'feedback' => $avaliacao['feedback'],
            'correcoes' => $avaliacao['correcoes'],
            'estimado' => $avaliacao['estimado'],
        ]);

        // Revisão dos erros: cada correção vira um card (o trecho errado e como fica certo)
        $criados = $this->revisaoErros->registrar($usuarioId, array_map(fn (array $c) => [
            'frente' => $c['trecho'],
            'verso' => $c['sugestao'].($c['explicacao'] !== '' ? "\n\n".$c['explicacao'] : ''),
        ], $avaliacao['correcoes']), $nivelTarefa);

        return $this->publico($tentativa) + [
            'flashcards_criados' => $criados,
            'restantes_hoje' => $this->restantesHoje($usuarioId),
        ];
    }

    /**
     * Últimas tentativas do aluno e quantas correções ainda dá para pedir hoje.
     *
     * @return array{tentativas: list<array<string, mixed>>, restantes_hoje: int, limite_diario: int}
     */
    public function historico(int $usuarioId): array
    {
        return [
            'tentativas' => EscritaTentativa::where('usuario_id', $usuarioId)
                ->latest('criado_em')
                ->limit(self::HISTORICO)
                ->get()
                ->map(fn (EscritaTentativa $t) => $this->publico($t))
                ->all(),
            'restantes_hoje' => $this->restantesHoje($usuarioId),
            'limite_diario' => $this->limiteDiario(),
        ];
    }

    private function restantesHoje(int $usuarioId): int
    {
        $hoje = EscritaTentativa::where('usuario_id', $usuarioId)->where('criado_em', '>=', now()->startOfDay())->count();

        return max(0, $this->limiteDiario() - $hoje);
    }

    private function limiteDiario(): int
    {
        return max(1, (int) config('beready.escrita.limite_diario', 10));
    }

    /**
     * @return array<string, mixed>
     */
    private function publico(EscritaTentativa $t): array
    {
        return [
            'id' => (int) $t->getKey(),
            'nivel_tarefa' => (string) $t->getAttribute('nivel_tarefa'),
            'enunciado' => (string) $t->getAttribute('enunciado'),
            'texto' => (string) $t->getAttribute('texto'),
            'nivel' => (string) $t->getAttribute('nivel'),
            'criterios' => $t->getAttribute('criterios'),
            'feedback' => $t->getAttribute('feedback'),
            'correcoes' => (array) ($t->getAttribute('correcoes') ?? []),
            'estimado' => (bool) $t->getAttribute('estimado'),
            'criado_em' => $t->getAttribute('criado_em')->toAtomString(),
        ];
    }
}
