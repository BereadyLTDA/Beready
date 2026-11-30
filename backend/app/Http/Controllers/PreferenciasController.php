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
        'tutoriais_vistos' => [],
        'erros_viram_flashcards' => true,
    ];

    /** Sotaques oferecidos para ouvir as frases em inglês */
    public const SOTAQUES = ['en-US', 'en-GB'];

    private const CAMPOS = [
        'tema', 'modo_daltonico', 'notificacoes_ativas', 'som_ativo',
        'traducao_automatica', 'preferencia_dificuldade', 'meta_diaria_minutos', 'meta_diaria_cards', 'sotaque', 'erros_viram_flashcards',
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

    // POST /preferencias/tutoriais  { tela } — marca o tutorial da tela como visto
    public function marcarTutorial(Request $request): JsonResponse
    {
        $tela = $this->requestData($request)['tela'] ?? null;
        if (! is_string($tela) || ! preg_match('/^[a-z][a-z0-9-]{0,39}$/', $tela)) {
            return $this->jsonError('Tela inválida', 422, ['tela' => ['formato' => 'Use o nome da rota (ex.: dashboard)']]);
        }

        try {
            $preferencias = PreferenciaUsuario::firstOrNew(['usuario_id' => $this->currentUserId()]);
            $vistos = array_values(array_unique([...(array) ($preferencias->getAttribute('tutoriais_vistos') ?? []), $tela]));
            // Teto de segurança: o app tem cerca de 25 telas com tutorial
            $preferencias->forceFill(['tutoriais_vistos' => array_slice($vistos, -100)])->saveOrFail();

            return $this->jsonSuccess(['tutoriais_vistos' => $preferencias->getAttribute('tutoriais_vistos')]);
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao salvar o tutorial');
        }
    }

    // DELETE /preferencias/tutoriais — mostra os tutoriais de novo em todas as telas
    public function reverTutoriais(): JsonResponse
    {
        try {
            PreferenciaUsuario::where('usuario_id', $this->currentUserId())->update(['tutoriais_vistos' => '[]']);

            return $this->jsonSuccess(['tutoriais_vistos' => []], 'Os tutoriais vão aparecer de novo');
        } catch (\Exception $e) {
            return $this->errorResponse($e, 'Erro ao reiniciar os tutoriais');
        }
    }
}
