<?php

namespace Tests\Feature;

use App\Models\Quiz;
use App\Services\QuizQuestaoService;
use Illuminate\Database\Eloquent\Model;
use Tests\ApiTestCase;

/**
 * Modo de estudo do quiz (alternativas, escrita ou áudio): escolhido ao criar e, no modo
 * escrita, a resposta digitada de uma questão de múltipla escolha é corrigida pelo texto da
 * alternativa certa.
 */
class QuizModoEstudoTest extends ApiTestCase
{
    private Model $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser();
        $this->actingAs($this->user);
    }

    private function quizComQuestao(string $modo = 'escrita'): array
    {
        $quiz = $this->insert('Quizes', ['usuario_id' => $this->user->id, 'titulo' => 'Verbos', 'publico' => false, 'modo_estudo' => $modo]);
        $questao = (new QuizQuestaoService)->criar((int) $quiz->id, [
            'tipo' => 'multipla_escolha',
            'enunciado' => 'Passado de "go"',
            'alternativas' => [
                ['texto' => 'goed', 'correta' => false],
                ['texto' => 'Went', 'correta' => true],
            ],
        ]);

        return [$quiz, $questao];
    }

    public function test_cria_quiz_com_modo_de_estudo_e_padrao_e_alternativas(): void
    {
        $this->postJson('/quizes', ['titulo' => 'Ouvir', 'modo_estudo' => 'audio']);
        $this->assertResponseOk();
        $this->assertSame('audio', $this->responseJson()['data']['modo_estudo']);

        $this->postJson('/quizes', ['titulo' => 'Sem modo']);
        $this->assertSame('alternativas', Quiz::where('titulo', 'Sem modo')->value('modo_estudo'));
    }

    public function test_modo_de_estudo_invalido_e_recusado_ao_criar_e_editar(): void
    {
        $this->postJson('/quizes', ['titulo' => 'X', 'modo_estudo' => 'video']);
        $this->assertResponseCode(422);
        $this->assertSame(0, Quiz::where('titulo', 'X')->count());

        [$quiz] = $this->quizComQuestao('alternativas');
        $this->putJson("/quizes/{$quiz->id}", ['modo_estudo' => 'escrita']);
        $this->assertResponseOk();
        $this->assertSame('escrita', Quiz::find($quiz->id)?->modo_estudo);

        $this->putJson("/quizes/{$quiz->id}", ['modo_estudo' => 'video']);
        $this->assertResponseCode(422);
        $this->assertSame('escrita', Quiz::find($quiz->id)?->modo_estudo);
    }

    public function test_resposta_digitada_na_multipla_escolha_compara_com_a_alternativa_certa(): void
    {
        [$quiz, $questao] = $this->quizComQuestao();
        $url = "/quizes/{$quiz->id}/questoes/{$questao['id']}/verificar";

        $this->postJson($url, ['resposta' => '  went ']);
        $this->assertResponseOk();
        $data = $this->responseJson()['data'];
        $this->assertTrue($data['correta']);
        $this->assertSame('Went', $data['resposta_esperada']);
        $this->assertSame('went', $data['resposta']);

        $this->postJson($url, ['resposta' => 'goed']);
        $data = $this->responseJson()['data'];
        $this->assertFalse($data['correta']);
        $this->assertSame('Went', $data['resposta_esperada']);
    }

    public function test_finalizar_no_modo_escrita_conta_os_acertos_digitados(): void
    {
        [$quiz, $questao] = $this->quizComQuestao();

        $this->postJson("/quizes/{$quiz->id}/finalizar", ['respostas' => [
            ['questao_id' => $questao['id'], 'resposta' => 'WENT'],
        ]]);

        $this->assertResponseOk();
        $this->assertSame(1, $this->responseJson()['data']['acertos']);
    }
}
