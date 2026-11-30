<?php

namespace App\Services;

use App\Models\Certificado;
use App\Models\Nivelamento;
use App\Models\User;
use App\Support\NivelCefr;

/**
 * Certificados do aluno: o de nível (emitido ao concluir o nivelamento) e o de conclusão de nível
 * da trilha (o tipo já existe; a emissão entra quando a trilha de lições existir).
 *
 * Cada certificado tem um código público (ex.: BR-7KQ2-M9XA) que qualquer pessoa confere em
 * /certificados/{codigo}, sem login. A verificação mostra só o necessário: nome, tipo, nível e data.
 */
class CertificadoService
{
    /** Sem 0/O e 1/I/L, que se confundem ao digitar o código */
    private const ALFABETO = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Emite o certificado de nível de um nivelamento concluído (um por teste).
     */
    public function emitirNivelamento(Nivelamento $nivelamento): Certificado
    {
        $existente = Certificado::where('nivelamento_id', $nivelamento->getKey())->first();
        if ($existente) {
            return $existente;
        }

        $nome = (string) User::whereKey((int) $nivelamento->getAttribute('usuario_id'))->value('nome');

        return Certificado::create([
            'codigo' => self::novoCodigo(),
            'usuario_id' => (int) $nivelamento->getAttribute('usuario_id'),
            'tipo' => 'nivelamento',
            'nivelamento_id' => (int) $nivelamento->getKey(),
            'nivel' => (string) $nivelamento->getAttribute('nivel_resultado'),
            'dados' => [
                'nome' => $nome,
                'niveis' => (array) ($nivelamento->getAttribute('niveis_habilidades') ?: ['gramatica' => $nivelamento->getAttribute('nivel_resultado')]),
                'modo' => (string) $nivelamento->getAttribute('modo'),
            ],
        ]);
    }

    /**
     * Emite o certificado de conclusão de um nível da trilha (um por nível).
     */
    public function emitirTrilha(int $usuarioId, string $nivel): Certificado
    {
        $existente = Certificado::where(['usuario_id' => $usuarioId, 'tipo' => 'trilha', 'nivel' => $nivel])->first();
        if ($existente) {
            return $existente;
        }

        return Certificado::create([
            'codigo' => self::novoCodigo(),
            'usuario_id' => $usuarioId,
            'tipo' => 'trilha',
            'nivelamento_id' => null,
            'nivel' => $nivel,
            'dados' => ['nome' => (string) User::whereKey($usuarioId)->value('nome'), 'niveis' => [], 'modo' => null],
        ]);
    }

    /**
     * Certificados do aluno, do mais recente para o mais antigo.
     *
     * @return list<array<string, mixed>>
     */
    public function doUsuario(int $usuarioId): array
    {
        return Certificado::where('usuario_id', $usuarioId)
            ->orderByDesc('emitido_em')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Certificado $c) => $this->publico($c))
            ->all();
    }

    /**
     * Verificação pública pelo código (null se não existe).
     *
     * @return array<string, mixed>|null
     */
    public function verificar(string $codigo): ?array
    {
        $certificado = Certificado::where('codigo', mb_strtoupper(trim($codigo)))->first();

        return $certificado ? $this->publico($certificado) : null;
    }

    /**
     * Código novo e único, no formato BR-XXXX-XXXX.
     */
    public static function novoCodigo(): string
    {
        do {
            $parte = fn () => implode('', array_map(fn () => self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)], range(1, 4)));
            $codigo = 'BR-'.$parte().'-'.$parte();
        } while (Certificado::where('codigo', $codigo)->exists());

        return $codigo;
    }

    /**
     * O que o certificado mostra (o mesmo para o dono e para quem verifica).
     *
     * @return array<string, mixed>
     */
    private function publico(Certificado $c): array
    {
        $dados = (array) $c->getAttribute('dados');
        $nivel = (string) $c->getAttribute('nivel');

        return [
            'codigo' => (string) $c->getAttribute('codigo'),
            'tipo' => (string) $c->getAttribute('tipo'),
            'nome' => (string) ($dados['nome'] ?? ''),
            'nivel' => $nivel,
            'niveis' => self::niveisNaOrdem((array) ($dados['niveis'] ?? [])),
            'modo' => $dados['modo'] ?? null,
            'emitido_em' => $c->getAttribute('emitido_em')->toAtomString(),
            'valido' => NivelCefr::valido($nivel),
        ];
    }

    /**
     * Níveis por habilidade na ordem das etapas (o jsonb não guarda a ordem das chaves).
     *
     * @param  array<string, mixed>  $niveis
     * @return array<string, string|null>
     */
    private static function niveisNaOrdem(array $niveis): array
    {
        $ordem = array_merge(['gramatica'], NivelamentoHabilidadesService::OPCIONAIS);

        return array_intersect_key(array_merge(array_fill_keys($ordem, null), $niveis), $niveis);
    }
}
