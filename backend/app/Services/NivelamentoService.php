<?php

namespace App\Services;

use App\Exceptions\NivelamentoBloqueadoException;
use App\Exceptions\ValidationException;
use App\Models\Nivelamento;
use App\Models\NivelamentoQuestao;
use App\Models\User;
use App\Support\NivelCefr;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Teste de nivelamento adaptativo (CEFR, A1 a C2): começa no nível que o aluno declarou (ou no B1),
 * sobe um nível depois de 2 acertos seguidos e desce depois de 2 erros seguidos. Termina no total
 * de questões do modo escolhido; o nível em que o aluno está é o resultado.
 *
 * O aluno pode voltar: a última resposta é desfeita, a questão volta a ser a atual e o caminho
 * adaptativo é refeito a partir das respostas que sobraram. Por isso a resposta nunca diz se o
 * aluno acertou: com o voltar, isso permitiria corrigir os erros.
 *
 * Toda a correção é feita aqui: a alternativa correta nunca vai para o navegador.
 */
class NivelamentoService
{
    public const NIVEIS = NivelCefr::NIVEIS;

    public const NIVEL_INICIAL = 'B1';

    /** Modo => número de questões */
    public const MODOS = [
        'rapido' => 15,
        'moderado' => 30,
        'completo' => 50,
    ];

    public const MODO_PADRAO = 'rapido';

    public const SEGUIDAS_PARA_MUDAR = 2;

    /** Padrão; o valor efetivo vem de NIVELAMENTO_DIAS_PARA_REFAZER (ver diasParaRefazer) */
    public const DIAS_PARA_REFAZER = 30;

    /** Quantos testes anteriores o resultado traz, para mostrar a evolução */
    private const HISTORICO = 10;

    /**
     * Começa um teste, ou continua o que estiver em andamento (aí o modo pedido é ignorado).
     *
     * @return array<string, mixed>
     */
    public function iniciar(int $usuarioId, mixed $modo = null): array
    {
        $emAndamento = Nivelamento::where('usuario_id', $usuarioId)->whereNull('concluido_em')->latest('iniciado_em')->first();
        if ($emAndamento) {
            return $this->estado($emAndamento);
        }

        $modo = $modo === null || $modo === '' ? self::MODO_PADRAO : $modo;
        if (! is_string($modo) || ! isset(self::MODOS[$modo])) {
            throw new ValidationException('Escolha o tipo de teste', ['modo' => ['inList' => 'Use rapido, moderado ou completo']]);
        }

        $ultimo = $this->ultimoConcluido($usuarioId);
        if ($ultimo && $ultimo->getAttribute('concluido_em')->gt(now()->subDays($this->diasParaRefazer()))) {
            $quando = $ultimo->getAttribute('concluido_em')->addDays($this->diasParaRefazer());
            throw new NivelamentoBloqueadoException('Você poderá refazer o teste a partir de '.$quando->format('d/m/Y').'.');
        }

        // Começa no nível que o aluno tem (declarado ou do último teste): chega mais rápido ao dele
        $declarado = User::whereKey($usuarioId)->value('nivel_cefr');
        $inicial = NivelCefr::valido($declarado) ? (string) $declarado : self::NIVEL_INICIAL;

        $nivelamento = Nivelamento::create(['usuario_id' => $usuarioId, 'nivel_atual' => $inicial]);
        $nivelamento->forceFill([
            'modo' => $modo,
            'total_questoes' => self::MODOS[$modo],
            'nivel_inicial' => $inicial,
            'respostas' => [],
            'questao_atual_id' => $this->sortearQuestao($inicial, []),
        ])->saveOrFail();

        return $this->estado($nivelamento);
    }

    /**
     * Corrige a resposta da questão atual e avança o teste.
     *
     * @return array<string, mixed>
     */
    public function responder(int $usuarioId, int $nivelamentoId, mixed $alternativa): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId, $alternativa) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);

            $questao = NivelamentoQuestao::findOrFail((int) $nivelamento->getAttribute('questao_atual_id'));
            $opcoes = count((array) $questao->getAttribute('alternativas'));
            if (! is_numeric($alternativa) || (int) $alternativa < 0 || (int) $alternativa >= $opcoes) {
                throw new ValidationException('Escolha uma das alternativas', ['alternativa' => ['invalida' => 'Alternativa inválida']]);
            }

            $correta = (int) $alternativa === (int) $questao->getAttribute('correta');
            $nivel = (string) $nivelamento->getAttribute('nivel_atual');
            $respostas = (array) $nivelamento->getAttribute('respostas');
            $respostas[] = [
                'questao_id' => (int) $questao->getKey(),
                'nivel' => $nivel,
                'alternativa' => (int) $alternativa,
                'correta' => $correta,
            ];

            [$nivel, $acertos, $erros] = $this->proximoNivel(
                $nivel,
                $correta,
                (int) $nivelamento->getAttribute('acertos_seguidos'),
                (int) $nivelamento->getAttribute('erros_seguidos'),
            );

            $nivelamento->forceFill([
                'nivel_atual' => $nivel,
                'acertos_seguidos' => $acertos,
                'erros_seguidos' => $erros,
                'respostas' => $respostas,
            ]);

            if (count($respostas) >= (int) $nivelamento->getAttribute('total_questoes')) {
                $nivelamento->forceFill([
                    'nivel_resultado' => $nivel,
                    'concluido_em' => now(),
                    'questao_atual_id' => null,
                ])->saveOrFail();
                // O resultado substitui o nível que o aluno tinha declarado
                User::whereKey($usuarioId)->update([
                    'nivel_cefr' => $nivel,
                    'nivel_origem' => NivelCefr::ORIGEM_TESTE,
                    'nivel_atualizado_em' => now(),
                    'nivel_ingles' => NivelCefr::paraNivelIngles($nivel),
                ]);
            } else {
                $nivelamento->forceFill(['questao_atual_id' => $this->sortearQuestao($nivel, $this->jaFeitas($respostas))])->saveOrFail();
            }

            return $this->estado($nivelamento);
        });
    }

    /**
     * Desfaz a última resposta: a questão dela volta a ser a atual (com a alternativa que o aluno
     * tinha marcado) e o nível é recalculado a partir das respostas que sobraram.
     *
     * @return array<string, mixed>
     */
    public function voltar(int $usuarioId, int $nivelamentoId): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);

            $respostas = (array) $nivelamento->getAttribute('respostas');
            $desfeita = array_pop($respostas);
            if ($desfeita === null) {
                throw new ValidationException('Esta já é a primeira questão', ['nivelamento' => ['inicio' => 'Não há questão anterior']]);
            }

            $nivel = (string) $nivelamento->getAttribute('nivel_inicial');
            $acertos = $erros = 0;
            foreach ($respostas as $r) {
                [$nivel, $acertos, $erros] = $this->proximoNivel($nivel, ! empty($r['correta']), $acertos, $erros);
            }

            $nivelamento->forceFill([
                'nivel_atual' => $nivel,
                'acertos_seguidos' => $acertos,
                'erros_seguidos' => $erros,
                'respostas' => $respostas,
                'questao_atual_id' => (int) $desfeita['questao_id'],
            ])->saveOrFail();

            return ['alternativa_anterior' => isset($desfeita['alternativa']) ? (int) $desfeita['alternativa'] : null]
                + $this->estado($nivelamento);
        });
    }

    /**
     * Último resultado, quando dá para refazer e os testes anteriores (null se nunca concluiu).
     *
     * @return array<string, mixed>|null
     */
    public function resultado(int $usuarioId): ?array
    {
        $concluidos = Nivelamento::where('usuario_id', $usuarioId)
            ->whereNotNull('concluido_em')
            ->latest('concluido_em')
            ->limit(self::HISTORICO)
            ->get();
        $ultimo = $concluidos->first();
        if (! $ultimo) {
            return null;
        }

        $nivel = (string) $ultimo->getAttribute('nivel_resultado');
        $respostas = (array) $ultimo->getAttribute('respostas');

        return [
            'nivel' => $nivel,
            'nivel_ingles' => NivelCefr::paraNivelIngles($nivel),
            'modo' => (string) $ultimo->getAttribute('modo'),
            'acertos' => count(array_filter($respostas, fn ($r) => ! empty($r['correta']))),
            'total' => count($respostas),
            'concluido_em' => $ultimo->getAttribute('concluido_em')->toAtomString(),
            'pode_refazer_em' => $ultimo->getAttribute('concluido_em')->addDays($this->diasParaRefazer())->toAtomString(),
            // Do mais antigo para o mais recente, para mostrar a evolução
            'historico' => $concluidos->reverse()->values()->map(fn (Nivelamento $n) => [
                'nivel' => (string) $n->getAttribute('nivel_resultado'),
                'modo' => (string) $n->getAttribute('modo'),
                'concluido_em' => $n->getAttribute('concluido_em')->toAtomString(),
            ])->all(),
        ];
    }

    /**
     * Regra adaptativa. Devolve [nível, acertos seguidos, erros seguidos].
     *
     * @return array{0: string, 1: int, 2: int}
     */
    public function proximoNivel(string $nivel, bool $correta, int $acertosSeguidos, int $errosSeguidos): array
    {
        $i = (int) array_search($nivel, self::NIVEIS, true);
        if ($correta) {
            $acertosSeguidos++;
            $errosSeguidos = 0;
            if ($acertosSeguidos >= self::SEGUIDAS_PARA_MUDAR && $i < count(self::NIVEIS) - 1) {
                return [self::NIVEIS[$i + 1], 0, 0];
            }
        } else {
            $errosSeguidos++;
            $acertosSeguidos = 0;
            if ($errosSeguidos >= self::SEGUIDAS_PARA_MUDAR && $i > 0) {
                return [self::NIVEIS[$i - 1], 0, 0];
            }
        }

        return [$nivel, $acertosSeguidos, $errosSeguidos];
    }

    private function emAndamento(int $usuarioId, int $nivelamentoId): Nivelamento
    {
        $nivelamento = Nivelamento::where('usuario_id', $usuarioId)->whereKey($nivelamentoId)->lockForUpdate()->first();
        if (! $nivelamento) {
            throw new ModelNotFoundException;
        }
        if ($nivelamento->getAttribute('concluido_em') !== null) {
            throw new ValidationException('Este teste já foi concluído', ['nivelamento' => ['concluido' => 'Teste concluído']]);
        }

        return $nivelamento;
    }

    /**
     * @return array<string, mixed>
     */
    private function estado(Nivelamento $nivelamento): array
    {
        $respondidas = count((array) $nivelamento->getAttribute('respostas'));
        $concluido = $nivelamento->getAttribute('concluido_em') !== null;
        $questao = $concluido ? null : NivelamentoQuestao::find((int) $nivelamento->getAttribute('questao_atual_id'));

        return [
            'id' => (int) $nivelamento->getKey(),
            'modo' => (string) $nivelamento->getAttribute('modo'),
            'concluido' => $concluido,
            'respondidas' => $respondidas,
            'total' => (int) $nivelamento->getAttribute('total_questoes'),
            'pode_voltar' => ! $concluido && $respondidas > 0,
            // Sem "correta" e sem o nível: o aluno não sabe em que nível está até o fim
            'questao' => $questao ? [
                'id' => (int) $questao->getKey(),
                'enunciado' => (string) $questao->getAttribute('enunciado'),
                'alternativas' => array_values((array) $questao->getAttribute('alternativas')),
            ] : null,
            'resultado' => $concluido ? $this->resultado((int) $nivelamento->getAttribute('usuario_id')) : null,
        ];
    }

    /**
     * @param  array<int, mixed>  $respostas
     * @return list<int>
     */
    private function jaFeitas(array $respostas): array
    {
        return array_map('intval', array_column($respostas, 'questao_id'));
    }

    /**
     * Questão ainda não feita do nível; se o nível acabou, a do nível mais próximo.
     *
     * @param  list<int>  $jaFeitas
     */
    private function sortearQuestao(string $nivel, array $jaFeitas): int
    {
        $i = (int) array_search($nivel, self::NIVEIS, true);
        // Ordem de busca: o próprio nível, depois os vizinhos alternando (abaixo, acima, ...)
        $ordem = [$nivel];
        for ($d = 1; $d < count(self::NIVEIS); $d++) {
            foreach ([$i - $d, $i + $d] as $j) {
                if (isset(self::NIVEIS[$j])) {
                    $ordem[] = self::NIVEIS[$j];
                }
            }
        }

        foreach ($ordem as $n) {
            $id = NivelamentoQuestao::where('nivel', $n)->whereNotIn('id', $jaFeitas ?: [0])->inRandomOrder()->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        throw new \RuntimeException('Não há questões de nivelamento cadastradas');
    }

    private function ultimoConcluido(int $usuarioId): ?Nivelamento
    {
        return Nivelamento::where('usuario_id', $usuarioId)->whereNotNull('concluido_em')->latest('concluido_em')->first();
    }

    /**
     * Dias até poder refazer o teste. Na validação com usuários, o teste é refeito ao fim de 1 a 2
     * semanas, então o prazo pode ser encurtado (até 0) por NIVELAMENTO_DIAS_PARA_REFAZER.
     */
    private function diasParaRefazer(): int
    {
        return max(0, (int) config('beready.nivelamento.dias_para_refazer', self::DIAS_PARA_REFAZER));
    }
}
