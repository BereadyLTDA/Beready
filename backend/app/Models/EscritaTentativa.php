<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/** Texto escrito pelo aluno e a correção da IA (nível, critérios do CEFR, feedback e correções). */
class EscritaTentativa extends Model
{
    use SerializaDatasComoCake;

    protected $table = 'escrita_tentativas';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['usuario_id', 'nivel_tarefa', 'enunciado', 'texto', 'nivel', 'criterios', 'feedback', 'correcoes', 'estimado'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['criterios' => 'array', 'correcoes' => 'array', 'estimado' => 'boolean', 'criado_em' => 'datetime'];
    }
}
