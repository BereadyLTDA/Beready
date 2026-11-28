<?php

namespace Tests\Feature;

use App\Models\SessaoEstudo;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\ApiTestCase;

/**
 * Tempo de estudo por semana (cada trecho guardado com a data) e sotaque preferido para ouvir.
 */
class TempoDeEstudoESotaqueTest extends ApiTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser();
        $this->actingAs($this->user);
    }

    public function test_cada_trecho_de_estudo_fica_guardado_com_a_atividade_e_soma_no_total(): void
    {
        $this->postJson('/progresso/incrementar-tempo', ['segundos' => 120, 'atividade' => 'flashcards']);
        $this->assertResponseOk();
        $this->postJson('/progresso/incrementar-tempo', ['segundos' => 60, 'atividade' => 'pronuncia']);
        // Atividade desconhecida não impede de contar o tempo
        $this->postJson('/progresso/incrementar-tempo', ['segundos' => 30, 'atividade' => 'outra']);
        $this->assertResponseOk();

        $this->assertSame(210, (int) $this->responseJson()['data']['tempo_total_estudo']);
        $sessoes = SessaoEstudo::where('usuario_id', $this->user->id)->orderBy('id')->get();
        $this->assertSame([120, 60, 30], $sessoes->pluck('segundos')->all());
        $this->assertSame(['flashcards', 'pronuncia', null], $sessoes->pluck('atividade')->all());
    }

    public function test_tempo_invalido_nao_e_guardado(): void
    {
        $this->postJson('/progresso/incrementar-tempo', ['segundos' => 0]);
        $this->assertSame(0, SessaoEstudo::count());
    }

    public function test_historico_traz_os_minutos_por_semana_so_do_aluno(): void
    {
        $hoje = Carbon::today()->setTime(10, 0);
        $sessao = fn (int $segundos, Carbon $quando, ?int $usuarioId = null) => $this->insert(SessaoEstudo::class, [
            'usuario_id' => $usuarioId ?? $this->user->id,
            'segundos' => $segundos,
            'criado_em' => $quando->format('Y-m-d H:i:s'),
        ]);
        $sessao(600, $hoje);
        $sessao(330, $hoje);
        $sessao(1200, $hoje->copy()->subWeeks(2));
        // Fora das 12 semanas e de outro aluno: não entram
        $sessao(9999, $hoje->copy()->subWeeks(20));
        $sessao(9999, $hoje, $this->createUser()->id);

        $this->getJson('/progresso/historico');

        $this->assertResponseOk();
        $semanas = array_column($this->responseJson()['data']['tempo_por_semana'], 'minutos', 'semana');
        $this->assertCount(12, $semanas);
        $this->assertSame(16, $semanas[$hoje->copy()->startOfWeek()->toDateString()]);
        $this->assertSame(20, $semanas[$hoje->copy()->subWeeks(2)->startOfWeek()->toDateString()]);
        $this->assertSame(36, array_sum($semanas));
    }

    public function test_sessoes_entram_na_exportacao_dos_dados(): void
    {
        $this->postJson('/progresso/incrementar-tempo', ['segundos' => 90, 'atividade' => 'quiz']);

        $this->getJson('/users/me/exportar');

        $this->assertSame([90], array_column($this->responseJson()['data']['sessoes_estudo'], 'segundos'));
    }

    public function test_sotaque_padrao_e_americano_e_so_aceita_os_da_lista(): void
    {
        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame('en-US', $this->responseJson()['data']['sotaque']);

        $this->postJson('/preferencias', ['sotaque' => 'en-GB']);
        $this->assertResponseOk();
        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame('en-GB', $this->responseJson()['data']['sotaque']);

        $this->postJson('/preferencias', ['sotaque' => 'pt-BR']);
        $this->assertResponseCode(422);
        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame('en-GB', $this->responseJson()['data']['sotaque']);
    }
}
