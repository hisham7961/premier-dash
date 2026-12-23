<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

/**
 * Everything a status is worked out from, and nothing it is not.
 *
 * Ids, words and dates. No reference, no figure and no party's name, because this is what an
 * evaluation stores and what a replay reads back years later.
 */
final readonly class StatusBasis
{
    /**
     * @param  list<array{id: int, version: int, shows: string, standing: string, on: string}>  $evidence
     * @param  bool  $isUntold  its period was over when it was found, and nobody has taken it up since
     */
    public function __construct(
        public string $applicability,
        public string $rule,
        public string $today,
        public ?string $dueOn,
        public array $evidence,
        public ?string $indication,
        public int $nearDays,
        public bool $isUntold = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'applicability' => $this->applicability,
            'rule' => $this->rule,
            'today' => $this->today,
            'due_on' => $this->dueOn,
            'evidence' => $this->evidence,
            'indication' => $this->indication,
            'near_days' => $this->nearDays,
            // Said only where it is so: what was kept of every other duty reads as it did.
            ...($this->isUntold ? ['is_untold' => true] : []),
        ];
    }

    /** @param  array<string, mixed>  $stored */
    public static function fromArray(array $stored, ?string $applicability = null): self
    {
        /** @var list<array{id: int, version: int, shows: string, standing: string, on: string}> $evidence */
        $evidence = array_values((array) ($stored['evidence'] ?? []));

        return new self(
            applicability: $applicability ?? (string) ($stored['applicability'] ?? 'unknown'),
            rule: (string) ($stored['rule'] ?? RuleStanding::NAMES_NO_RULE),
            today: (string) ($stored['today'] ?? ''),
            dueOn: isset($stored['due_on']) ? (string) $stored['due_on'] : null,
            evidence: $evidence,
            indication: isset($stored['indication']) ? (string) $stored['indication'] : null,
            nearDays: (int) ($stored['near_days'] ?? 0),
            isUntold: ($stored['is_untold'] ?? false) === true,
        );
    }

    /** @return list<array{id: int, version: int, shows: string, standing: string, on: string}> */
    public function standing(string ...$standings): array
    {
        return array_values(array_filter(
            $this->evidence,
            static fn (array $record): bool => in_array($record['standing'], $standings, true),
        ));
    }
}
