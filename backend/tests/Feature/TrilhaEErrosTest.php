<?php

namespace Tests\Feature;

use App\Models\Certificado;
use App\Models\Flashcard;
use App\Models\Tag;
use App\Models\TrilhaLicao;
use App\Models\User;
use App\Services\QuizQuestaoService;
use App\Services\RevisaoErrosService;
use Tests\ApiTestCase;

/**
 * Trilha de lições (níveis liberados, correção no servidor, progresso e certificado de conclusão
 * do nível) e a revisão dos erros (os errados viram flashcards).
 */
class TrilhaEErrosTest extends ApiTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser('user', ['nivel_cefr' => 'A2', 'nome' => 'Ana Souza']);
        $this->actingAs($this->user);
    }

    /** Respostas certas (ou todas erradas) de uma lição, lidas do gabarito no banco */
    private function respostas(TrilhaLicao $licao, bool $certas): array
    {
        return array_map(function (array $e) use ($certas) {
            if ($e['tipo'] === 'multipla_escolha') {
                return $certas ? $e['correta'] : ($e['correta'] + 1) % 4;
            }

            return $certas ? strtoupper($e['resposta']) : 'resposta errada';
        }, (array) $licao->getAttribute('exercicios'));
    }

    public function test_banco_tem_seis_licoes_por_nivel_com_seis_exercicios(): void
    {
        foreach (['A1', 'A2', 'B1', 'B2', 'C1', 'C2'] as $nivel) {
            $licoes = TrilhaLicao::where('nivel', $nivel)->get();
            $this->assertCount(6, $licoes, $nivel);
            foreach ($licoes as $l) {
                $this->assertCount(6, (array) $l->getAttribute('exercicios'), (string) $l->getAttribute('slug'));
            }
        }
    }

    public function test_niveis_ate_o_do_aluno_ficam_liberados_e_o_seguinte_nao(): void
    {
        $this->getJson('/trilha');
        $this->assertResponseOk();
        $niveis = array_column($this->responseJson()['data']['niveis'], 'liberado', 'nivel');
        $this->assertSame(['A1' => true, 'A2' => true, 'B1' => false, 'B2' => false, 'C1' => false, 'C2' => false], $niveis);

        $bloqueada = TrilhaLicao::where('nivel', 'B1')->firstOrFail();
        $this->getJson('/trilha/licoes/'.$bloqueada->id);
        $this->assertResponseCode(422);
    }

    public function test_licao_vem_sem_gabarito(): void
    {
        $licao = TrilhaLicao::where('nivel', 'A1')->orderBy('ordem')->firstOrFail();
        $this->getJson('/trilha/licoes/'.$licao->id);
        $this->assertResponseOk();
        $json = (string) json_encode($this->responseJson()['data']['exercicios']);
        $this->assertStringNotContainsString('"correta"', $json);
        $this->assertStringNotContainsString('"resposta"', $json);
        $this->assertStringNotContainsString('"explicacao"', $json);
    }

    public function test_errar_nao_conclui_e_os_erros_viram_flashcards_com_a_tag(): void
    {
        $licao = TrilhaLicao::where('nivel', 'A1')->orderBy('ordem')->firstOrFail();
        $this->postJson("/trilha/licoes/{$licao->id}/responder", ['respostas' => $this->respostas($licao, false)]);
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertSame(0, $data['nota']);
        $this->assertFalse($data['aprovada']);
        $this->assertSame(6, $data['flashcards_criados']);
        $this->assertNotEmpty($data['correcao'][0]['resposta_certa']);

        $this->assertSame(6, Flashcard::where('usuario_id', $this->user->id)->count());
        $this->assertSame(1, $this->user->hasMany(Tag::class, 'criado_por')->where('nome', RevisaoErrosService::TAG)->count());

        // Errar de novo não duplica os cards
        $this->postJson("/trilha/licoes/{$licao->id}/responder", ['respostas' => $this->respostas($licao, false)]);
        $this->assertSame(0, $this->responseJson()['data']['flashcards_criados']);
    }

    public function test_preferencia_desligada_nao_cria_cards(): void
    {
        $this->postJson('/preferencias', ['erros_viram_flashcards' => false]);
        $licao = TrilhaLicao::where('nivel', 'A1')->orderBy('ordem')->firstOrFail();
        $this->postJson("/trilha/licoes/{$licao->id}/responder", ['respostas' => $this->respostas($licao, false)]);
        $this->assertSame(0, $this->responseJson()['data']['flashcards_criados']);
        $this->assertSame(0, Flashcard::count());
    }

    public function test_concluir_todas_do_nivel_emite_o_certificado_e_libera_o_seguinte(): void
    {
        $licoes = TrilhaLicao::where('nivel', 'A2')->orderBy('ordem')->get();
        $certificado = null;
        foreach ($licoes as $licao) {
            $this->postJson("/trilha/licoes/{$licao->id}/responder", ['respostas' => $this->respostas($licao, true)]);
            $this->assertResponseOk();
            $data = $this->responseJson()['data'];
            $this->assertSame(100, $data['nota']);
            $this->assertTrue($data['aprovada']);
            $certificado = $data['certificado'];
        }

        $this->assertNotNull($certificado);
        $this->assertSame(['tipo' => 'trilha', 'nivel' => 'A2'], Certificado::where('codigo', $certificado)->firstOrFail()->only(['tipo', 'nivel']));

        $this->getJson('/trilha');
        $b1 = collect($this->responseJson()['data']['niveis'])->firstWhere('nivel', 'B1');
        $this->assertTrue($b1['liberado']);
        $a2 = collect($this->responseJson()['data']['niveis'])->firstWhere('nivel', 'A2');
        $this->assertSame([true, 6, $certificado], [$a2['concluido'], $a2['concluidas'], $a2['certificado']]);

        // Verificação pública mostra o tipo de conclusão de nível
        $this->getJson('/certificados/verificar/'.$certificado);
        $this->assertSame('trilha', $this->responseJson()['data']['tipo']);
    }

    public function test_quiz_errado_vira_flashcard(): void
    {
        $quiz = $this->insert('Quizes', ['usuario_id' => $this->user->id, 'titulo' => 'Quiz', 'publico' => false]);
        $questao = (new QuizQuestaoService)->criar((int) $quiz->id, [
            'tipo' => 'multipla_escolha',
            'enunciado' => 'Capital da França?',
            'explicacao' => 'Paris é a capital.',
            'alternativas' => [['texto' => 'Lyon', 'correta' => false], ['texto' => 'Paris', 'correta' => true]],
        ]);
        $errada = collect($questao['alternativas'])->firstWhere('correta', false)['id'];

        $this->postJson("/quizes/{$quiz->id}/finalizar", ['respostas' => [['questao_id' => $questao['id'], 'alternativa_id' => $errada]]]);
        $this->assertResponseOk();
        $this->assertSame(1, $this->responseJson()['data']['flashcards_criados']);
        $card = Flashcard::where('usuario_id', $this->user->id)->firstOrFail();
        $this->assertSame('Capital da França?', $card->frente);
        $this->assertStringStartsWith('Paris', (string) $card->verso);
    }
}
