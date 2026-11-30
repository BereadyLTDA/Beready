<?php

namespace Tests\Feature;

use App\Models\Certificado;
use App\Models\Nivelamento;
use App\Models\NivelamentoQuestao;
use App\Models\User;
use Tests\ApiTestCase;

/**
 * Certificado de nível (emitido ao concluir o nivelamento, com verificação pública pelo código) e
 * tutoriais já vistos.
 */
class CertificadosETutoriaisTest extends ApiTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser('user', ['nome' => 'Ana Souza']);
        $this->actingAs($this->user);
    }

    /** Faz o teste rápido inteiro, todas certas (termina em C2) */
    private function concluirNivelamento(): array
    {
        $this->postJson('/nivelamento/iniciar', ['modo' => 'rapido']);
        $id = $this->responseJson()['data']['id'];
        $data = [];
        while (! ($data['concluido'] ?? false)) {
            $questao = NivelamentoQuestao::findOrFail((int) Nivelamento::findOrFail($id)->getAttribute('questao_atual_id'));
            $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => (int) $questao->getAttribute('correta')]);
            $data = $this->responseJson()['data'];
        }

        return $data;
    }

    public function test_concluir_o_nivelamento_emite_o_certificado_com_codigo(): void
    {
        $data = $this->concluirNivelamento();

        $codigo = $data['resultado']['certificado'];
        $this->assertMatchesRegularExpression('/^BR-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $codigo);
        $this->assertSame(1, Certificado::where('usuario_id', $this->user->id)->count());

        $this->getJson('/certificados');
        $this->assertResponseOk();
        $lista = $this->responseJson()['data'];
        $this->assertCount(1, $lista);
        $this->assertSame(['codigo' => $codigo, 'tipo' => 'nivelamento', 'nome' => 'Ana Souza', 'nivel' => 'C2'], array_intersect_key($lista[0], array_flip(['codigo', 'tipo', 'nome', 'nivel'])));
        $this->assertSame(['gramatica' => 'C2'], $lista[0]['niveis']);
    }

    public function test_verificacao_publica_pelo_codigo_sem_login(): void
    {
        $codigo = $this->concluirNivelamento()['resultado']['certificado'];

        // Mudar o nome depois não altera o certificado já emitido
        $this->user->forceFill(['nome' => 'Outro Nome'])->save();

        $this->withBearer(null);
        $this->getJson('/certificados/verificar/'.strtolower($codigo));
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertTrue($data['valido']);
        $this->assertSame('Ana Souza', $data['nome']);
        $this->assertSame('C2', $data['nivel']);
        // Só o necessário: nada de e-mail ou id do aluno
        $this->assertArrayNotHasKey('usuario_id', $data);
        $this->assertStringNotContainsString((string) $this->user->email, (string) json_encode($data));

        $this->getJson('/certificados/verificar/BR-XXXX-0000');
        $this->assertResponseCode(404);
    }

    public function test_certificados_entram_na_exportacao_e_somem_com_a_conta(): void
    {
        $this->concluirNivelamento();

        $this->getJson('/users/me/exportar');
        $this->assertCount(1, $this->responseJson()['data']['certificados']);

        $this->user->delete();
        $this->assertSame(0, Certificado::count());
    }

    public function test_tutorial_visto_fica_salvo_e_pode_ser_revisto(): void
    {
        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame([], $this->responseJson()['data']['tutoriais_vistos']);

        $this->postJson('/preferencias/tutoriais', ['tela' => 'dashboard']);
        $this->assertResponseOk();
        $this->postJson('/preferencias/tutoriais', ['tela' => 'flashcards']);
        $this->postJson('/preferencias/tutoriais', ['tela' => 'dashboard']);
        $this->assertSame(['dashboard', 'flashcards'], $this->responseJson()['data']['tutoriais_vistos']);

        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame(['dashboard', 'flashcards'], $this->responseJson()['data']['tutoriais_vistos']);

        $this->postJson('/preferencias/tutoriais', ['tela' => '<script>']);
        $this->assertResponseCode(422);

        $this->deleteJson('/preferencias/tutoriais');
        $this->assertResponseOk();
        $this->getJson('/preferencias/usuario/'.$this->user->id);
        $this->assertSame([], $this->responseJson()['data']['tutoriais_vistos']);
    }
}
