<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RelatorioMensal extends Mailable
{
    /**
     * @param  array<string, mixed>  $dados  números do mês (RelatorioMensalService::dados) + nome e nível
     */
    public function __construct(public array $dados) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Seu mês no BeReady ('.$this->dados['mes'].')');
    }

    public function content(): Content
    {
        $base = rtrim((string) config('beready.frontend_url'), '/');

        return new Content(
            view: 'emails.relatorio-mensal',
            with: $this->dados + [
                'link' => $base.'/progresso',
                'certificadoBase' => $base.'/certificados/',
                'preferencias' => $base.'/preferencias',
            ],
        );
    }
}
