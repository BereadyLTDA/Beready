<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/** Depoimento de um aluno sobre o BeReady; só aparece na página "Sobre" depois de aprovado. */
class Depoimento extends Model
{
    use SerializaDatasComoCake;

    public const STATUS = ['pendente', 'aprovado', 'recusado'];

    protected $table = 'depoimentos';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['usuario_id', 'texto', 'nota', 'status', 'moderado_em'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['nota' => 'integer', 'criado_em' => 'datetime', 'moderado_em' => 'datetime'];
    }
}
