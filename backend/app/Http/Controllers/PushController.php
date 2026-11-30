<?php

namespace App\Http\Controllers;

use App\Services\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushController extends Controller
{
    public function __construct(private PushService $service) {}

    // GET /push/chave — chave pública VAPID (null = notificação no navegador não configurada)
    public function chave(): JsonResponse
    {
        return $this->jsonSuccess(['chave_publica' => $this->service->chavePublica()]);
    }

    // POST /push/inscricao  { endpoint, keys: { p256dh, auth } } — a inscrição do PushManager
    public function inscrever(Request $request): JsonResponse
    {
        try {
            $this->service->inscrever($this->currentUserId(), $this->requestData($request));

            return $this->jsonSuccess(null, 'Notificações ativadas neste navegador');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao ativar as notificações');
        }
    }

    // DELETE /push/inscricao  { endpoint }
    public function cancelar(Request $request): JsonResponse
    {
        try {
            $this->service->cancelar($this->currentUserId(), $this->requestData($request)['endpoint'] ?? '');

            return $this->jsonSuccess(null, 'Notificações desativadas neste navegador');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao desativar as notificações');
        }
    }
}
