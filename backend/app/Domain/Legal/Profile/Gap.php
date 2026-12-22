<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

/**
 * One thing an entity's record was asked for, and how it answered.
 *
 * The four states are the ones the Quality Centre uses, so that a reader meets one vocabulary. What
 * nobody recorded is `unknown` and never a pass. What is recorded and falls short is `confirmed`:
 * the shortfall was measured.
 */
final readonly class Gap
{
    public const CONFIRMED = 'confirmed';

    public const WARNING = 'warning';

    public const UNKNOWN = 'unknown';

    public const HEALTHY = 'healthy';

    /** Worst first, which is how several are summed up in one word. */
    public const STATES = [self::CONFIRMED, self::UNKNOWN, self::WARNING, self::HEALTHY];

    public function __construct(
        /** The part of the record it belongs to: one of {@see MinimumEvidence::SECTIONS}. */
        public string $section,
        /** What was asked for: a kind of fact, a field of the identity, or a kind of record. */
        public string $about,
        public string $state,
        /** The reason, as a word the language files have a sentence for. */
        public string $because,
        /** How many rows it is true of, where the answer is made of rows. */
        public int $rows = 0,
        /** The first few of them, so that a page can take a reader to each. */
        public array $ids = [],
    ) {}

    /** @param  iterable<self>  $gaps */
    public static function worstOf(iterable $gaps): string
    {
        $found = [];

        foreach ($gaps as $gap) {
            $found[$gap->state] = true;
        }

        foreach (self::STATES as $state) {
            if (isset($found[$state])) {
                return $state;
            }
        }

        // Nothing was asked, so nothing is known.
        return self::UNKNOWN;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'section' => $this->section,
            'about' => $this->about,
            'state' => $this->state,
            'because' => $this->because,
            'rows' => $this->rows,
            'ids' => $this->ids,
        ];
    }
}
