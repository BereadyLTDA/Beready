<?php

use App\Services\CertificadoService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Certificados com código de verificação público: o de nível do nivelamento (emitido ao concluir o
 *   teste) e o de conclusão de nível da trilha (preparado para quando a trilha existir). Os dados
 *   ficam congelados no momento da emissão (nome, nível), como num certificado em papel.
 * - Tutoriais que o aluno já viu (o "?" de cada tela abre sozinho só na primeira visita).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificados', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            // nivelamento ou trilha
            $table->string('tipo', 20);
            $table->foreignId('nivelamento_id')->nullable()->constrained('nivelamentos')->cascadeOnDelete();
            $table->string('nivel', 2);
            // {nome, niveis, modo, ...} no momento da emissão
            $table->jsonb('dados');
            $table->timestamp('emitido_em')->useCurrent();
            $table->index(['usuario_id', 'emitido_em']);
        });

        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->jsonb('tutoriais_vistos')->default('[]');
        });

        // Quem já concluiu o nivelamento recebe o certificado de cada teste concluído
        $concluidos = DB::table('nivelamentos')
            ->join('users', 'users.id', '=', 'nivelamentos.usuario_id')
            ->whereNotNull('nivelamentos.concluido_em')
            ->whereNotNull('nivelamentos.nivel_resultado')
            ->orderBy('nivelamentos.id')
            ->get(['nivelamentos.id', 'nivelamentos.usuario_id', 'nivelamentos.nivel_resultado', 'nivelamentos.modo', 'nivelamentos.niveis_habilidades', 'nivelamentos.concluido_em', 'users.nome']);
        foreach ($concluidos as $n) {
            $niveis = $n->niveis_habilidades ? json_decode((string) $n->niveis_habilidades, true) : ['gramatica' => $n->nivel_resultado];
            DB::table('certificados')->insert([
                'codigo' => CertificadoService::novoCodigo(),
                'usuario_id' => $n->usuario_id,
                'tipo' => 'nivelamento',
                'nivelamento_id' => $n->id,
                'nivel' => $n->nivel_resultado,
                'dados' => json_encode(['nome' => (string) $n->nome, 'niveis' => $niveis, 'modo' => $n->modo], JSON_UNESCAPED_UNICODE),
                'emitido_em' => $n->concluido_em,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('preferencias_usuario', function (Blueprint $table) {
            $table->dropColumn('tutoriais_vistos');
        });
        Schema::dropIfExists('certificados');
    }
};
