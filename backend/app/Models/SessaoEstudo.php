<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/**
 * Um trecho de estudo (flashcards, quiz ou pronúncia) com a duração e a data,
 * usado no gráfico de tempo de estudo por semana.
 */
class SessaoEstudo extends Model
{
    use SerializaDatasComoCake;

    public const ATIVIDADES = ['flashcards', 'quiz', 'pronuncia', 'trilha', 'escrita'];

    protected $table = 'sessoes_estudo';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'usuario_id',
        'segundos',
        'atividade',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'segundos' => 'integer',
            'criado_em' => 'datetime',
        ];
    }
}
