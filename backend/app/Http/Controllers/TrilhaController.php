<?php

namespace App\Http\Controllers;

use App\Services\TrilhaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrilhaController extends Controller
{
    public function __construct(private TrilhaService $service) {}

    // GET /trilha — níveis, o que está liberado e o progresso de cada lição
    public function index(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->visaoGeral($this->currentUserId()));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar a trilha');
        }
    }

    // GET /trilha/licoes/{id} — explicação e exercícios (sem o gabarito)
    public function licao(string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->licao($this->currentUserId(), (int) $id));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar a lição');
        }
    }

    // POST /trilha/licoes/{id}/responder  { respostas: [...] }
    public function responder(Request $request, string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->responder($this->currentUserId(), (int) $id, $this->requestData($request)['respostas'] ?? null));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao corrigir a lição');
        }
    }
}
