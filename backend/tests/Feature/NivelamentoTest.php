<?php

namespace Tests\Feature;

use App\Models\Nivelamento;
use App\Models\NivelamentoQuestao;
use App\Models\User;
use App\Services\NivelamentoService;
use Tests\ApiTestCase;

/**
 * Teste de nivelamento adaptativo, corrigido no servidor.
 */
class NivelamentoTest extends ApiTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser('user', ['nivel_ingles' => 'iniciante']);
        $this->actingAs($this->user);
    }

    /**
     * Responde a questão atual certo ou errado, consultando o gabarito no banco (como o servidor).
     *
     * @return array<string, mixed>
     */
    private function responder(int $id, bool $certo): array
    {
        $questaoId = (int) Nivelamento::findOrFail($id)->getAttribute('questao_atual_id');
        $questao = NivelamentoQuestao::findOrFail($questaoId);
        $correta = (int) $questao->getAttribute('correta');
        $alternativa = $certo ? $correta : ($correta + 1) % count($questao->getAttribute('alternativas'));

        $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => $alternativa]);
        $this->assertResponseOk();

        return $this->responseJson()['data'];
    }

    /**
     * Responde $quantas questões seguidas, todas certas ou todas erradas.
     */
    private function responderVarias(int $id, int $quantas, bool $certo): array
    {
        $data = [];
        for ($i = 0; $i < $quantas; $i++) {
            $data = $this->responder($id, $certo);
        }

        return $data;
    }

    public function test_regra_adaptativa_sobe_e_desce_com_duas_seguidas(): void
    {
        $s = app(NivelamentoService::class);

        $this->assertSame(['B1', 1, 0], $s->proximoNivel('B1', true, 0, 0));
        $this->assertSame(['B2', 0, 0], $s->proximoNivel('B1', true, 1, 0));
        $this->assertSame(['B1', 0, 1], $s->proximoNivel('B1', false, 1, 0));
        $this->assertSame(['A2', 0, 0], $s->proximoNivel('B1', false, 0, 1));
        $this->assertSame(['C2', 0, 0], $s->proximoNivel('C1', true, 1, 0));
        // Nos extremos não passa do limite
        $this->assertSame(['C2', 2, 0], $s->proximoNivel('C2', true, 1, 0));
        $this->assertSame(['A1', 0, 2], $s->proximoNivel('A1', false, 0, 1));
    }

    public function test_banco_tem_20_questoes_por_nivel_de_a1_a_c2(): void
    {
        foreach (NivelamentoService::NIVEIS as $nivel) {
            $this->assertSame(20, NivelamentoQuestao::where('nivel', $nivel)->count(), "Nível {$nivel}");
        }
    }

    public function test_iniciar_devolve_a_questao_sem_o_gabarito(): void
    {
        $this->postJson('/nivelamento/iniciar');

        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertFalse($data['concluido']);
        $this->assertSame(0, $data['respondidas']);
        // Sem modo: o rápido
        $this->assertSame('rapido', $data['modo']);
        $this->assertSame(15, $data['total']);
        $this->assertFalse($data['pode_voltar']);
        $this->assertCount(4, $data['questao']['alternativas']);
        $this->assertArrayNotHasKey('correta', $data['questao']);
        $this->assertStringNotContainsString('"correta"', (string) json_encode($data['questao']));
        // Aluno sem nível informado começa no B1
        $this->assertSame('B1', NivelamentoQuestao::findOrFail($data['questao']['id'])->getAttribute('nivel'));

        // Chamar de novo continua o mesmo teste, mesmo pedindo outro modo
        $this->postJson('/nivelamento/iniciar', ['modo' => 'completo']);
        $this->assertSame($data['id'], $this->responseJson()['data']['id']);
        $this->assertSame(15, $this->responseJson()['data']['total']);
    }

    public function test_modos_definem_o_tamanho_e_modo_invalido_e_recusado(): void
    {
        $this->postJson('/nivelamento/iniciar', ['modo' => 'turbo']);
        $this->assertResponseCode(422);

        $this->postJson('/nivelamento/iniciar', ['modo' => 'moderado']);
        $this->assertResponseOk();
        $this->assertSame('moderado', $this->responseJson()['data']['modo']);
        $this->assertSame(30, $this->responseJson()['data']['total']);

        $this->actingAs($this->createUser());
        $this->postJson('/nivelamento/iniciar', ['modo' => 'completo']);
        $this->assertSame(50, $this->responseJson()['data']['total']);
    }

    public function test_comeca_no_nivel_declarado_pelo_aluno(): void
    {
        $this->user->forceFill(['nivel_cefr' => 'A2'])->save();

        $this->postJson('/nivelamento/iniciar');

        $questao = $this->responseJson()['data']['questao'];
        $this->assertSame('A2', NivelamentoQuestao::findOrFail($questao['id'])->getAttribute('nivel'));
    }

    public function test_acertando_tudo_termina_em_c2_e_substitui_o_nivel_declarado(): void
    {
        $this->user->forceFill(['nivel_cefr' => 'B1', 'nivel_origem' => 'autodeclarado'])->save();
        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];

        $data = $this->responderVarias($id, 15, true);

        // A resposta não diz se acertou: com o voltar, daria para corrigir os erros
        $this->assertArrayNotHasKey('correta', $data);
        $this->assertTrue($data['concluido']);
        $this->assertFalse($data['pode_voltar']);
        $this->assertNull($data['questao']);
        $this->assertSame('C2', $data['resultado']['nivel']);
        $this->assertSame(15, $data['resultado']['acertos']);

        $user = $this->fetch('Users', $this->user->id);
        $this->assertSame('C2', $user->nivel_cefr);
        $this->assertSame('teste', $user->nivel_origem);
        $this->assertNotNull($user->nivel_atualizado_em);
        $this->assertSame('avancado', $user->nivel_ingles);

        // Não repete questões
        $ids = array_column((array) Nivelamento::findOrFail($id)->getAttribute('respostas'), 'questao_id');
        $this->assertCount(15, array_unique($ids));
    }

    public function test_modo_completo_nao_repete_questoes_mesmo_no_topo(): void
    {
        $this->postJson('/nivelamento/iniciar', ['modo' => 'completo']);
        $id = $this->responseJson()['data']['id'];

        // Fica no C2 depois de 6 questões; o banco do C2 acaba e o teste usa o nível vizinho
        $data = $this->responderVarias($id, 50, true);

        $this->assertTrue($data['concluido']);
        $ids = array_column((array) Nivelamento::findOrFail($id)->getAttribute('respostas'), 'questao_id');
        $this->assertCount(50, array_unique($ids));
    }

    public function test_errando_tudo_termina_em_a1(): void
    {
        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];

        $data = $this->responderVarias($id, 15, false);

        $this->assertSame('A1', $data['resultado']['nivel']);
        $user = $this->fetch('Users', $this->user->id);
        $this->assertSame('A1', $user->nivel_cefr);
        $this->assertSame('iniciante', $user->nivel_ingles);
    }

    public function test_voltar_desfaz_a_resposta_e_refaz_o_caminho(): void
    {
        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];

        // Na primeira questão não há para onde voltar
        $this->postJson("/nivelamento/{$id}/voltar");
        $this->assertResponseCode(422);

        $primeira = $this->responseJsonDaQuestaoAtual($id);
        $this->responder($id, true);
        $segunda = $this->responseJsonDaQuestaoAtual($id);
        $correta = (int) NivelamentoQuestao::findOrFail($segunda)->getAttribute('correta');
        $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => $correta]);
        // Dois acertos: subiu para o B2
        $this->assertSame('B2', Nivelamento::findOrFail($id)->getAttribute('nivel_atual'));

        $this->postJson("/nivelamento/{$id}/voltar");
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertSame(1, $data['respondidas']);
        $this->assertTrue($data['pode_voltar']);
        $this->assertSame($segunda, $data['questao']['id']);
        $this->assertSame($correta, $data['alternativa_anterior']);
        // O nível volta ao que era depois da primeira resposta
        $n = Nivelamento::findOrFail($id);
        $this->assertSame('B1', $n->getAttribute('nivel_atual'));
        $this->assertSame(1, $n->getAttribute('acertos_seguidos'));

        // Agora erra a mesma questão: não sobe
        $this->responder($id, false);
        $n = Nivelamento::findOrFail($id);
        $this->assertSame('B1', $n->getAttribute('nivel_atual'));
        $this->assertSame(0, $n->getAttribute('acertos_seguidos'));
        $this->assertSame(1, $n->getAttribute('erros_seguidos'));

        // Voltar duas vezes chega à primeira questão
        $this->postJson("/nivelamento/{$id}/voltar");
        $this->postJson("/nivelamento/{$id}/voltar");
        $data = $this->responseJson()['data'];
        $this->assertSame(0, $data['respondidas']);
        $this->assertFalse($data['pode_voltar']);
        $this->assertSame($primeira, $data['questao']['id']);

        // Teste de outro aluno: 404
        $this->actingAs($this->createUser());
        $this->postJson("/nivelamento/{$id}/voltar");
        $this->assertResponseCode(404);
    }

    public function test_nao_volta_depois_de_concluido(): void
    {
        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];
        $this->responderVarias($id, 15, true);

        $this->postJson("/nivelamento/{$id}/voltar");
        $this->assertResponseCode(422);
    }

    public function test_nao_refaz_antes_de_30_dias_e_resultado_traz_o_historico(): void
    {
        $this->getJson('/nivelamento/resultado');
        $this->assertNull($this->responseJson()['data']);

        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];
        for ($i = 0; $i < 15; $i++) {
            $this->responder($id, $i % 2 === 0);
        }

        $this->getJson('/nivelamento/resultado');
        $resultado = $this->responseJson()['data'];
        $this->assertSame(8, $resultado['acertos']);
        $this->assertSame('rapido', $resultado['modo']);
        $this->assertCount(1, $resultado['historico']);

        $this->postJson('/nivelamento/iniciar');
        $this->assertResponseCode(409);

        // Depois de 30 dias pode, e o histórico mostra os dois, do mais antigo para o mais novo
        Nivelamento::whereKey($id)->update(['concluido_em' => now()->subDays(31)]);
        $this->postJson('/nivelamento/iniciar', ['modo' => 'moderado']);
        $this->assertResponseOk();
        $novo = $this->responseJson()['data']['id'];
        $this->assertNotSame($id, $novo);
        $this->responderVarias($novo, 30, false);

        $this->getJson('/nivelamento/resultado');
        $historico = $this->responseJson()['data']['historico'];
        $this->assertSame(['rapido', 'moderado'], array_column($historico, 'modo'));
        $this->assertSame('A1', $historico[1]['nivel']);
    }

    public function test_prazo_para_refazer_vem_da_configuracao(): void
    {
        // Na validação com usuários o teste final é refeito em 1 a 2 semanas
        config(['beready.nivelamento.dias_para_refazer' => 7]);

        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];
        $this->responderVarias($id, 15, true);

        Nivelamento::whereKey($id)->update(['concluido_em' => now()->subDays(6)]);
        $this->postJson('/nivelamento/iniciar');
        $this->assertResponseCode(409);

        Nivelamento::whereKey($id)->update(['concluido_em' => now()->subDays(8)]);
        $this->getJson('/nivelamento/resultado');
        $this->assertSame(
            Nivelamento::findOrFail($id)->getAttribute('concluido_em')->addDays(7)->toAtomString(),
            $this->responseJson()['data']['pode_refazer_em']
        );
        $this->postJson('/nivelamento/iniciar');
        $this->assertResponseOk();
    }

    public function test_alternativa_invalida_e_teste_de_outro_aluno_sao_recusados(): void
    {
        $this->postJson('/nivelamento/iniciar');
        $id = $this->responseJson()['data']['id'];

        $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => 9]);
        $this->assertResponseCode(422);

        $this->actingAs($this->createUser());
        $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => 0]);
        $this->assertResponseCode(404);
    }

    private function responseJsonDaQuestaoAtual(int $id): int
    {
        return (int) Nivelamento::findOrFail($id)->getAttribute('questao_atual_id');
    }
}
