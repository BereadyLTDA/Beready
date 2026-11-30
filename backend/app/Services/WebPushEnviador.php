<?php

namespace App\Services;

use App\Contracts\EnviadorPushInterface;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Web Push com as chaves VAPID de config('beready.push') (gere com php artisan beready:vapid).
 * Sem as chaves configuradas, não envia nada (as notificações por e-mail continuam).
 */
class WebPushEnviador implements EnviadorPushInterface
{
    public function enviar(array $inscricoes, array $mensagem): array
    {
        $publica = (string) config('beready.push.publica');
        $privada = (string) config('beready.push.privada');
        if ($publica === '' || $privada === '' || $inscricoes === []) {
            return [];
        }

        $webPush = new WebPush(['VAPID' => [
            'subject' => (string) config('beready.push.assunto'),
            'publicKey' => $publica,
            'privateKey' => $privada,
        ]], ['TTL' => 12 * 3600]);

        $payload = (string) json_encode($mensagem, JSON_UNESCAPED_UNICODE);
        foreach ($inscricoes as $i) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $i['endpoint'],
                'publicKey' => $i['p256dh'],
                'authToken' => $i['auth'],
            ]), $payload);
        }

        $expirados = [];
        foreach ($webPush->flush() as $relatorio) {
            if ($relatorio->isSubscriptionExpired()) {
                $expirados[] = $relatorio->getEndpoint();
            } elseif (! $relatorio->isSuccess()) {
                Log::warning('Web Push falhou: '.$relatorio->getReason());
            }
        }

        return $expirados;
    }
}
