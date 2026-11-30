<?php

namespace App\Exceptions;

/**
 * Login social que criaria uma conta nova sem o aceite dos termos e da política de privacidade
 * (a pessoa não marcou o aceite na tela de login).
 */
class TermosNaoAceitosException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aceite os termos de uso e a política de privacidade para criar a conta', 422);
    }
}
