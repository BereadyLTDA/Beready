<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Como o quiz é estudado, escolhido ao criar: alternativas (múltipla escolha), escrita
 * (digitar a resposta) ou áudio (ouvir a pergunta em vez de ler).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizes', function (Blueprint $table) {
            $table->string('modo_estudo', 20)->default('alternativas');
        });
    }

    public function down(): void
    {
        Schema::table('quizes', function (Blueprint $table) {
            $table->dropColumn('modo_estudo');
        });
    }
};
