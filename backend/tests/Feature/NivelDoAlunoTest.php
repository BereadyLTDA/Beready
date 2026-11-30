<?php

namespace Tests\Feature;

use App\Models\Nivelamento;
use Tests\ApiTestCase;

/**
 * Nível do CEFR do aluno (A1 a C2): autodeclarado no cadastro e no perfil, e usado como padrão no
 * que ele cria e nas frases de pronúncia.
 */
class NivelDoAlunoTest extends ApiTestCase
{
    private function registrar(array $dados): void
    {
        $this->withBearer(null);
        $this->recaptchaAprova();
        $this->postJson('/auth/register', $dados + [
            'recaptcha_token' => 'token-de-teste',
            'aceite_termos' => true,
            'nome' => 'Aluna',
            'email' => 'aluna'.uniqid().'@teste.local',
            'senha' => 'senhaForte1',
        ]);
    }

    public function test_cadastro_grava_o_nivel_autodeclarado(): void
    {
        $this->registrar(['nivel_cefr' => 'B2']);

        $this->assertResponseCode(201);
        $user = $this->fetch('Users', $this->responseJson()['data']['user']['id']);
        $this->assertSame('B2', $user->nivel_cefr);
        $this->assertSame('autodeclarado', $user->nivel_origem);
        $this->assertSame('intermediario', $user->nivel_ingles);
    }

    public function test_cadastro_recusa_nivel_fora_da_escala_e_aceita_sem_nivel(): void
    {
        $this->registrar(['nivel_cefr' => 'D1']);
        $this->assertResponseCode(422);

        $this->registrar([]);
        $this->assertResponseCode(201);
        $user = $this->fetch('Users', $this->responseJson()['data']['user']['id']);
        $this->assertNull($user->nivel_cefr);
    }

    public function test_perfil_troca_o_nivel_e_a_origem_volta_a_ser_autodeclarada(): void
    {
        $user = $this->createUser('user', ['nivel_cefr' => 'A2', 'nivel_origem' => 'teste', 'nivel_ingles' => 'iniciante']);
        $this->actingAs($user);

        // Salvar o perfil sem mexer no nível mantém o resultado do teste
        $this->putJson("/users/update/{$user->id}", ['nome' => 'Outro nome', 'nivel_cefr' => 'A2']);
        $this->assertResponseOk();
        $this->assertSame('teste', $this->fetch('Users', $user->id)->nivel_origem);

        $this->putJson("/users/update/{$user->id}", ['nivel_cefr' => 'C1']);
        $this->assertResponseOk();
        $atualizado = $this->fetch('Users', $user->id);
        $this->assertSame('C1', $atualizado->nivel_cefr);
        $this->assertSame('autodeclarado', $atualizado->nivel_origem);
        $this->assertSame('avancado', $atualizado->nivel_ingles);

        $this->getJson('/users/me');
        $this->assertSame('C1', $this->responseJson()['data']['nivel_cefr']);
    }

    public function test_depois_de_declarar_outro_nivel_volta_para_o_do_ultimo_teste(): void
    {
        $user = $this->createUser('user', ['nivel_cefr' => 'B2', 'nivel_origem' => 'autodeclarado', 'nivel_ingles' => 'intermediario']);
        $this->actingAs($user);

        // Sem teste concluído não há resultado para usar
        $this->postJson('/nivelamento/usar-resultado');
        $this->assertResponseCode(404);

        foreach ([['B1', '2026-11-10 10:00:00'], ['C1', '2026-11-28 11:56:28']] as [$nivel, $quando]) {
            $n = Nivelamento::create(['usuario_id' => $user->id, 'nivel_atual' => 'B1']);
            $n->forceFill(['respostas' => [], 'nivel_resultado' => $nivel, 'concluido_em' => $quando])->save();
        }

        $this->postJson('/nivelamento/usar-resultado');
        $this->assertResponseOk();
        $this->assertSame('C1', $this->responseJson()['data']['nivel_cefr']);
        $this->assertSame('teste', $this->responseJson()['data']['nivel_origem']);
        $atualizado = $this->fetch('Users', $user->id);
        $this->assertSame('avancado', $atualizado->nivel_ingles);
        $this->assertStringStartsWith('2026-11-28', (string) $atualizado->nivel_atualizado_em);
    }

    public function test_flashcard_e_quiz_sem_dificuldade_usam_o_nivel_do_aluno(): void
    {
        $user = $this->createUser('user', ['nivel_cefr' => 'B1', 'nivel_ingles' => 'intermediario']);
        $this->actingAs($user);

        $this->postJson('/flashcards', ['frente' => 'Hello', 'verso' => 'Olá']);
        $this->assertResponseCode(201);
        $this->assertSame('intermediario', $this->tabela('Flashcards')->where('usuario_id', $user->id)->value('nivel_dificuldade'));

        // Informada, a dificuldade do formulário vale
        $this->postJson('/flashcards', ['frente' => 'Bye', 'verso' => 'Tchau', 'nivel_dificuldade' => 'avancado']);
        $this->assertSame(1, $this->tabela('Flashcards')->where('usuario_id', $user->id)->where('nivel_dificuldade', 'avancado')->count());

        $this->postJson('/quizes', ['titulo' => 'Meu quiz']);
        $this->assertResponseCode(201);
        $this->assertSame('intermediario', $this->tabela('Quizes')->where('usuario_id', $user->id)->value('nivel_dificuldade'));
    }

    public function test_frases_de_pronuncia_seguem_o_nivel_do_aluno(): void
    {
        $iniciante = $this->createUser('user', ['nivel_cefr' => 'A1']);
        $this->actingAs($iniciante);
        // Frase longa demais para um A1: não aparece
        $this->insert('Prompts', [
            'usuario_id' => $iniciante->id,
            'texto_original' => 'Although the weather forecast predicted heavy rain all weekend, we decided to go camping anyway.',
            'idioma_original' => 'en-US',
        ]);

        $this->getJson('/pronuncia/frases?limite=8');
        $frases = $this->responseJson()['data'];
        $this->assertCount(8, $frases);
        foreach ($frases as $frase) {
            $this->assertSame('basica', $frase['origem']);
            $this->assertLessThanOrEqual(7, str_word_count($frase['texto']));
        }

        $avancado = $this->createUser('user', ['nivel_cefr' => 'C2']);
        $this->actingAs($avancado);
        $this->getJson('/pronuncia/frases?limite=8');
        $palavras = array_map(fn ($f) => str_word_count($f['texto']), $this->responseJson()['data']);
        // As básicas do C2 são bem mais longas que as do A1
        $this->assertGreaterThan(8, min($palavras));
    }
}
