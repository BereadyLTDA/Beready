<?php

namespace Tests\Feature;

use App\Contracts\EnviadorPushInterface;
use App\Contracts\GeradorTextoInterface;
use App\Exceptions\GeracaoException;
use App\Mail\RelatorioMensal;
use App\Models\Depoimento;
use App\Models\Flashcard;
use App\Models\PushInscricao;
use App\Models\SessaoEstudo;
use App\Models\User;
use App\Services\RelatorioMensalService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\ApiTestCase;
use Tests\FakeEnviadorPush;
use Tests\FakeGeradorTexto;

/**
 * Escrita corrigida pela IA, depoimentos (moderação), notificação no navegador e relatório mensal.
 */
class EscritaDepoimentosPushRelatorioTest extends ApiTestCase
{
    private User $user;

    private FakeGeradorTexto $ia;

    private FakeEnviadorPush $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser('user', ['nome' => 'Ana Souza Lima', 'nivel_cefr' => 'B1']);
        $this->actingAs($this->user);
        $this->ia = new FakeGeradorTexto;
        $this->mockService(GeradorTextoInterface::class, fn () => $this->ia);
        $this->push = new FakeEnviadorPush;
        $this->mockService(EnviadorPushInterface::class, fn () => $this->push);
    }

    private function texto(): string
    {
        return trim(str_repeat('I goed to school yesterday and I learned many new words with my friends. ', 4));
    }

    // -------------------------------------------------------------------------- escrita

    public function test_escrita_corrigida_pela_ia_com_correcoes_que_viram_cards(): void
    {
        $this->getJson('/escrita/tarefa');
        $this->assertResponseOk();
        $tarefa = $this->responseJson()['data'];
        $this->assertSame('B1', $tarefa['nivel']);

        $this->postJson('/escrita', ['tarefa_id' => $tarefa['id'], 'texto' => 'Too short.']);
        $this->assertResponseCode(422);

        $this->postJson('/escrita', ['tarefa_id' => $tarefa['id'], 'texto' => $this->texto()]);
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertSame('B2', $data['nivel']);
        $this->assertSame('I went to school', $data['correcoes'][0]['sugestao']);
        $this->assertSame(1, $data['flashcards_criados']);
        $this->assertSame(9, $data['restantes_hoje']);
        $this->assertSame('I goed to school', Flashcard::where('usuario_id', $this->user->id)->value('frente'));

        $this->getJson('/escrita');
        $this->assertCount(1, $this->responseJson()['data']['tentativas']);
    }

    public function test_escrita_tem_limite_diario_e_estimativa_sem_ia(): void
    {
        config(['beready.escrita.limite_diario' => 1]);
        $this->ia->falha = GeracaoException::indisponivel();
        $this->getJson('/escrita/tarefa?nivel=A2');
        $tarefa = $this->responseJson()['data'];

        $this->postJson('/escrita', ['tarefa_id' => $tarefa['id'], 'texto' => $this->texto()]);
        $this->assertResponseOk();
        $this->assertTrue($this->responseJson()['data']['estimado']);
        $this->assertSame([], $this->responseJson()['data']['correcoes']);

        $this->postJson('/escrita', ['tarefa_id' => $tarefa['id'], 'texto' => $this->texto()]);
        $this->assertResponseCode(422);
    }

    // ---------------------------------------------------------------------- depoimentos

    public function test_depoimento_so_aparece_depois_de_aprovado(): void
    {
        $this->postJson('/depoimentos/meu', ['texto' => 'Curto', 'nota' => 9]);
        $this->assertResponseCode(422);

        $this->postJson('/depoimentos/meu', ['texto' => 'O teste de nivelamento me ajudou muito a estudar.', 'nota' => 5]);
        $this->assertResponseOk();
        $this->assertSame('pendente', $this->responseJson()['data']['status']);

        $this->withBearer(null);
        $this->getJson('/depoimentos');
        $this->assertSame([], $this->responseJson()['data']);

        // Usuário comum não modera
        $this->actingAs($this->user);
        $id = Depoimento::firstOrFail()->id;
        $this->postJson("/admin/depoimentos/{$id}/moderar", ['status' => 'aprovado']);
        $this->assertResponseCode(403);

        $this->actingAs($this->createUser('admin'));
        $this->getJson('/admin/depoimentos');
        $this->assertSame('Ana Souza Lima', $this->responseJson()['data'][0]['nome']);
        $this->postJson("/admin/depoimentos/{$id}/moderar", ['status' => 'aprovado']);
        $this->assertResponseOk();

        $this->withBearer(null);
        $this->getJson('/depoimentos');
        $publico = $this->responseJson()['data'][0];
        // Só o primeiro nome e a inicial; sem e-mail
        $this->assertSame(['nome' => 'Ana L.', 'nivel' => 'B1', 'nota' => 5], array_intersect_key($publico, array_flip(['nome', 'nivel', 'nota'])));
        $this->assertArrayNotHasKey('email', $publico);
    }

    // ------------------------------------------------------------------------------ push

    public function test_inscricao_no_navegador_e_lembrete_da_meta(): void
    {
        $this->postJson('/push/inscricao', ['endpoint' => 'http://inseguro', 'keys' => ['p256dh' => 'x', 'auth' => 'y']]);
        $this->assertResponseCode(422);

        $inscricao = ['endpoint' => 'https://push.example/abc', 'keys' => ['p256dh' => 'chave', 'auth' => 'segredo']];
        $this->postJson('/push/inscricao', $inscricao);
        $this->assertResponseOk();
        $this->postJson('/push/inscricao', $inscricao);
        $this->assertSame(1, PushInscricao::count());

        $this->artisan('beready:lembrete-meta')->assertSuccessful();
        $this->assertCount(1, $this->push->enviados);
        $this->assertStringContainsString('meta de hoje', $this->push->enviados[0]['mensagem']['corpo']);

        // Inscrição cancelada pelo navegador é apagada no envio seguinte
        $this->push->expirados = ['https://push.example/abc'];
        $this->artisan('beready:lembrete-meta')->assertSuccessful();
        $this->assertSame(0, PushInscricao::count());
    }

    public function test_quem_desligou_as_notificacoes_nao_recebe_push(): void
    {
        $this->postJson('/push/inscricao', ['endpoint' => 'https://push.example/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']]);
        $this->postJson('/preferencias', ['notificacoes_ativas' => false]);

        $this->artisan('beready:lembrete-meta')->assertSuccessful();
        $this->assertSame([], $this->push->enviados);

        $this->deleteJson('/push/inscricao', ['endpoint' => 'https://push.example/x']);
        $this->assertResponseOk();
        $this->assertSame(0, PushInscricao::count());
    }

    // ------------------------------------------------------------------- relatório mensal

    public function test_relatorio_mensal_vai_so_para_quem_estudou_e_nao_desligou(): void
    {
        Mail::fake();
        $mesPassado = CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth()->addDays(3);
        $this->insert('RespostasUsuario', ['usuario_id' => $this->user->id, 'tipo' => 'flashcard', 'referencia_id' => 1, 'correto' => true, 'criado_em' => $mesPassado->format('Y-m-d H:i:s')]);
        $this->insert(SessaoEstudo::class, ['usuario_id' => $this->user->id, 'segundos' => 1800, 'criado_em' => $mesPassado->format('Y-m-d H:i:s')]);

        $desligado = $this->createUser();
        $this->insert('RespostasUsuario', ['usuario_id' => $desligado->id, 'tipo' => 'flashcard', 'referencia_id' => 1, 'correto' => true, 'criado_em' => $mesPassado->format('Y-m-d H:i:s')]);
        $this->insert('PreferenciasUsuario', ['usuario_id' => $desligado->id, 'notificacoes_ativas' => false]);
        $this->createUser(); // sem atividade

        $this->assertSame(1, app(RelatorioMensalService::class)->enviar());
        Mail::assertSent(RelatorioMensal::class, fn (RelatorioMensal $m) => $m->hasTo($this->user->email)
            && $m->dados['minutos'] === 30 && $m->dados['cards_revisados'] === 1 && $m->dados['acerto'] === 100);
        Mail::assertSent(RelatorioMensal::class, 1);
    }
}
