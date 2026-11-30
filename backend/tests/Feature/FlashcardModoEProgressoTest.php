<?php

namespace Tests\Feature;

use App\Models\Certificado;
use App\Models\EscritaTentativa;
use App\Models\SessaoEstudo;
use App\Models\TrilhaLicao;
use App\Models\TrilhaProgresso;
use App\Models\User;
use Tests\ApiTestCase;

/**
 * Modo de estudo do flashcard (virar, escrever, falar) e o histórico do progresso com trilha,
 * escrita, certificados e tempo por atividade.
 */
class FlashcardModoEProgressoTest extends ApiTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser();
        $this->actingAs($this->user);
    }

    public function test_flashcard_guarda_o_modo_de_estudo_e_vem_virar_por_padrao(): void
    {
        $this->postJson('/flashcards', ['frente' => 'Hello', 'verso' => 'Olá']);
        $this->assertResponseCode(201);
        $this->assertSame('virar', $this->responseJson()['data']['modo_estudo']);

        $this->postJson('/flashcards', ['frente' => 'Olá', 'verso' => 'Hello', 'modo_estudo' => 'falar']);
        $this->assertResponseCode(201);
        $id = $this->responseJson()['data']['id'];
        $this->assertSame('falar', $this->responseJson()['data']['modo_estudo']);

        $this->putJson("/flashcards/edit/{$id}", ['modo_estudo' => 'escrever']);
        $this->assertResponseOk();
        $this->assertSame('escrever', $this->responseJson()['data']['modo_estudo']);

        // A lista e a fila de revisão trazem o modo
        $this->getJson('/flashcards');
        $this->assertEqualsCanonicalizing(['virar', 'escrever'], array_column($this->responseJson()['data'], 'modo_estudo'));
        $this->getJson('/flashcards/revisao');
        $this->assertEqualsCanonicalizing(['virar', 'escrever'], array_column($this->responseJson()['data']['flashcards'], 'modo_estudo'));
    }

    public function test_modo_de_estudo_invalido_responde400(): void
    {
        $this->postJson('/flashcards', ['frente' => 'Hello', 'verso' => 'Olá', 'modo_estudo' => 'cantar']);
        $this->assertResponseCode(400);
    }

    public function test_historico_traz_trilha_escrita_certificados_e_tempo_por_atividade(): void
    {
        $licoes = TrilhaLicao::where('nivel', 'A1')->orderBy('ordem')->take(2)->get();
        foreach ($licoes as $i => $licao) {
            TrilhaProgresso::create([
                'usuario_id' => $this->user->id,
                'licao_id' => $licao->id,
                'melhor_nota' => $i === 0 ? 100 : 50,
                'tentativas' => 1,
                'concluida_em' => $i === 0 ? now() : null,
            ]);
        }
        EscritaTentativa::create(['usuario_id' => $this->user->id, 'nivel_tarefa' => 'A2', 'enunciado' => 'x', 'texto' => 'y', 'nivel' => 'A2', 'correcoes' => [], 'estimado' => false, 'criado_em' => now()->subDay()]);
        EscritaTentativa::create(['usuario_id' => $this->user->id, 'nivel_tarefa' => 'B1', 'enunciado' => 'x', 'texto' => 'y', 'nivel' => 'B1', 'correcoes' => [], 'estimado' => false, 'criado_em' => now()]);
        SessaoEstudo::create(['usuario_id' => $this->user->id, 'segundos' => 600, 'atividade' => 'trilha']);
        SessaoEstudo::create(['usuario_id' => $this->user->id, 'segundos' => 300, 'atividade' => 'escrita']);
        SessaoEstudo::create(['usuario_id' => $this->user->id, 'segundos' => 120, 'atividade' => null]);
        Certificado::create(['codigo' => 'BR-TEST-0001', 'usuario_id' => $this->user->id, 'tipo' => 'trilha', 'nivel' => 'A1', 'dados' => ['nome' => 'X']]);

        $this->getJson('/progresso/historico');
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];

        $this->assertSame(1, $data['trilha']['concluidas']);
        $this->assertSame(36, $data['trilha']['total']);
        $a1 = collect($data['trilha']['por_nivel'])->firstWhere('nivel', 'A1');
        $this->assertSame(['nivel' => 'A1', 'concluidas' => 1, 'total' => 6], $a1);

        $this->assertSame(2, $data['escrita']['textos']);
        $this->assertSame('B1', $data['escrita']['ultimo_nivel']);
        $this->assertSame(2, array_sum(array_column($data['escrita']['por_semana'], 'textos')));

        $minutos = array_column($data['tempo_por_atividade'], 'minutos', 'atividade');
        $this->assertSame(10, $minutos['trilha']);
        $this->assertSame(5, $minutos['escrita']);
        $this->assertSame(2, $minutos['outros']);
        $this->assertSame(0, $minutos['flashcards']);

        $this->assertSame(1, $data['certificados']);
    }
}
