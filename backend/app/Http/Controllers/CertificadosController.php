<?php

namespace App\Http\Controllers;

use App\Services\CertificadoService;
use Illuminate\Http\JsonResponse;

class CertificadosController extends Controller
{
    public function __construct(private CertificadoService $service) {}

    // GET /certificados — certificados do aluno autenticado
    public function index(): JsonResponse
    {
        try {
            return $this->jsonSuccess($this->service->doUsuario($this->currentUserId()));
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar os certificados');
        }
    }

    // GET /certificados/verificar/{codigo} — pública: qualquer pessoa confere um certificado pelo código
    public function verificar(string $codigo): JsonResponse
    {
        try {
            $certificado = $this->service->verificar($codigo);

            return $certificado
                ? $this->jsonSuccess($certificado)
                : $this->jsonError('Certificado não encontrado', 404);
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao verificar o certificado');
        }
    }
}
