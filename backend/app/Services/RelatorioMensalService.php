<?php

namespace App\Services;

use App\Mail\RelatorioMensal;
use App\Models\Certificado;
use App\Models\EscritaTentativa;
use App\Models\PreferenciaUsuario;
use App\Models\PronunciaTentativa;
use App\Models\RespostaUsuario;
use App\Models\SessaoEstudo;
use App\Models\TrilhaProgresso;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Relatório mensal por e-mail com a evolução do aluno no mês anterior: tempo de estudo, cards
 * revisados, acertos, lições, escritas, pronúncia, nível atual e certificados do mês.
 *
 * Vai só para quem estudou no mês (sem atividade, nada de e-mail) e não desligou as
 * notificações nas preferências.
 */
class RelatorioMensalService
{
    /**
     * Envia o relatório do mês de $referencia (padrão: o mês passado). Devolve quantos enviou.
     */
    public function enviar(?CarbonImmutable $referencia = null): int
    {
        $inicio = ($referencia ?? CarbonImmutable::now()->subMonthNoOverflow())->startOfMonth();
        $fim = $inicio->endOfMonth();

        $enviados = 0;
        $desligados = PreferenciaUsuario::where('notificacoes_ativas', false)->pluck('usuario_id')->all();
        $ativos = RespostaUsuario::whereBetween('criado_em', [$inicio, $fim])->distinct()->pluck('usuario_id')
            ->merge(SessaoEstudo::whereBetween('criado_em', [$inicio, $fim])->distinct()->pluck('usuario_id'))
            ->unique()
            ->diff($desligados);

        foreach (User::whereIn('id', $ativos)->where('status', 'ativo')->get(['id', 'nome', 'email', 'nivel_cefr']) as $user) {
            $dados = $this->dados((int) $user->getKey(), $inicio, $fim) + [
                'nome' => (string) $user->getAttribute('nome'),
                'nivel' => $user->getAttribute('nivel_cefr'),
            ];
            try {
                Mail::to((string) $user->getAttribute('email'))->send(new RelatorioMensal($dados));
                $enviados++;
            } catch (\Throwable $e) {
                Log::error("Relatório mensal: falha ao enviar para o usuário {$user->getKey()}: {$e->getMessage()}");
            }
        }

        return $enviados;
    }

    /**
     * Números do mês de um aluno.
     *
     * @return array<string, mixed>
     */
    public function dados(int $usuarioId, CarbonImmutable $inicio, CarbonImmutable $fim): array
    {
        $periodo = [$inicio, $fim];
        $respostas = RespostaUsuario::where('usuario_id', $usuarioId)->whereBetween('criado_em', $periodo)->get(['tipo', 'correto']);
        $total = $respostas->count();
        $notasPronuncia = PronunciaTentativa::where('usuario_id', $usuarioId)->whereBetween('criado_em', $periodo)->pluck('nota');

        return [
            'mes' => $inicio->format('m/Y'),
            'minutos' => (int) round(SessaoEstudo::where('usuario_id', $usuarioId)->whereBetween('criado_em', $periodo)->sum('segundos') / 60),
            'cards_revisados' => $respostas->where('tipo', 'flashcard')->count(),
            'acerto' => $total > 0 ? (int) round($respostas->where('correto', true)->count() / $total * 100) : null,
            'licoes_concluidas' => TrilhaProgresso::where('usuario_id', $usuarioId)->whereBetween('concluida_em', $periodo)->count(),
            'escritas' => EscritaTentativa::where('usuario_id', $usuarioId)->whereBetween('criado_em', $periodo)->count(),
            'pronuncia_media' => $notasPronuncia->isNotEmpty() ? (int) round($notasPronuncia->avg()) : null,
            'certificados' => Certificado::where('usuario_id', $usuarioId)->whereBetween('emitido_em', $periodo)->pluck('codigo')->all(),
        ];
    }
}
