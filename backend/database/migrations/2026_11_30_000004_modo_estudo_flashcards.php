<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Como o card é estudado: virar (ver a resposta), escrever (digitar a resposta) ou falar
 * (responder em voz alta, com o reconhecimento de voz do navegador).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flashcards', function (Blueprint $table) {
            $table->string('modo_estudo', 10)->default('virar');
        });
    }

    public function down(): void
    {
        Schema::table('flashcards', function (Blueprint $table) {
            $table->dropColumn('modo_estudo');
        });
    }
};
