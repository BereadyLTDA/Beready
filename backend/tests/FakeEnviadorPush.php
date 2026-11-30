<?php

namespace Tests;

use App\Contracts\EnviadorPushInterface;

/**
 * Envio de push falso: registra o que seria enviado; $expirados simula inscrições canceladas.
 */
class FakeEnviadorPush implements EnviadorPushInterface
{
    /**
     * @var list<array{inscricoes: list<array{endpoint: string, p256dh: string, auth: string}>, mensagem: array{titulo: string, corpo: string, url: string}}>
     */
    public array $enviados = [];

    /**
     * @var list<string>
     */
    public array $expirados = [];

    public function enviar(array $inscricoes, array $mensagem): array
    {
        $this->enviados[] = ['inscricoes' => $inscricoes, 'mensagem' => $mensagem];

        return array_values(array_intersect($this->expirados, array_column($inscricoes, 'endpoint')));
    }
}
