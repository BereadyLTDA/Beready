<?php

namespace Tests\Feature;

use App\Contracts\GeradorTextoInterface;
use App\Exceptions\GeracaoException;
use App\Models\Nivelamento;
use App\Models\NivelamentoItemFala;
use App\Models\NivelamentoQuestao;
use App\Models\NivelamentoTexto;
use App\Models\NivelamentoTroca;
use App\Models\User;
use App\Services\NivelamentoHabilidadesService;
use Tests\ApiTestCase;
use Tests\FakeGeradorTexto;

/**
 * Nivelamento por habilidades: "não sei", trocar questão, leitura, escrita e fala (com a IA
 * falsa) e o nível final combinado.
 */
class NivelamentoHabilidadesTest extends ApiTestCase
{
    private User $user;

    private FakeGeradorTexto $ia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser();
        $this->actingAs($this->user);
        $this->ia = new FakeGeradorTexto;
        $this->mockService(GeradorTextoInterface::class, fn () => $this->ia);
    }

    /** @param list<string> $habilidades */
    private function iniciar(string $modo = 'rapido', array $habilidades = []): array
    {
        $this->postJson('/nivelamento/iniciar', ['modo' => $modo, 'habilidades' => $habilidades]);
        $this->assertResponseOk();

        return $this->responseJson()['data'];
    }

    private function nivelamento(int $id): Nivelamento
    {
        return Nivelamento::findOrFail($id);
    }

    /** Responde a questão de gramática atual certo ou errado (gabarito lido do banco). */
    private function gramatica(int $id, bool $certo): array
    {
        $questao = NivelamentoQuestao::findOrFail((int) $this->nivelamento($id)->getAttribute('questao_atual_id'));
        $correta = (int) $questao->getAttribute('correta');
        $this->postJson("/nivelamento/{$id}/responder", ['alternativa' => $certo ? $correta : ($correta + 1) % 4]);
        $this->assertResponseOk();

        return $this->responseJson()['data'];
    }

    private function gramaticaToda(int $id, bool $certo): array
    {
        $data = [];
        while (($data['etapa'] ?? 'gramatica') === 'gramatica') {
            $data = $this->gramatica($id, $certo);
        }

        return $data;
    }

    // ------------------------------------------------------------------------- não sei

    public function test_nao_sei_conta_como_erro_fica_gravada_e_aparece_no_resultado(): void
    {
        $data = $this->iniciar();
        $id = $data['id'];
        $this->assertSame(15, $data['total']);

        // Dois "não sei" seguidos descem o nível, como dois erros
        $this->postJson("/nivelamento/{$id}/responder", ['pular' => true]);
        $this->assertResponseOk();
        $this->assertSame(1, $this->responseJson()['data']['puladas']);
        $this->postJson("/nivelamento/{$id}/responder", ['pular' => true]);
        $n = $this->nivelamento($id);
        $this->assertSame('A2', $n->getAttribute('nivel_atual'));
        $this->assertSame([true, true], array_column((array) $n->getAttribute('respostas'), 'pulada'));
        $this->assertSame([null, null], array_column((array) $n->getAttribute('respostas'), 'alternativa'));

        // Voltar funciona com pulada: avisa que a anterior foi pulada e refaz o caminho
        $this->postJson("/nivelamento/{$id}/voltar");
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertTrue($data['pulada_anterior']);
        $this->assertNull($data['alternativa_anterior']);
        $this->assertSame('B1', $this->nivelamento($id)->getAttribute('nivel_atual'));

        $data = $this->gramaticaToda($id, false);
        $this->assertTrue($data['concluido']);
        $this->assertSame(1, $data['resultado']['puladas']);
    }

    // -------------------------------------------------------------------------- trocar

    public function test_trocar_e_limitado_por_modo_e_nao_conta_como_resposta(): void
    {
        $data = $this->iniciar('rapido');
        $id = $data['id'];
        $this->assertSame(1, $data['trocas_restantes']);
        $antes = (int) $data['questao']['id'];

        $this->postJson("/nivelamento/{$id}/trocar", ['motivo' => 'com_problema']);
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertNotSame($antes, (int) $data['questao']['id']);
        $this->assertSame(0, $data['respondidas']);
        $this->assertSame(0, $data['trocas_restantes']);
        // Mesmo nível da questão trocada
        $this->assertSame('B1', NivelamentoQuestao::findOrFail($data['questao']['id'])->getAttribute('nivel'));
        $this->assertSame(1, NivelamentoTroca::where(['questao_id' => $antes, 'motivo' => 'com_problema'])->count());

        // Sem trocas sobrando
        $this->postJson("/nivelamento/{$id}/trocar", ['motivo' => 'nao_entendi']);
        $this->assertResponseCode(422);

        // A questão trocada não volta a aparecer
        $vistas = [];
        while (! $this->nivelamento($id)->getAttribute('concluido_em')) {
            $vistas[] = (int) $this->nivelamento($id)->getAttribute('questao_atual_id');
            $this->gramatica($id, true);
        }
        $this->assertNotContains($antes, $vistas);
    }

    public function test_limites_de_troca_por_modo_e_motivo_obrigatorio(): void
    {
        $data = $this->iniciar('completo');
        $this->assertSame(3, $data['trocas_restantes']);

        $this->postJson("/nivelamento/{$data['id']}/trocar", ['motivo' => 'qualquer']);
        $this->assertResponseCode(422);

        foreach (['nao_entendi', 'nao_entendi', 'com_problema'] as $i => $motivo) {
            $this->postJson("/nivelamento/{$data['id']}/trocar", ['motivo' => $motivo]);
            $this->assertResponseOk();
            $this->assertSame(2 - $i, $this->responseJson()['data']['trocas_restantes']);
        }
        $this->postJson("/nivelamento/{$data['id']}/trocar", ['motivo' => 'nao_entendi']);
        $this->assertResponseCode(422);
        $this->assertSame(3, NivelamentoTroca::count());
    }

    public function test_admin_ve_as_questoes_mais_trocadas(): void
    {
        $data = $this->iniciar('moderado');
        $trocada = (int) $data['questao']['id'];
        $this->postJson("/nivelamento/{$data['id']}/trocar", ['motivo' => 'com_problema']);

        $this->getJson('/admin/nivelamento/questoes-trocadas');
        $this->assertResponseCode(403);

        $this->actingAs($this->createUser('admin'));
        $this->getJson('/admin/nivelamento/questoes-trocadas');
        $this->assertResponseOk();
        $linha = $this->responseJson()['data'][0];
        $this->assertSame($trocada, $linha['questao_id']);
        $this->assertSame(['total' => 1, 'nao_entendi' => 0, 'com_problema' => 1], array_intersect_key($linha, array_flip(['total', 'nao_entendi', 'com_problema'])));
    }

    // ---------------------------------------------------------------------- habilidades

    public function test_habilidade_invalida_e_recusada_e_com_habilidades_a_gramatica_fica_menor(): void
    {
        $this->postJson('/nivelamento/iniciar', ['habilidades' => ['desenho']]);
        $this->assertResponseCode(422);

        $data = $this->iniciar('moderado', ['fala', 'leitura']);
        $this->assertSame(['gramatica', 'leitura', 'fala'], $data['habilidades']);
        $this->assertSame(24, $data['total']);
        $this->assertSame('gramatica', $data['etapa']);
    }

    public function test_teste_completo_com_todas_as_habilidades_combina_os_niveis(): void
    {
        $id = $this->iniciar('rapido', ['leitura', 'escrita', 'fala'])['id'];

        // Gramática: tudo certo a partir do B1 chega ao C2
        $data = $this->gramaticaToda($id, true);
        $this->assertSame('leitura', $data['etapa']);
        $this->assertSame(0, $data['trocas_restantes']);
        $this->assertFalse($data['pode_voltar']);
        $this->assertArrayNotHasKey('correta', $data['leitura']['perguntas'][0]);
        $this->assertCount(3, $data['leitura']['perguntas']);

        // Leitura: um bloco, as 3 certas
        $texto = NivelamentoTexto::findOrFail($data['leitura']['texto_id']);
        $this->assertSame('C2', $texto->getAttribute('nivel'));
        $this->postJson("/nivelamento/{$id}/responder", ['respostas' => array_column((array) $texto->getAttribute('perguntas'), 'correta')]);
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertSame('escrita', $data['etapa']);
        $this->assertSame(40, $data['escrita']['min_palavras']);

        // Escrita: curta demais é recusada; depois a IA (falsa) avalia em B2
        $this->postJson("/nivelamento/{$id}/responder", ['texto' => 'Too short.']);
        $this->assertResponseCode(422);
        $texto = trim(str_repeat('I like reading books because they help me learn new words. ', 5));
        $this->postJson("/nivelamento/{$id}/responder", ['texto' => $texto]);
        $this->assertResponseOk();
        $this->assertSame('escrita', $this->ia->chamadas[0]['habilidade']);
        $this->assertSame($data['escrita']['enunciado'], $this->ia->chamadas[0]['enunciado']);
        $data = $this->responseJson()['data'];
        $this->assertSame('fala', $data['etapa']);

        // Fala: 2 frases lidas certinho (nota 100) e 1 pergunta avaliada pela IA (B2)
        while ($data['etapa'] === 'fala') {
            $item = NivelamentoItemFala::findOrFail($data['fala']['item_id']);
            $resposta = $data['fala']['tipo'] === 'leitura'
                ? (string) $item->getAttribute('texto')
                : 'I would travel around the world and learn about different cultures.';
            $this->postJson("/nivelamento/{$id}/responder", ['reconhecido' => $resposta]);
            $this->assertResponseOk();
            $data = $this->responseJson()['data'];
        }

        // Gramática C2 (5), leitura C2 (5), escrita B2 (3), fala (5 + 3) / 2 = C1 (4)
        // Final: 0,4·5 + 0,2·5 + 0,2·3 + 0,2·4 = 4,4 -> C1
        $resultado = $data['resultado'];
        $this->assertTrue($data['concluido']);
        $this->assertSame('C1', $resultado['nivel']);
        $this->assertSame(['gramatica' => 'C2', 'leitura' => 'C2', 'escrita' => 'B2', 'fala' => 'C1'], $resultado['niveis']);
        $this->assertSame(['acertos' => 3, 'total' => 3], $resultado['leitura']);
        $this->assertSame('Bom texto, com conectivos variados.', $resultado['avaliacoes']['escrita'][0]['feedback']);
        $this->assertFalse($resultado['avaliacoes']['escrita'][0]['estimado']);
        $this->assertSame([100, 100], array_column(array_filter($resultado['avaliacoes']['fala'], fn ($f) => $f['tipo'] === 'leitura'), 'nota'));
        $this->assertSame($resultado['niveis'], end($resultado['historico'])['niveis']);
        $this->assertSame('C1', $this->user->fresh()?->getAttribute('nivel_cefr'));
    }

    public function test_escrita_sem_ia_usa_a_estimativa_marcada(): void
    {
        $this->ia->falha = GeracaoException::indisponivel();
        $id = $this->iniciar('rapido', ['escrita'])['id'];
        $data = $this->gramaticaToda($id, false);
        $this->assertSame('escrita', $data['etapa']);

        $texto = 'My name is Ana and I live in a small house with my family. I like music and I play the guitar every day. '
            .'On weekends I visit my grandmother and we cook together. I want to learn English because I love travelling.';
        $this->postJson("/nivelamento/{$id}/responder", ['texto' => $texto]);
        $this->assertResponseOk();

        $resultado = $this->responseJson()['data']['resultado'];
        $avaliacao = $resultado['avaliacoes']['escrita'][0];
        $this->assertTrue($avaliacao['estimado']);
        $this->assertNull($avaliacao['criterios']);
        $this->assertContains($avaliacao['nivel'], ['A1', 'A2', 'B1', 'B2', 'C1', 'C2']);
        $this->assertSame($avaliacao['nivel'], $resultado['niveis']['escrita']);
    }

    public function test_fala_pode_ser_pulada_e_sai_do_nivel_final(): void
    {
        $id = $this->iniciar('rapido', ['fala'])['id'];
        $data = $this->gramaticaToda($id, false);
        $this->assertSame('fala', $data['etapa']);
        $this->assertSame('leitura', $data['fala']['tipo']);

        $this->postJson("/nivelamento/{$id}/pular-etapa");
        $this->assertResponseOk();
        $resultado = $this->responseJson()['data']['resultado'];
        $this->assertTrue($resultado['fala_pulada']);
        $this->assertNull($resultado['niveis']['fala']);
        $this->assertSame('A1', $resultado['nivel']);
        $this->assertSame([], $this->ia->chamadas);
    }

    public function test_so_a_fala_pode_ser_pulada(): void
    {
        $id = $this->iniciar('rapido', ['leitura'])['id'];
        $this->postJson("/nivelamento/{$id}/pular-etapa");
        $this->assertResponseCode(422);
    }

    public function test_combinacao_redistribui_o_peso_das_habilidades_que_nao_entraram(): void
    {
        $s = app(NivelamentoHabilidadesService::class);

        // Só gramática: o próprio nível
        $this->assertSame('B2', $s->combinar(['gramatica' => 'B2']));
        // Gramática B2 (3) e escrita A2 (1): (0,4·3 + 0,2·1) / 0,6 = 2,33 -> B1
        $this->assertSame('B1', $s->combinar(['gramatica' => 'B2', 'escrita' => 'A2']));
        // Fala não avaliada (null) não pesa
        $this->assertSame('C1', $s->combinar(['gramatica' => 'C1', 'leitura' => 'C1', 'fala' => null]));
    }
}
