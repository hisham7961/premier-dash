<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

use App\Domain\Ai\Agents\TaskClass;
use App\Models\AiMessage;
use App\Models\AiModel;

/**
 * What came back, with everything needed to judge it.
 *
 * Deliberately not just text. An answer carries the blocks a client may render, the sources
 * **the application** built from records it read, the evidence of which tools ran, and two
 * admissions the reader is entitled to:
 *
 * - `unverifiedFigures`: numbers the model wrote that nothing measured;
 * - `inventedReferences`: pseudonym tokens the model produced that were never issued.
 *
 * Both are usually empty. When they are not, the answer says so instead of reading as
 * confident. *"Never fabricate a number to make the conversation appear helpful."*
 */
final class Answer
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<array<string, mixed>>  $sources
     * @param  list<array<string, mixed>>  $evidence
     * @param  list<array{en: string, ar: string}>  $notes
     * @param  list<string>  $unverifiedFigures
     * @param  list<string>  $inventedReferences
     * @param  list<int>  $companyIds
     */
    public function __construct(
        public readonly string $state,
        public readonly array $blocks,
        public readonly ?string $text,
        public readonly array $sources,
        public readonly array $evidence,
        public readonly array $notes,
        public readonly array $unverifiedFigures,
        public readonly array $inventedReferences,
        public readonly array $companyIds,
        public readonly ?AiModel $model = null,
        public readonly ?string $classification = null,
        public readonly bool $minimised = false,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?string $cost = null,
        public readonly bool $costKnown = false,
        public readonly ?string $callId = null,
        public readonly int $toolCalls = 0,
        public readonly ?string $failure = null,
        /** @var array{en: string, ar: string}|null */
        public readonly ?array $said = null,
        public readonly ?string $detail = null,
        /**
         * Which runtime specialist answered, why it was chosen, and the limits it ran under.
         *
         * Null on a refusal that never reached classification — no company in scope, the
         * gateway switched off. §15 asks for owner-visible execution history, and a history
         * that records only the model would not answer the question the owner would actually
         * ask of it: why did the Tax specialist take a question about stock.
         */
        public readonly ?TaskClass $task = null,
        /**
         * Which way each compared figure actually moved, as the comparison engine measured it.
         *
         * Carried so that something can check the prose against it. Every figure in an answer
         * can be right and the sentence around them can still say the business grew in a period
         * the engine measured a fall in, and no other signal on this object catches that:
         * `unverifiedFigures` is about the digits and `inventedReferences` is about the names.
         * `BenchmarkScorer` scores FINANCIAL_REASONING from this, which is how that measure
         * came to measure something of its own rather than being NUMERICAL_ACCURACY restated.
         *
         * @var list<array{metric: string, direction: string}> `up`, `down`, `flat` or `unknown`.
         */
        public readonly array $movements = [],
        /**
         * What an answer about the law stands on, or null where the answer is about something else.
         *
         * @var array<string, mixed>|null As {@see LegalBasis::toArray()} builds it.
         */
        public readonly ?array $legal = null,
        /**
         * Everybody the lookups named whom the question or the answer calls by name. Kept with the
         * turn, for the next one to withhold what this one did; never shown to a client.
         *
         * @var list<array{kind: string, id: int|string, name: string}>
         */
        public readonly array $identities = [],
        /** @var list<string> permissions its reader has to hold besides those of the tools it was made with */
        public readonly array $restsOn = [],
    ) {}

    /**
     * An answer read out of records by the product itself. No model was asked, and nothing was sent anywhere.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<int>  $companyIds
     * @param  list<string>  $restsOn
     * @param  list<array<string, mixed>>  $sources
     */
    public static function outOfRecords(array $blocks, string $text, array $companyIds, array $restsOn, array $sources = []): self
    {
        return new self(
            state: AiMessage::ANSWERED, blocks: $blocks, text: $text, sources: $sources, evidence: [], notes: [], unverifiedFigures: [], inventedReferences: [], companyIds: $companyIds, restsOn: $restsOn,
        );
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @param  list<int>  $companyIds
     * @param  list<array<string, mixed>>  $evidence
     */
    public static function refused(
        string $failure,
        array $said,
        array $companyIds,
        ?string $detail = null,
        array $evidence = [],
    ): self {
        return new self(
            state: AiMessage::REFUSED,
            blocks: [Block::note($said['en'], 'warning')],
            text: null,
            sources: [],
            evidence: $evidence,
            notes: [$said],
            unverifiedFigures: [],
            inventedReferences: [],
            companyIds: $companyIds,
            failure: $failure,
            said: $said,
            detail: $detail,
        );
    }

    public function wasAnswered(): bool
    {
        return $this->state === AiMessage::ANSWERED;
    }

    /** Did anything about this answer fall short of what it appears to claim? */
    public function carriesDoubt(): bool
    {
        return $this->unverifiedFigures !== [] || $this->inventedReferences !== [];
    }

    /**
     * The blocks a client should draw, with the application's own notes appended.
     *
     * The doubts go last and in words, because a reader who stops reading at the figures is
     * exactly the reader they are for.
     *
     * @return list<array<string, mixed>>
     */
    public function rendered(bool $arabic = false): array
    {
        $blocks = $this->blocks;

        foreach ($this->notes as $note) {
            $blocks[] = Block::note($arabic ? $note['ar'] : $note['en'], 'info');
        }

        if ($this->unverifiedFigures !== []) {
            $blocks[] = Block::note($arabic
                ? 'هذه الأرقام وردت في الجواب ولم يقِسها النظام: '.implode('، ', $this->unverifiedFigures)
                    .'. تحقّق منها قبل الاعتماد عليها.'
                : 'These figures appear in the answer and were not measured by the system: '
                    .implode(', ', $this->unverifiedFigures).'. Check them before relying on them.',
                'warning');
        }

        if ($this->inventedReferences !== []) {
            /*
             * Named, and not described as deleted.
             *
             * This said the references "were dropped" while nothing anywhere removes them:
             * `Minimiser::restore()` iterates the tokens it issued and deliberately leaves an
             * unissued one in place — *"the owner reading a stray `[[C9]]` has been told
             * something true"* — and `Prose::flatten()` has no rule for `[[...]]` either. So
             * the token is still in the text above this note, and the note told the reader it
             * was gone. Corrected by saying what is actually true and naming them, which is
             * what the unverified-figures note three lines up already does with its figures.
             */
            $blocks[] = Block::note($arabic
                ? 'أشار الجواب إلى سجلات لم يقدّمها النظام. وتظهر هذه المراجع دون حلّها: '
                    .implode('، ', $this->inventedReferences).'.'
                : 'The answer referred to records the system did not provide. Those references are '
                    .'shown unresolved: '.implode(', ', $this->inventedReferences).'.',
                'warning');
        }

        return $blocks;
    }
}
