<?php

namespace App\Http\Controllers;

use App\Services\EscritaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EscritaController extends Controller
{
    public function __construct(private EscritaService $service) {}

    // GET /escrita — últimas tentativas e quantas correções restam hoje
    public function index(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->historico($this->currentUserId()));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar as escritas');
        }
    }

    // GET /escrita/tarefa?nivel=B1 — uma tarefa do nível (padrão: o do aluno)
    public function tarefa(Request $request): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->tarefa($this->currentUserId(), $request->query('nivel')));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao sortear a tarefa');
        }
    }

    // POST /escrita  { tarefa_id, texto } — correção pela IA
    public function enviar(Request $request): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->enviar($this->currentUserId(), $this->requestData($request)));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao corrigir o texto');
        }
    }
}
