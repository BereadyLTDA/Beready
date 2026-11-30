<?php

namespace App\Http\Controllers;

use App\Services\NivelamentoService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NivelamentoController extends Controller
{
    public function __construct(private NivelamentoService $service) {}

    // POST /nivelamento/iniciar  { modo?, habilidades? } — começa (ou continua) o teste
    public function iniciar(Request $request): JsonResponse
    {
        try {
            $data = $this->requestData($request);

            return $this->jsonSuccess($this->service->iniciar($this->currentUserId(), $data['modo'] ?? null, $data['habilidades'] ?? null));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao iniciar o teste de nivelamento');
        }
    }

    // POST /nivelamento/{id}/responder — resposta da etapa atual (corrigida no servidor) e avança
    public function responder(Request $request, string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->responder($this->currentUserId(), (int) $id, $this->requestData($request)));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao registrar a resposta');
        }
    }

    // POST /nivelamento/{id}/voltar — desfaz a última resposta de gramática e volta para a questão dela
    public function voltar(string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->voltar($this->currentUserId(), (int) $id));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao voltar para a questão anterior');
        }
    }

    // POST /nivelamento/{id}/trocar  { motivo } — troca a questão atual por outra do mesmo nível
    public function trocar(Request $request, string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->trocar($this->currentUserId(), (int) $id, $this->requestData($request)['motivo'] ?? null));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao trocar a questão');
        }
    }

    // POST /nivelamento/{id}/pular-etapa — pula a fala (navegador sem reconhecimento de voz)
    public function pularEtapa(string $id): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->pularEtapa($this->currentUserId(), (int) $id));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao pular a etapa');
        }
    }

    // POST /nivelamento/usar-resultado — o nível volta a ser o do último teste (depois de declarar outro)
    public function usarResultado(UserService $users): JsonResponse
    {
        try {
            $this->service->usarUltimoResultado($this->currentUserId());

            return $this->jsonSuccess($users->getUserById($this->currentUserId()), 'Seu nível voltou a ser o do teste');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao usar o resultado do teste');
        }
    }

    // GET /nivelamento/resultado — último resultado (data = null se nunca fez)
    public function resultado(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->resultado($this->currentUserId()));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar o resultado do nivelamento');
        }
    }

    // GET /admin/nivelamento/questoes-trocadas — questões mais trocadas, por motivo (admin)
    public function questoesTrocadas(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->questoesMaisTrocadas());
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar as questões trocadas');
        }
    }
}
