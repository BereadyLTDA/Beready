<?php

namespace App\Contracts;

/**
 * Envio de notificações no navegador (Web Push). A implementação de produção é o WebPushEnviador;
 * os testes usam um fake (mockService).
 */
interface EnviadorPushInterface
{
    /**
     * Envia a mesma mensagem para várias inscrições. Devolve os endpoints que não valem mais
     * (o navegador cancelou a inscrição), para serem apagados.
     *
     * @param  list<array{endpoint: string, p256dh: string, auth: string}>  $inscricoes
     * @param  array{titulo: string, corpo: string, url: string}  $mensagem
     * @return list<string>
     */
    public function enviar(array $inscricoes, array $mensagem): array;
}
