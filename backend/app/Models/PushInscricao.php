<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Inscrição de notificação no navegador (Web Push) de um aparelho do aluno. */
class PushInscricao extends Model
{
    protected $table = 'push_inscricoes';

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = ['usuario_id', 'endpoint', 'p256dh', 'auth'];

    /**
     * @var list<string>
     */
    protected $hidden = ['p256dh', 'auth'];
}
