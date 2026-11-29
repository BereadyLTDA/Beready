<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Item da etapa de fala: frase para ler em voz alta (leitura) ou pergunta para responder (pergunta). */
class NivelamentoItemFala extends Model
{
    public const LEITURA = 'leitura';

    public const PERGUNTA = 'pergunta';

    protected $table = 'nivelamento_itens_fala';

    public $timestamps = false;
}
