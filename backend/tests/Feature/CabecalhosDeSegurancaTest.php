<?php

namespace Tests\Feature;

use Tests\ApiTestCase;

/**
 * Cabeçalhos de segurança em todas as respostas da API.
 */
class CabecalhosDeSegurancaTest extends ApiTestCase
{
    public function test_respostas_da_api_trazem_os_cabecalhos_de_seguranca(): void
    {
        foreach (['/planos', '/rota-que-nao-existe'] as $rota) {
            $this->getJson($rota);
            $headers = $this->ultimaResposta->headers;
            $this->assertSame('nosniff', $headers->get('X-Content-Type-Options'), $rota);
            $this->assertSame('DENY', $headers->get('X-Frame-Options'), $rota);
            $this->assertSame('no-referrer', $headers->get('Referrer-Policy'), $rota);
            $this->assertStringContainsString('camera=()', (string) $headers->get('Permissions-Policy'), $rota);
            // Sem HTTPS, sem HSTS (o navegador ignoraria e atrapalharia o desenvolvimento local)
            $this->assertNull($headers->get('Strict-Transport-Security'), $rota);
        }
    }

    public function test_hsts_so_em_https(): void
    {
        $this->getJson('https://localhost/planos');

        $this->assertSame('max-age=31536000; includeSubDomains', $this->ultimaResposta->headers->get('Strict-Transport-Security'));
    }
}
