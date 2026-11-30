<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lição da trilha de um nível (banco fixo); o gabarito dos exercícios nunca vai para o cliente. */
class TrilhaLicao extends Model
{
    protected $table = 'trilha_licoes';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['exercicios' => 'array', 'ordem' => 'integer'];
    }
}
