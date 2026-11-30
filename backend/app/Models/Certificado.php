<?php

namespace App\Models;

use App\Models\Concerns\SerializaDatasComoCake;
use Illuminate\Database\Eloquent\Model;

/**
 * Certificado com código de verificação público. Os dados (nome, níveis) ficam congelados na
 * emissão: mudar o nome no perfil depois não altera um certificado já emitido.
 */
class Certificado extends Model
{
    use SerializaDatasComoCake;

    public const TIPOS = ['nivelamento', 'trilha'];

    protected $table = 'certificados';

    public const CREATED_AT = 'emitido_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['codigo', 'usuario_id', 'tipo', 'nivelamento_id', 'nivel', 'dados'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dados' => 'array',
            'emitido_em' => 'datetime',
        ];
    }
}
