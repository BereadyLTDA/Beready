<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/** Progresso do aluno numa lição: melhor nota, tentativas e quando concluiu (nota de 70 ou mais). */
class TrilhaProgresso extends Model
{
    use SerializaDatasComoCake;

    protected $table = 'trilha_progresso';

    public const CREATED_AT = null;

    public const UPDATED_AT = 'atualizado_em';

    /**
     * @var list<string>
     */
    protected $fillable = ['usuario_id', 'licao_id', 'melhor_nota', 'tentativas', 'concluida_em'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['melhor_nota' => 'integer', 'tentativas' => 'integer', 'concluida_em' => 'datetime', 'atualizado_em' => 'datetime'];
    }
}
