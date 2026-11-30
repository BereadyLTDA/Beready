<?php

namespace App\Http\Controllers;

use App\Services\ConquistaService;
use App\Services\FlashcardService;
use App\Services\NivelamentoService;
use App\Services\ProgressoService;
use Illuminate\Http\JsonResponse;

/**
 * Tudo o que o dashboard mostra numa chamada só: progresso, revisões pendentes, meta do dia e
 * nivelamento. Antes eram quatro requisições (oito, com a verificação de CORS de cada uma).
 */
class DashboardController extends Controller
{
    public function __construct(
        private ProgressoService $progresso,
        private FlashcardService $flashcards,
        private ConquistaService $conquistas,
        private NivelamentoService $nivelamento,
    ) {}

    // GET /dashboard/resumo — sempre do usuário autenticado
    public function resumo(): JsonResponse
    {
        try {
            $id = $this->currentUserId();

            return $this->jsonSuccess([
                'progresso' => $this->progresso->getResumo($id),
                'revisoes_pendentes' => $this->flashcards->getDevidos($id, 1)['total'],
                'meta_diaria' => $this->conquistas->metaDiaria($id),
                'nivelamento' => $this->nivelamento->resultado($id),
            ]);
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar o dashboard');
        }
    }
}
