<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\ApiTestCase;

/**
 * GET /dashboard/resumo: os dados do dashboard numa chamada, sempre do aluno autenticado.
 */
class DashboardResumoTest extends ApiTestCase
{
    public function test_resumo_traz_progresso_revisoes_meta_e_nivelamento_do_aluno(): void
    {
        $user = $this->createUser();
        $outro = $this->createUser();
        $this->actingAs($user);
        $card = fn (int $dono, ?string $proxima) => $this->insert('Flashcards', ['usuario_id' => $dono, 'frente' => 'a', 'verso' => 'b', 'proxima_revisao' => $proxima]);
        $ontem = Carbon::yesterday()->format('Y-m-d H:i:s');
        $card($user->id, $ontem);
        $card($user->id, $ontem);
        $card($user->id, Carbon::tomorrow()->addDay()->format('Y-m-d H:i:s'));
        // Cards vencidos de outro aluno não contam
        $card($outro->id, $ontem);

        $this->getJson('/dashboard/resumo');

        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertSame(2, $data['revisoes_pendentes']);
        $this->assertArrayHasKey('sequencia_atual', $data['progresso']);
        $this->assertArrayHasKey('meta', $data['meta_diaria']);
        $this->assertNull($data['nivelamento']);
    }

    public function test_resumo_exige_login(): void
    {
        $this->getJson('/dashboard/resumo');
        $this->assertResponseCode(401);
    }
}
