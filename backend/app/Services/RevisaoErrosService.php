<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\FlashcardTag;
use App\Models\PreferenciaUsuario;
use App\Models\Tag;
use App\Support\NivelCefr;
use Illuminate\Support\Facades\Log;

/**
 * Revisão dos erros: o que o aluno errou num quiz, numa lição da trilha ou na escrita vira
 * flashcard (com a tag "Erros para revisar"), e a repetição espaçada cobra de novo.
 *
 * - Só se a preferência erros_viram_flashcards estiver ligada (padrão: ligada).
 * - Não repete: um erro com a mesma frente de um card do aluno não cria outro.
 * - Respeita o limite de flashcards do plano: no limite, para de criar (sem erro para o aluno).
 * - O nivelamento fica de fora de propósito: virar card mostraria o gabarito do teste.
 */
class RevisaoErrosService
{
    public const TAG = 'Erros para revisar';

    private const COR_TAG = '#ef4444';

    /** Erros de uma vez (um quiz longo não enche a lista de cards) */
    private const MAXIMO_POR_VEZ = 10;

    public function __construct(
        private FlashcardService $flashcards,
        private PlanoLimiteService $limites,
    ) {}

    /**
     * Cria os cards dos erros. Devolve quantos foram criados.
     *
     * @param  list<array{frente: string, verso: string}>  $erros
     */
    public function registrar(int $usuarioId, array $erros, ?string $nivel = null): int
    {
        if (! $erros || ! $this->ligado($usuarioId)) {
            return 0;
        }

        $criados = 0;
        $tagId = null;
        foreach (array_slice($erros, 0, self::MAXIMO_POR_VEZ) as $erro) {
            $frente = mb_substr(trim($erro['frente']), 0, 500);
            $verso = mb_substr(trim($erro['verso']), 0, 1000);
            if ($frente === '' || $verso === '') {
                continue;
            }
            if (Flashcard::where('usuario_id', $usuarioId)->where('frente', $frente)->exists()) {
                continue;
            }
            if (! $this->limites->verificar($usuarioId, 'flashcards')['permitido']) {
                break;
            }

            try {
                $card = $this->flashcards->createFlashcard($usuarioId, array_filter([
                    'frente' => $frente,
                    'verso' => $verso,
                    'nivel_dificuldade' => $nivel ? NivelCefr::paraNivelIngles($nivel) : null,
                ]));
                $tagId ??= $this->tagDeErros($usuarioId);
                FlashcardTag::create(['flashcard_id' => (int) $card['id'], 'tag_id' => $tagId]);
                $criados++;
            } catch (\Throwable $e) {
                // A revisão dos erros é um extra: uma falha aqui não atrapalha o quiz ou a lição
                Log::warning('Revisão dos erros: card não criado: '.$e->getMessage());
            }
        }

        return $criados;
    }

    private function ligado(int $usuarioId): bool
    {
        $valor = PreferenciaUsuario::where('usuario_id', $usuarioId)->value('erros_viram_flashcards');

        return $valor === null || (bool) $valor;
    }

    private function tagDeErros(int $usuarioId): int
    {
        return (int) Tag::firstOrCreate(
            ['criado_por' => $usuarioId, 'nome' => self::TAG],
            ['cor' => self::COR_TAG, 'descricao' => 'Cards criados a partir dos erros em quizzes, lições e escrita', 'tag_sistema' => false],
        )->getKey();
    }
}
