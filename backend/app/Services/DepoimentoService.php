<?php

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Models\Depoimento;
use App\Models\User;

/**
 * Depoimentos dos alunos para a página "Sobre". Cada aluno tem um depoimento (editar volta para
 * a moderação) e só os aprovados por um admin aparecem, com o primeiro nome e a inicial.
 */
class DepoimentoService
{
    private const MIN_CARACTERES = 20;

    private const MAX_CARACTERES = 500;

    /**
     * Aprovados, do mais recente para o mais antigo (página pública).
     *
     * @return list<array<string, mixed>>
     */
    public function publicos(int $limite = 30): array
    {
        $depoimentos = Depoimento::where('status', 'aprovado')->latest('moderado_em')->limit($limite)->get();
        $usuarios = User::whereIn('id', $depoimentos->pluck('usuario_id'))->get(['id', 'nome', 'nivel_cefr'])->keyBy('id');

        return $depoimentos->map(fn (Depoimento $d) => [
            'id' => (int) $d->getKey(),
            'nome' => self::nomeCurto((string) $usuarios->get($d->getAttribute('usuario_id'))?->getAttribute('nome')),
            'nivel' => $usuarios->get($d->getAttribute('usuario_id'))?->getAttribute('nivel_cefr'),
            'texto' => (string) $d->getAttribute('texto'),
            'nota' => (int) $d->getAttribute('nota'),
            'criado_em' => $d->getAttribute('criado_em')->toAtomString(),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function meu(int $usuarioId): ?array
    {
        $d = Depoimento::where('usuario_id', $usuarioId)->first();

        return $d ? $this->doDono($d) : null;
    }

    /**
     * @param  array<string, mixed>  $dados  { texto, nota }
     * @return array<string, mixed>
     */
    public function salvar(int $usuarioId, array $dados): array
    {
        $texto = trim(is_string($dados['texto'] ?? null) ? $dados['texto'] : '');
        $nota = is_numeric($dados['nota'] ?? null) ? (int) $dados['nota'] : 0;
        $erros = [];
        if (mb_strlen($texto) < self::MIN_CARACTERES || mb_strlen($texto) > self::MAX_CARACTERES) {
            $erros['texto'] = ['tamanho' => 'Escreva de '.self::MIN_CARACTERES.' a '.self::MAX_CARACTERES.' caracteres'];
        }
        if ($nota < 1 || $nota > 5) {
            $erros['nota'] = ['faixa' => 'Dê uma nota de 1 a 5'];
        }
        if ($erros) {
            throw new ValidationException('Revise o depoimento', $erros);
        }

        // Editar manda de novo para a moderação
        $d = Depoimento::updateOrCreate(['usuario_id' => $usuarioId], ['texto' => $texto, 'nota' => $nota, 'status' => 'pendente', 'moderado_em' => null]);

        return $this->doDono($d);
    }

    public function excluir(int $usuarioId): void
    {
        Depoimento::where('usuario_id', $usuarioId)->delete();
    }

    /**
     * Fila da moderação (admin).
     *
     * @return list<array<string, mixed>>
     */
    public function listar(mixed $status): array
    {
        $status = in_array($status, Depoimento::STATUS, true) ? $status : 'pendente';
        $depoimentos = Depoimento::where('status', $status)->latest('criado_em')->limit(100)->get();
        $usuarios = User::whereIn('id', $depoimentos->pluck('usuario_id'))->get(['id', 'nome', 'email'])->keyBy('id');

        return $depoimentos->map(fn (Depoimento $d) => $this->doDono($d) + [
            'nome' => (string) $usuarios->get($d->getAttribute('usuario_id'))?->getAttribute('nome'),
            'email' => (string) $usuarios->get($d->getAttribute('usuario_id'))?->getAttribute('email'),
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function moderar(int $id, mixed $status): array
    {
        if (! in_array($status, ['aprovado', 'recusado'], true)) {
            throw new ValidationException('Escolha aprovar ou recusar', ['status' => ['inList' => 'Use aprovado ou recusado']]);
        }
        $d = Depoimento::findOrFail($id);
        $d->forceFill(['status' => $status, 'moderado_em' => now()])->saveOrFail();

        return $this->doDono($d);
    }

    /**
     * "Ana Souza Lima" -> "Ana S."
     */
    public static function nomeCurto(string $nome): string
    {
        $partes = preg_split('/\s+/u', trim($nome)) ?: [];
        $primeiro = $partes[0] ?? '';
        $ultimo = count($partes) > 1 ? end($partes) : '';

        return trim($primeiro.($ultimo !== '' ? ' '.mb_strtoupper(mb_substr($ultimo, 0, 1)).'.' : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function doDono(Depoimento $d): array
    {
        return [
            'id' => (int) $d->getKey(),
            'texto' => (string) $d->getAttribute('texto'),
            'nota' => (int) $d->getAttribute('nota'),
            'status' => (string) $d->getAttribute('status'),
            'criado_em' => $d->getAttribute('criado_em')->toAtomString(),
        ];
    }
}
