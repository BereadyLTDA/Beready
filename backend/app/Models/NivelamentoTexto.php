<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Texto da etapa de leitura do nivelamento, com 3 perguntas de compreensão.
 * O gabarito (correta de cada pergunta) nunca vai para o cliente.
 */
class NivelamentoTexto extends Model
{
    protected $table = 'nivelamento_textos';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['perguntas' => 'array'];
    }
}
