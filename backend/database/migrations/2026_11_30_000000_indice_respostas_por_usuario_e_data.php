<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As respostas são sempre buscadas por aluno e período (histórico de progresso, meta do dia,
 * conquistas, relatório do estudo). O índice só por usuario_id obrigava a ler todas as respostas
 * do aluno para filtrar a data; com (usuario_id, criado_em) a consulta vai direto ao período.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('respostas_usuario', function (Blueprint $table) {
            $table->index(['usuario_id', 'criado_em'], 'respostas_usuario_usuario_criado_em');
        });
    }

    public function down(): void
    {
        Schema::table('respostas_usuario', function (Blueprint $table) {
            $table->dropIndex('respostas_usuario_usuario_criado_em');
        });
    }
};
