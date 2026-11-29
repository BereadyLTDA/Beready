<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nivelamento por habilidades: além de gramática e vocabulário (as questões adaptativas), o aluno
 * pode incluir leitura (texto + perguntas), escrita (avaliada pela IA) e fala (leitura em voz alta
 * e resposta livre). Também registra as trocas de questão, com o motivo, para revisar as ruins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nivelamentos', function (Blueprint $table) {
            // Habilidades escolhidas (gramatica sempre), etapa atual e o estado de cada etapa
            $table->jsonb('habilidades')->default('["gramatica"]');
            $table->string('etapa', 20)->default('gramatica');
            $table->jsonb('etapas')->default('{}');
            $table->unsignedTinyInteger('trocas_usadas')->default(0);
            // Nível de cada habilidade no fim ({gramatica: B1, leitura: B2, ...})
            $table->jsonb('niveis_habilidades')->nullable();
        });

        Schema::create('nivelamento_textos', function (Blueprint $table) {
            $table->id();
            $table->string('nivel', 2)->index();
            $table->string('titulo', 120);
            $table->text('texto');
            // [{enunciado, alternativas: [4], correta: 0-3}]
            $table->jsonb('perguntas');
        });

        Schema::create('nivelamento_tarefas_escrita', function (Blueprint $table) {
            $table->id();
            $table->string('nivel', 2)->index();
            $table->text('enunciado');
        });

        Schema::create('nivelamento_itens_fala', function (Blueprint $table) {
            $table->id();
            $table->string('nivel', 2);
            // leitura (ler em voz alta) ou pergunta (responder livremente)
            $table->string('tipo', 20);
            $table->text('texto');
            $table->index(['nivel', 'tipo']);
        });

        Schema::create('nivelamento_trocas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nivelamento_id')->constrained('nivelamentos')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('questao_id')->constrained('nivelamento_questoes')->cascadeOnDelete();
            // nao_entendi ou com_problema
            $table->string('motivo', 20);
            $table->timestamp('criado_em')->useCurrent();
            $table->index('questao_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nivelamento_trocas');
        Schema::dropIfExists('nivelamento_itens_fala');
        Schema::dropIfExists('nivelamento_tarefas_escrita');
        Schema::dropIfExists('nivelamento_textos');
        Schema::table('nivelamentos', function (Blueprint $table) {
            $table->dropColumn(['habilidades', 'etapa', 'etapas', 'trocas_usadas', 'niveis_habilidades']);
        });
    }
};
