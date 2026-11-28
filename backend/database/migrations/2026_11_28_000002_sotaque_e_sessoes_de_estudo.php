<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Sotaque preferido para ouvir as frases em inglês (en-US ou en-GB).
 * - Sessões de estudo com data: o tempo total continua em progresso_usuario, e cada sessão
 *   passa a ser guardada para o gráfico de tempo de estudo por semana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->string('sotaque', 5)->default('en-US');
        });

        Schema::create('sessoes_estudo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('segundos');
            $table->string('atividade', 20)->nullable();
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['usuario_id', 'criado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessoes_estudo');
        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->dropColumn('sotaque');
        });
    }
};
