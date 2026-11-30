<?php

namespace App\Services;

use App\Exceptions\NivelamentoBloqueadoException;
use App\Exceptions\ValidationException;
use App\Models\Certificado;
use App\Models\Nivelamento;
use App\Models\NivelamentoQuestao;
use App\Models\NivelamentoTroca;
use App\Models\User;
use App\Support\NivelCefr;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Teste de nivelamento (CEFR, A1 a C2) por habilidades.
 *
 * Gramática e vocabulário (obrigatória) é adaptativa: começa no nível que o aluno declarou (ou no
 * B1), sobe um nível depois de 2 acertos seguidos e desce depois de 2 erros seguidos. "Não sei"
 * (pular) conta como erro para essa regra, mas fica gravado como pulada. O aluno pode trocar
 * algumas questões (1, 2 ou 3, conforme o modo) por outra do mesmo nível, dizendo o motivo.
 *
 * Depois vêm as habilidades que o aluno escolheu (leitura, escrita e fala; ver
 * NivelamentoHabilidadesService), cada uma com o seu nível. O nível final combina todas.
 *
 * O aluno pode voltar na etapa de gramática: a última resposta é desfeita e o caminho adaptativo é
 * refeito. Por isso a resposta nunca diz se o aluno acertou. Toda a correção é feita aqui: as
 * alternativas corretas nunca vão para o navegador.
 */
class NivelamentoService
{
    public const NIVEIS = NivelCefr::NIVEIS;

    public const NIVEL_INICIAL = 'B1';

    /** Modo => número de questões de gramática quando o teste é só de gramática */
    public const MODOS = [
        'rapido' => 15,
        'moderado' => 30,
        'completo' => 50,
    ];

    /**
     * Quantidade de cada etapa quando o aluno inclui outras habilidades (gramática fica menor,
     * para o teste não ficar longo demais), e quantas questões dá para trocar.
     */
    public const TAMANHOS = [
        'rapido' => ['gramatica' => 12, 'leitura' => 1, 'escrita' => 1, 'fala_leitura' => 2, 'fala_pergunta' => 1, 'trocas' => 1],
        'moderado' => ['gramatica' => 24, 'leitura' => 2, 'escrita' => 1, 'fala_leitura' => 3, 'fala_pergunta' => 1, 'trocas' => 2],
        'completo' => ['gramatica' => 40, 'leitura' => 3, 'escrita' => 2, 'fala_leitura' => 4, 'fala_pergunta' => 2, 'trocas' => 3],
    ];

    public const MODO_PADRAO = 'rapido';

    public const SEGUIDAS_PARA_MUDAR = 2;

    /** Padrão; o valor efetivo vem de NIVELAMENTO_DIAS_PARA_REFAZER (ver diasParaRefazer) */
    public const DIAS_PARA_REFAZER = 30;

    /** Quantos testes anteriores o resultado traz, para mostrar a evolução */
    private const HISTORICO = 10;

    public function __construct(
        private NivelamentoHabilidadesService $habilidades,
        private CertificadoService $certificados,
    ) {}

    /**
     * Começa um teste, ou continua o que estiver em andamento (aí modo e habilidades são ignorados).
     *
     * @return array<string, mixed>
     */
    public function iniciar(int $usuarioId, mixed $modo = null, mixed $habilidades = null): array
    {
        $emAndamento = Nivelamento::where('usuario_id', $usuarioId)->whereNull('concluido_em')->latest('iniciado_em')->first();
        if ($emAndamento) {
            return $this->estado($emAndamento);
        }

        $modo = $modo === null || $modo === '' ? self::MODO_PADRAO : $modo;
        if (! is_string($modo) || ! isset(self::MODOS[$modo])) {
            throw new ValidationException('Escolha o tipo de teste', ['modo' => ['inList' => 'Use rapido, moderado ou completo']]);
        }
        $escolhidas = $this->validarHabilidades($habilidades);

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
            'habilidades' => $escolhidas,
            'etapa' => 'gramatica',
            'etapas' => [],
            'total_questoes' => count($escolhidas) > 1 ? self::TAMANHOS[$modo]['gramatica'] : self::MODOS[$modo],
            'nivel_inicial' => $inicial,
            'respostas' => [],
            'questao_atual_id' => $this->sortearQuestao($inicial, []),
        ])->saveOrFail();

        return $this->estado($nivelamento);
    }

    /**
     * Responde o item atual da etapa em que o teste está:
     * - gramática: { alternativa } ou { pular: true } ("não sei");
     * - leitura: { respostas: [alternativa|null, ...] };
     * - escrita: { texto };
     * - fala: { reconhecido }.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function responder(int $usuarioId, int $nivelamentoId, array $dados): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId, $dados) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);
            $etapa = (string) $nivelamento->getAttribute('etapa');

            if ($etapa === 'gramatica') {
                $this->responderGramatica($nivelamento, $dados);
            } else {
                $etapas = (array) $nivelamento->getAttribute('etapas');
                [$estadoEtapa, $terminou] = $this->habilidades->responder($etapa, (array) $etapas[$etapa], $dados, $usuarioId);
                $etapas[$etapa] = $estadoEtapa;
                $nivelamento->forceFill(['etapas' => $etapas]);
                if ($terminou) {
                    $this->avancarEtapa($nivelamento);
                }
            }

            $nivelamento->saveOrFail();

            return $this->estado($nivelamento);
        });
    }

    /**
     * Desfaz a última resposta de gramática: a questão volta a ser a atual (com a alternativa que o
     * aluno tinha marcado, ou nenhuma se tinha pulado) e o nível é recalculado.
     *
     * @return array<string, mixed>
     */
    public function voltar(int $usuarioId, int $nivelamentoId): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);
            if ($nivelamento->getAttribute('etapa') !== 'gramatica') {
                throw new ValidationException('Só dá para voltar nas questões de gramática', ['nivelamento' => ['etapa' => 'Etapa sem volta']]);
            }

            $respostas = (array) $nivelamento->getAttribute('respostas');
            $desfeita = array_pop($respostas);
            if ($desfeita === null) {
                throw new ValidationException('Esta já é a primeira questão', ['nivelamento' => ['inicio' => 'Não há questão anterior']]);
            }

            [$nivel, $acertos, $erros] = $this->refazerCaminho((string) $nivelamento->getAttribute('nivel_inicial'), $respostas);

            $nivelamento->forceFill([
                'nivel_atual' => $nivel,
                'acertos_seguidos' => $acertos,
                'erros_seguidos' => $erros,
                'respostas' => $respostas,
                'questao_atual_id' => (int) $desfeita['questao_id'],
            ])->saveOrFail();

            return [
                'alternativa_anterior' => isset($desfeita['alternativa']) ? (int) $desfeita['alternativa'] : null,
                'pulada_anterior' => ! empty($desfeita['pulada']),
            ] + $this->estado($nivelamento);
        });
    }

    /**
     * Troca a questão de gramática atual por outra do mesmo nível que ainda não apareceu, sem
     * contar como resposta. Limitado por teste; o motivo fica gravado para revisar as questões.
     *
     * @return array<string, mixed>
     */
    public function trocar(int $usuarioId, int $nivelamentoId, mixed $motivo): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId, $motivo) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);
            if (! in_array($motivo, NivelamentoTroca::MOTIVOS, true)) {
                throw new ValidationException('Diga por que quer trocar', ['motivo' => ['inList' => 'Use nao_entendi ou com_problema']]);
            }
            if ($nivelamento->getAttribute('etapa') !== 'gramatica') {
                throw new ValidationException('Só dá para trocar questões de gramática', ['nivelamento' => ['etapa' => 'Etapa sem troca']]);
            }
            if ($this->trocasRestantes($nivelamento) <= 0) {
                throw new ValidationException('Você já usou todas as trocas deste teste', ['nivelamento' => ['trocas' => 'Sem trocas']]);
            }

            $atual = (int) $nivelamento->getAttribute('questao_atual_id');
            $etapas = (array) $nivelamento->getAttribute('etapas');
            $trocadas = array_map('intval', (array) ($etapas['trocadas'] ?? []));
            $trocadas[] = $atual;
            $excluir = array_merge($this->jaFeitas((array) $nivelamento->getAttribute('respostas')), $trocadas);

            $nova = NivelamentoQuestao::where('nivel', (string) $nivelamento->getAttribute('nivel_atual'))
                ->whereNotIn('id', $excluir)
                ->inRandomOrder()
                ->value('id');
            if (! $nova) {
                throw new ValidationException('Não há outra questão deste nível para trocar', ['nivelamento' => ['trocas' => 'Nível sem questões']]);
            }

            NivelamentoTroca::create([
                'nivelamento_id' => $nivelamento->getKey(),
                'usuario_id' => $usuarioId,
                'questao_id' => $atual,
                'motivo' => $motivo,
            ]);
            $etapas['trocadas'] = $trocadas;
            $nivelamento->forceFill([
                'questao_atual_id' => (int) $nova,
                'trocas_usadas' => (int) $nivelamento->getAttribute('trocas_usadas') + 1,
                'etapas' => $etapas,
            ])->saveOrFail();

            return $this->estado($nivelamento);
        });
    }

    /**
     * Pula a etapa de fala (navegador sem reconhecimento de voz): o nível final sai sem ela.
     *
     * @return array<string, mixed>
     */
    public function pularEtapa(int $usuarioId, int $nivelamentoId): array
    {
        return DB::transaction(function () use ($usuarioId, $nivelamentoId) {
            $nivelamento = $this->emAndamento($usuarioId, $nivelamentoId);
            if ($nivelamento->getAttribute('etapa') !== 'fala') {
                throw new ValidationException('Só a etapa de fala pode ser pulada', ['nivelamento' => ['etapa' => 'Etapa obrigatória']]);
            }

            $etapas = (array) $nivelamento->getAttribute('etapas');
            $etapas['fala'] = ['pulada' => true] + (array) $etapas['fala'];
            $nivelamento->forceFill(['etapas' => $etapas]);
            $this->avancarEtapa($nivelamento);
            $nivelamento->saveOrFail();

            return $this->estado($nivelamento);
        });
    }

    /**
     * Volta o nível do aluno para o resultado do último teste concluído (depois de ele ter declarado
     * outro nível no perfil). A data do nível passa a ser a do teste.
     */
    public function usarUltimoResultado(int $usuarioId): void
    {
        $ultimo = Nivelamento::where('usuario_id', $usuarioId)->whereNotNull('concluido_em')->latest('concluido_em')->first();
        if (! $ultimo) {
            throw new \RuntimeException('Você ainda não concluiu um teste de nivelamento', 404);
        }
        $nivel = (string) $ultimo->getAttribute('nivel_resultado');
        User::whereKey($usuarioId)->update([
            'nivel_cefr' => $nivel,
            'nivel_origem' => NivelCefr::ORIGEM_TESTE,
            'nivel_atualizado_em' => $ultimo->getAttribute('concluido_em'),
            'nivel_ingles' => NivelCefr::paraNivelIngles($nivel),
        ]);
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
        $etapas = (array) $ultimo->getAttribute('etapas');

        return [
            'nivel' => $nivel,
            'nivel_ingles' => NivelCefr::paraNivelIngles($nivel),
            'modo' => (string) $ultimo->getAttribute('modo'),
            'habilidades' => $this->habilidadesDe($ultimo),
            'niveis' => $this->niveisDe($ultimo),
            'acertos' => count(array_filter($respostas, fn ($r) => ! empty($r['correta']))),
            'puladas' => count(array_filter($respostas, fn ($r) => ! empty($r['pulada']))),
            'total' => count($respostas),
            'leitura' => isset($etapas['leitura']) ? [
                'acertos' => array_sum(array_column($etapas['leitura']['blocos'], 'acertos')),
                'total' => array_sum(array_column($etapas['leitura']['blocos'], 'total')),
            ] : null,
            'avaliacoes' => $this->avaliacoes($etapas),
            'fala_pulada' => ! empty($etapas['fala']['pulada']),
            // Código do certificado deste teste (testes antigos recebem na migration)
            'certificado' => Certificado::where('nivelamento_id', $ultimo->getKey())->value('codigo'),
            'concluido_em' => $ultimo->getAttribute('concluido_em')->toAtomString(),
            'pode_refazer_em' => $ultimo->getAttribute('concluido_em')->addDays($this->diasParaRefazer())->toAtomString(),
            // Do mais antigo para o mais recente, para mostrar a evolução
            'historico' => $concluidos->reverse()->values()->map(fn (Nivelamento $n) => [
                'nivel' => (string) $n->getAttribute('nivel_resultado'),
                'modo' => (string) $n->getAttribute('modo'),
                'niveis' => $this->niveisDe($n),
                'concluido_em' => $n->getAttribute('concluido_em')->toAtomString(),
            ])->all(),
        ];
    }

    /**
     * Questões mais trocadas, com a contagem por motivo (para revisar o banco).
     *
     * @return list<array<string, mixed>>
     */
    public function questoesMaisTrocadas(int $limite = 50): array
    {
        $linhas = NivelamentoTroca::query()
            ->selectRaw("questao_id, count(*) as total, sum(case when motivo = 'nao_entendi' then 1 else 0 end) as nao_entendi, sum(case when motivo = 'com_problema' then 1 else 0 end) as com_problema")
            ->groupBy('questao_id')
            ->orderByDesc('total')
            ->orderBy('questao_id')
            ->limit($limite)
            ->get();
        $questoes = NivelamentoQuestao::whereIn('id', $linhas->pluck('questao_id'))->get()->keyBy('id');

        return $linhas->map(fn ($l) => [
            'questao_id' => (int) $l->getAttribute('questao_id'),
            'nivel' => (string) $questoes->get($l->getAttribute('questao_id'))?->getAttribute('nivel'),
            'categoria' => (string) $questoes->get($l->getAttribute('questao_id'))?->getAttribute('categoria'),
            'enunciado' => (string) $questoes->get($l->getAttribute('questao_id'))?->getAttribute('enunciado'),
            'total' => (int) $l->getAttribute('total'),
            'nao_entendi' => (int) $l->getAttribute('nao_entendi'),
            'com_problema' => (int) $l->getAttribute('com_problema'),
        ])->values()->all();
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

    // -------------------------------------------------------------------------------- internos

    /**
     * @param  array<string, mixed>  $dados
     */
    private function responderGramatica(Nivelamento $nivelamento, array $dados): void
    {
        $questao = NivelamentoQuestao::findOrFail((int) $nivelamento->getAttribute('questao_atual_id'));
        $pulada = ! empty($dados['pular']);
        $alternativa = $dados['alternativa'] ?? null;
        if (! $pulada) {
            $opcoes = count((array) $questao->getAttribute('alternativas'));
            if (! is_numeric($alternativa) || (int) $alternativa < 0 || (int) $alternativa >= $opcoes) {
                throw new ValidationException('Escolha uma das alternativas', ['alternativa' => ['invalida' => 'Alternativa inválida']]);
            }
        }

        // "Não sei" conta como erro para a regra adaptativa
        $correta = ! $pulada && (int) $alternativa === (int) $questao->getAttribute('correta');
        $nivel = (string) $nivelamento->getAttribute('nivel_atual');
        $respostas = (array) $nivelamento->getAttribute('respostas');
        $respostas[] = [
            'questao_id' => (int) $questao->getKey(),
            'nivel' => $nivel,
            'alternativa' => $pulada ? null : (int) $alternativa,
            'correta' => $correta,
            'pulada' => $pulada,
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
            $nivelamento->forceFill(['questao_atual_id' => null]);
            $this->avancarEtapa($nivelamento);
        } else {
            $etapas = (array) $nivelamento->getAttribute('etapas');
            $excluir = array_merge($this->jaFeitas($respostas), array_map('intval', (array) ($etapas['trocadas'] ?? [])));
            $nivelamento->forceFill(['questao_atual_id' => $this->sortearQuestao($nivel, $excluir)]);
        }
    }

    /**
     * Vai para a próxima habilidade escolhida, ou conclui o teste. As etapas novas começam no
     * nível que a gramática indicou.
     */
    private function avancarEtapa(Nivelamento $nivelamento): void
    {
        $ordem = $this->habilidadesDe($nivelamento);
        $atual = array_search((string) $nivelamento->getAttribute('etapa'), $ordem, true);
        $proxima = $ordem[(int) $atual + 1] ?? null;

        if ($proxima === null) {
            $this->concluir($nivelamento);

            return;
        }

        $etapas = (array) $nivelamento->getAttribute('etapas');
        $etapas[$proxima] = $this->habilidades->iniciarEtapa(
            $proxima,
            (string) $nivelamento->getAttribute('nivel_atual'),
            self::TAMANHOS[(string) $nivelamento->getAttribute('modo')],
        );
        $nivelamento->forceFill(['etapa' => $proxima, 'etapas' => $etapas]);
    }

    private function concluir(Nivelamento $nivelamento): void
    {
        $etapas = (array) $nivelamento->getAttribute('etapas');
        $niveis = ['gramatica' => (string) $nivelamento->getAttribute('nivel_atual')];
        foreach (NivelamentoHabilidadesService::OPCIONAIS as $habilidade) {
            if (isset($etapas[$habilidade])) {
                $niveis[$habilidade] = $this->habilidades->nivelDaEtapa($habilidade, (array) $etapas[$habilidade]);
            }
        }
        $final = $this->habilidades->combinar($niveis);

        $nivelamento->forceFill([
            'etapa' => 'concluido',
            'nivel_resultado' => $final,
            'niveis_habilidades' => $niveis,
            'concluido_em' => now(),
            'questao_atual_id' => null,
        ]);

        // O resultado substitui o nível que o aluno tinha declarado
        User::whereKey((int) $nivelamento->getAttribute('usuario_id'))->update([
            'nivel_cefr' => $final,
            'nivel_origem' => NivelCefr::ORIGEM_TESTE,
            'nivel_atualizado_em' => now(),
            'nivel_ingles' => NivelCefr::paraNivelIngles($final),
        ]);

        // Certificado do nível, com código de verificação público
        $this->certificados->emitirNivelamento($nivelamento);
    }

    /**
     * @param  array<int, mixed>  $respostas
     * @return array{0: string, 1: int, 2: int}
     */
    private function refazerCaminho(string $inicial, array $respostas): array
    {
        $nivel = $inicial;
        $acertos = $erros = 0;
        foreach ($respostas as $r) {
            [$nivel, $acertos, $erros] = $this->proximoNivel($nivel, ! empty($r['correta']), $acertos, $erros);
        }

        return [$nivel, $acertos, $erros];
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
     * @return list<string>
     */
    private function validarHabilidades(mixed $habilidades): array
    {
        if ($habilidades === null || $habilidades === '') {
            $habilidades = [];
        }
        if (! is_array($habilidades)) {
            throw new ValidationException('Habilidades inválidas', ['habilidades' => ['array' => 'Envie uma lista']]);
        }
        foreach ($habilidades as $h) {
            if ($h !== 'gramatica' && ! in_array($h, NivelamentoHabilidadesService::OPCIONAIS, true)) {
                throw new ValidationException('Habilidade inválida', ['habilidades' => ['inList' => 'Use leitura, escrita ou fala']]);
            }
        }

        // Gramática sempre, e as outras na ordem do teste
        return array_merge(['gramatica'], array_values(array_intersect(NivelamentoHabilidadesService::OPCIONAIS, $habilidades)));
    }

    /**
     * @return list<string>
     */
    private function habilidadesDe(Nivelamento $nivelamento): array
    {
        $h = (array) ($nivelamento->getAttribute('habilidades') ?: ['gramatica']);

        return array_values($h);
    }

    /**
     * Nível de cada habilidade (testes antigos só têm gramática, que é o próprio resultado).
     *
     * @return array<string, string|null>
     */
    private function niveisDe(Nivelamento $nivelamento): array
    {
        $niveis = (array) ($nivelamento->getAttribute('niveis_habilidades') ?: []);
        if (! $niveis) {
            return ['gramatica' => (string) $nivelamento->getAttribute('nivel_resultado')];
        }

        // O jsonb do Postgres não guarda a ordem das chaves: devolve na ordem das etapas
        $ordem = array_merge(['gramatica'], NivelamentoHabilidadesService::OPCIONAIS);

        return array_intersect_key(array_merge(array_fill_keys($ordem, null), $niveis), $niveis);
    }

    /**
     * Avaliações de escrita e fala para mostrar no resultado (o texto do aluno fica de fora).
     *
     * @param  array<string, mixed>  $etapas
     * @return array{escrita: list<array<string, mixed>>, fala: list<array<string, mixed>>}
     */
    private function avaliacoes(array $etapas): array
    {
        $escrita = array_map(fn ($t) => [
            'nivel' => (string) $t['avaliacao']['nivel'],
            'criterios' => $t['avaliacao']['criterios'] ?? null,
            'feedback' => $t['avaliacao']['feedback'] ?? null,
            'estimado' => (bool) ($t['avaliacao']['estimado'] ?? false),
            'palavras' => (int) ($t['palavras'] ?? 0),
        ], (array) ($etapas['escrita']['tarefas'] ?? []));

        $fala = array_map(fn ($i) => $i['tipo'] === 'leitura'
            ? ['tipo' => 'leitura', 'nota' => (int) $i['nota'], 'nivel' => null, 'criterios' => null, 'feedback' => null, 'estimado' => false]
            : [
                'tipo' => 'pergunta',
                'nota' => null,
                'nivel' => (string) $i['avaliacao']['nivel'],
                'criterios' => $i['avaliacao']['criterios'] ?? null,
                'feedback' => $i['avaliacao']['feedback'] ?? null,
                'estimado' => (bool) ($i['avaliacao']['estimado'] ?? false),
            ], (array) ($etapas['fala']['itens'] ?? []));

        return ['escrita' => array_values($escrita), 'fala' => array_values($fala)];
    }

    private function trocasRestantes(Nivelamento $nivelamento): int
    {
        $modo = (string) $nivelamento->getAttribute('modo');

        return max(0, (self::TAMANHOS[$modo]['trocas'] ?? 0) - (int) $nivelamento->getAttribute('trocas_usadas'));
    }

    /**
     * @return array<string, mixed>
     */
    private function estado(Nivelamento $nivelamento): array
    {
        $respostas = (array) $nivelamento->getAttribute('respostas');
        $respondidas = count($respostas);
        $concluido = $nivelamento->getAttribute('concluido_em') !== null;
        $etapa = $concluido ? 'concluido' : (string) $nivelamento->getAttribute('etapa');
        $etapas = (array) $nivelamento->getAttribute('etapas');
        $questao = $etapa === 'gramatica' ? NivelamentoQuestao::find((int) $nivelamento->getAttribute('questao_atual_id')) : null;
        $publico = fn (string $e) => $etapa === $e && isset($etapas[$e]) ? $this->habilidades->publico($e, (array) $etapas[$e]) : null;

        return [
            'id' => (int) $nivelamento->getKey(),
            'modo' => (string) $nivelamento->getAttribute('modo'),
            'habilidades' => $this->habilidadesDe($nivelamento),
            'etapa' => $etapa,
            'concluido' => $concluido,
            'respondidas' => $respondidas,
            'total' => (int) $nivelamento->getAttribute('total_questoes'),
            'puladas' => count(array_filter($respostas, fn ($r) => ! empty($r['pulada']))),
            'pode_voltar' => $etapa === 'gramatica' && $respondidas > 0,
            'trocas_restantes' => $etapa === 'gramatica' ? $this->trocasRestantes($nivelamento) : 0,
            // Sem "correta" e sem o nível: o aluno não sabe em que nível está até o fim
            'questao' => $questao ? [
                'id' => (int) $questao->getKey(),
                'enunciado' => (string) $questao->getAttribute('enunciado'),
                'alternativas' => array_values((array) $questao->getAttribute('alternativas')),
            ] : null,
            'leitura' => $publico('leitura'),
            'escrita' => $publico('escrita'),
            'fala' => $publico('fala'),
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
