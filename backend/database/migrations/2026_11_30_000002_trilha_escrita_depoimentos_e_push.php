<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Trilha de lições por nível (A1 a C2): as lições (banco fixo, na migration seguinte) e o
 *   progresso de cada aluno; concluir todas de um nível emite o certificado de conclusão de nível.
 * - Escrita corrigida pela IA (fora do nivelamento), com o histórico das tentativas.
 * - Depoimentos dos alunos (aparecem na página "Sobre" depois de aprovados por um admin).
 * - Inscrições de notificação no navegador (Web Push).
 * - Preferência: os erros (quiz, trilha, escrita) viram flashcards para revisar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trilha_licoes', function (Blueprint $table) {
            $table->id();
            $table->string('nivel', 2);
            $table->unsignedTinyInteger('ordem');
            $table->string('slug', 60)->unique();
            $table->string('titulo', 120);
            $table->string('objetivo', 200);
            $table->text('explicacao');
            // Lista de exercícios: tipo, enunciado, alternativas/correta ou resposta/aceitas, explicacao
            $table->jsonb('exercicios');
            $table->index(['nivel', 'ordem']);
        });

        Schema::create('trilha_progresso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('licao_id')->constrained('trilha_licoes')->cascadeOnDelete();
            $table->unsignedTinyInteger('melhor_nota')->default(0);
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->timestamp('concluida_em')->nullable();
            $table->timestamp('atualizado_em')->useCurrent();
            $table->unique(['usuario_id', 'licao_id']);
        });

        Schema::create('escrita_tentativas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('nivel_tarefa', 2);
            $table->text('enunciado');
            $table->text('texto');
            $table->string('nivel', 2);
            $table->jsonb('criterios')->nullable();
            $table->text('feedback')->nullable();
            $table->jsonb('correcoes')->nullable();
            $table->boolean('estimado')->default(false);
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['usuario_id', 'criado_em']);
        });

        Schema::create('depoimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('texto');
            $table->unsignedTinyInteger('nota');
            // pendente, aprovado ou recusado
            $table->string('status', 20)->default('pendente');
            $table->timestamp('criado_em')->useCurrent();
            $table->timestamp('moderado_em')->nullable();
            $table->index('status');
        });

        Schema::create('push_inscricoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('endpoint', 1000)->unique();
            $table->string('p256dh', 200);
            $table->string('auth', 100);
            $table->timestamp('criado_em')->useCurrent();
        });

        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->boolean('erros_viram_flashcards')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->dropColumn('erros_viram_flashcards');
        });
        Schema::dropIfExists('push_inscricoes');
        Schema::dropIfExists('depoimentos');
        Schema::dropIfExists('escrita_tentativas');
        Schema::dropIfExists('trilha_progresso');
        Schema::dropIfExists('trilha_licoes');
    }
};
