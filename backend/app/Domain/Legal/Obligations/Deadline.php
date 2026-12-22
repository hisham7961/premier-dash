<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use Carbon\CarbonImmutable;

/**
 * A statutory date and what it rests on, or the reason there is none.
 *
 * Two states, and the absence is the interesting one. §9 forbids inventing a deadline, so most of
 * this class is about saying *why* a filing has no date — the rule names no dating rule, the dating
 * rule is not in force, its anchor is something this platform holds no record of — in a form the
 * screen can show. An obligation with no date and no reason reads as an oversight; an obligation
 * with no date and a reason reads as the truth about what is known.
 *
 * `null` is never a date here and never means "today".
 */
final readonly class Deadline
{
    private function __construct(
        public ?CarbonImmutable $on,
        public ?string $timezone,
        public ?string $basis,
        public ?int $ruleVersionId,
        public ?string $absent,
        public ?CarbonImmutable $movedFrom = null,
    ) {}

    /**
     * A date, the zone it falls in, the sentence explaining it, and the version that stated it.
     *
     * `$movedFrom` is the day it would have fallen on, where that version moves it off a day off.
     */
    public static function on(CarbonImmutable $on, string $timezone, string $basis, int $ruleVersionId, ?CarbonImmutable $movedFrom = null): self
    {
        return new self($on, $timezone, $basis, $ruleVersionId, null, $movedFrom);
    }

    /** No date, and the named reason there is none. */
    public static function none(string $because): self
    {
        return new self(null, null, null, null, $because);
    }

    public function exists(): bool
    {
        return $this->on instanceof CarbonImmutable;
    }

    /**
     * The columns an obligation carries for this deadline.
     *
     * All five together, always — a date without its zone is refused by
     * `legal_obligations_due_date_carries_its_zone`, and a date without its rule by
     * `legal_obligations_due_date_names_its_rule`. Returning them as one block is what keeps a
     * partial write from being expressible.
     *
     * @return array{due_on: ?string, due_moved_from: ?string, due_timezone: ?string, due_basis: ?string, due_rule_version_id: ?int}
     */
    public function columns(): array
    {
        return [
            'due_on' => $this->on?->toDateString(),
            'due_moved_from' => $this->movedFrom?->toDateString(),
            'due_timezone' => $this->timezone,
            'due_basis' => $this->basis,
            'due_rule_version_id' => $this->ruleVersionId,
        ];
    }
}
