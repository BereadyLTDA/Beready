<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/** Troca de questão no nivelamento, com o motivo (para revisar as questões ruins). */
class NivelamentoTroca extends Model
{
    use SerializaDatasComoCake;

    public const MOTIVOS = ['nao_entendi', 'com_problema'];

    protected $table = 'nivelamento_trocas';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['nivelamento_id', 'usuario_id', 'questao_id', 'motivo'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['criado_em' => 'datetime'];
    }
}
