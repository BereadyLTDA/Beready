<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nível do CEFR no usuário (A1 a C2), com a origem (autodeclarado ou teste), e modos de tamanho
 * do teste de nivelamento (rápido, moderado, completo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('nivel_cefr', 2)->nullable();
            // autodeclarado (cadastro ou perfil) ou teste (resultado do nivelamento)
            $table->string('nivel_origem', 20)->nullable();
            $table->timestamp('nivel_atualizado_em')->nullable();
        });

        Schema::table('nivelamentos', function (Blueprint $table) {
            $table->string('modo', 10)->default('rapido');
            $table->unsignedSmallInteger('total_questoes')->default(15);
            // Nível da primeira questão; o voltar refaz o caminho adaptativo a partir dele
            $table->string('nivel_inicial', 2)->default('B1');
        });

        // Os testes feitos antes tinham 12 questões e começavam no B1
        DB::table('nivelamentos')->update(['total_questoes' => 12]);

        // Quem já fez o teste fica com o último resultado; os outros, com o nível que declararam
        $ultimos = DB::table('nivelamentos')
            ->whereNotNull('concluido_em')
            ->orderBy('concluido_em')
            ->get(['usuario_id', 'nivel_resultado', 'concluido_em']);
        foreach ($ultimos as $n) {
            DB::table('users')->where('id', $n->usuario_id)->update([
                'nivel_cefr' => $n->nivel_resultado,
                'nivel_origem' => 'teste',
                'nivel_atualizado_em' => $n->concluido_em,
            ]);
        }

        foreach (['iniciante' => 'A1', 'intermediario' => 'B1', 'avancado' => 'C1'] as $antigo => $cefr) {
            DB::table('users')->whereNull('nivel_cefr')->where('nivel_ingles', $antigo)->update([
                'nivel_cefr' => $cefr,
                'nivel_origem' => 'autodeclarado',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('nivelamentos', fn (Blueprint $table) => $table->dropColumn(['modo', 'total_questoes', 'nivel_inicial']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['nivel_cefr', 'nivel_origem', 'nivel_atualizado_em']));
    }
};
