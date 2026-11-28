<?php

namespace App\Http\Controllers;

use App\Models\PreferenciaUsuario;
use App\Services\ConquistaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PreferenciasController extends Controller
{
    /**
     * Preferências de quem nunca salvou nenhuma.
     */
    private const PADRAO = [
        'tema' => 'claro',
        'modo_daltonico' => false,
        'notificacoes_ativas' => true,
        'som_ativo' => true,
        'traducao_automatica' => true,
        'preferencia_dificuldade' => 'adaptativo',
        'meta_diaria_minutos' => 30,
        'sotaque' => 'en-US',
    ];

    /** Sotaques oferecidos para ouvir as frases em inglês */
    public const SOTAQUES = ['en-US', 'en-GB'];

    private const CAMPOS = [
        'tema', 'modo_daltonico', 'notificacoes_ativas', 'som_ativo',
        'traducao_automatica', 'preferencia_dificuldade', 'meta_diaria_minutos', 'meta_diaria_cards', 'sotaque',
    ];

    // GET /preferencias/usuario/{usuarioId}
    public function getByUsuario(string $usuarioId): JsonResponse
    {
        try {
            if (! $this->canAccessUser((int) $usuarioId)) {
                return $this->jsonError('Acesso negado', 403);
            }

            $preferencias = PreferenciaUsuario::where('usuario_id', (int) $usuarioId)->first();

            return $this->jsonSuccess($preferencias?->toArray() ?? ['usuario_id' => (int) $usuarioId] + self::PADRAO);
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao carregar preferências');
        }
    }

    // POST /preferencias — sempre do usuário autenticado (usuario_id do corpo é ignorado)
    public function save(Request $request): JsonResponse
    {
        try {
            $usuarioId = $this->currentUserId();
            $data = array_intersect_key($this->requestData($request), array_flip(self::CAMPOS));
            if (isset($data['meta_diaria_cards']) && ! in_array((int) $data['meta_diaria_cards'], ConquistaService::METAS_PERMITIDAS, true)) {
                return $this->jsonError('Meta diária inválida', 422, [
                    'meta_diaria_cards' => ['inList' => 'Use: '.implode(', ', ConquistaService::METAS_PERMITIDAS)],
                ]);
            }

            if (isset($data['sotaque']) && ! in_array($data['sotaque'], self::SOTAQUES, true)) {
                return $this->jsonError('Sotaque inválido', 422, [
                    'sotaque' => ['inList' => 'Use: '.implode(', ', self::SOTAQUES)],
                ]);
            }

            $preferencias = PreferenciaUsuario::firstOrNew(['usuario_id' => $usuarioId]);
            $preferencias->fill($data + ['usuario_id' => $usuarioId])->saveOrFail();

            return $this->jsonSuccess($preferencias->toArray(), 'Preferências salvas com sucesso');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao salvar preferências');
        }
    }
}
