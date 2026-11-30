<?php

namespace App\Http\Controllers;

use App\Services\DepoimentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepoimentosController extends Controller
{
    public function __construct(private DepoimentoService $service) {}

    // GET /depoimentos — pública: os aprovados (página "Sobre")
    public function publicos(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->publicos());
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar os depoimentos');
        }
    }

    // GET /depoimentos/meu
    public function meu(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->meu($this->currentUserId()));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar o depoimento');
        }
    }

    // POST /depoimentos/meu  { texto, nota } — cria ou edita (volta para a moderação)
    public function salvar(Request $request): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->salvar($this->currentUserId(), $this->requestData($request)), 'Depoimento enviado para aprovação');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao salvar o depoimento');
        }
    }

    // DELETE /depoimentos/meu
    public function excluir(): JsonResponse
    {
        try {
            $this->service->excluir($this->currentUserId());

            return $this->jsonSuccess(null, 'Depoimento excluído');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao excluir o depoimento');
        }
    }

    // GET /admin/depoimentos?status=pendente
    public function listar(Request $request): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->listar($request->query('status')));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar os depoimentos');
        }
    }

    // POST /admin/depoimentos/{id}/moderar  { status: aprovado | recusado }
    public function moderar(Request $request, string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->moderar((int) $id, $this->requestData($request)['status'] ?? null));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao moderar o depoimento');
        }
    }
}
