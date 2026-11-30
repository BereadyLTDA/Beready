<?php

namespace App\Services;

use App\Contracts\EnviadorPushInterface;
use App\Exceptions\ValidationException;
use App\Models\PreferenciaUsuario;
use App\Models\PushInscricao;

/**
 * Notificações no navegador: inscrições de cada aparelho do aluno e o lembrete da meta do dia.
 */
class PushService
{
    public function __construct(
        private EnviadorPushInterface $enviador,
        private ConquistaService $conquistas,
    ) {}

    /** Chave pública VAPID para o navegador se inscrever (null = push não configurado) */
    public function chavePublica(): ?string
    {
        $chave = (string) config('beready.push.publica');

        return $chave !== '' ? $chave : null;
    }

    /**
     * @param  array<string, mixed>  $dados  { endpoint, keys: { p256dh, auth } }
     */
    public function inscrever(int $usuarioId, array $dados): void
    {
        $endpoint = is_string($dados['endpoint'] ?? null) ? $dados['endpoint'] : '';
        $p256dh = is_string($dados['keys']['p256dh'] ?? null) ? $dados['keys']['p256dh'] : '';
        $auth = is_string($dados['keys']['auth'] ?? null) ? $dados['keys']['auth'] : '';
        if (! str_starts_with($endpoint, 'https://') || mb_strlen($endpoint) > 1000 || $p256dh === '' || $auth === '' || mb_strlen($p256dh) > 200 || mb_strlen($auth) > 100) {
            throw new ValidationException('Inscrição de notificação inválida', ['endpoint' => ['formato' => 'Envie a inscrição do PushManager']]);
        }

        // O mesmo navegador pode passar a ser de outra conta (logout e login com outro usuário)
        PushInscricao::updateOrCreate(['endpoint' => $endpoint], ['usuario_id' => $usuarioId, 'p256dh' => $p256dh, 'auth' => $auth]);
    }

    public function cancelar(int $usuarioId, mixed $endpoint): void
    {
        PushInscricao::where('usuario_id', $usuarioId)->where('endpoint', (string) $endpoint)->delete();
    }

    /**
     * Envia para todos os aparelhos do aluno. Devolve em quantos aparelhos tentou.
     */
    public function notificar(int $usuarioId, string $titulo, string $corpo, string $url): int
    {
        $inscricoes = PushInscricao::where('usuario_id', $usuarioId)->get(['endpoint', 'p256dh', 'auth'])
            ->map(fn (PushInscricao $i) => ['endpoint' => (string) $i->getAttribute('endpoint'), 'p256dh' => (string) $i->getAttribute('p256dh'), 'auth' => (string) $i->getAttribute('auth')])
            ->all();
        if ($inscricoes === []) {
            return 0;
        }

        $expirados = $this->enviador->enviar($inscricoes, ['titulo' => $titulo, 'corpo' => $corpo, 'url' => $url]);
        if ($expirados !== []) {
            PushInscricao::whereIn('endpoint', $expirados)->delete();
        }

        return count($inscricoes);
    }

    /**
     * Lembrete da meta do dia: para quem tem notificação no navegador, não desligou as
     * notificações e ainda não bateu a meta de hoje. Devolve quantos alunos foram avisados.
     */
    public function lembrarMetaDoDia(): int
    {
        $avisados = 0;
        $usuarios = PushInscricao::query()->distinct()->pluck('usuario_id');
        foreach ($usuarios as $usuarioId) {
            $ativas = PreferenciaUsuario::where('usuario_id', $usuarioId)->value('notificacoes_ativas');
            if ($ativas === false) {
                continue;
            }
            $meta = $this->conquistas->metaDiaria((int) $usuarioId);
            $faltam = (int) $meta['meta'] - (int) $meta['feitos_hoje'];
            if ($faltam <= 0) {
                continue;
            }
            $this->notificar(
                (int) $usuarioId,
                'BeReady',
                $faltam === 1 ? 'Falta 1 card para a sua meta de hoje.' : "Faltam {$faltam} cards para a sua meta de hoje.",
                rtrim((string) config('beready.frontend_url'), '/').'/flashcards/revisao',
            );
            $avisados++;
        }

        return $avisados;
    }
}
