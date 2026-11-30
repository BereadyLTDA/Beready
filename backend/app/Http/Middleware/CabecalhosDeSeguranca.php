<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança em todas as respostas da API (JSON e redirecionamentos do login social).
 *
 * - nosniff: o navegador não "adivinha" o tipo do conteúdo;
 * - frame DENY: a API nunca aparece dentro de um iframe (clickjacking);
 * - no-referrer: links e redirecionamentos não vazam a URL da API (com o código do login social);
 * - Permissions-Policy: a API não usa câmera, microfone nem localização;
 * - HSTS: só em HTTPS, para o navegador não voltar a usar HTTP.
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
