<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * What one rule asked of one entity for one period, or about one thing that happened, worked out and
 * written nowhere.
 *
 * The walk of today writes each of them down as a duty. A look back at what is over writes down what
 * applied, and a comparison with the records writes nothing at all.
 */
final readonly class AskedDuty
{
    /**
     * @param  string  $key  what a duty of this rule is recorded under
     * @param  array{0: string, 1: string}  $which  the period and what set it off: with the key, what a duty is found by
     * @param  array{recurrence: string, period_start?: string|null, period_end?: string|null}  $when
     * @param  CarbonImmutable  $about  the day it was asked about: the last of its period where that is over, or the day it happened
     * @param  array<string, string>  $gaps  what was not on record, each with why
     * @param  array<string, mixed>  $behind  the shipments, the presence, the event or the registration it turns on
     * @param  array{facts_read: list<array<string, mixed>>, inputs: array<string, mixed>}  $read  the rows read and what they said
     * @param  array<string, mixed>  $evidence
     * @param  list<array<string, mixed>>  $reliefs  the reliefs that held on that day, in the columns they are kept in
     */
    public function __construct(
        public Jurisdiction $place,
        public CountryPack $pack,
        public LegalRule $rule,
        public LegalRuleVersion $version,
        public string $key,
        public array $which,
        public array $when,
        public CarbonImmutable $about,
        public RuleVerdict $verdict,
        public array $gaps,
        public Deadline $deadline,
        public array $behind,
        public array $read,
        public array $evidence,
        public array $reliefs = [],
    ) {}

    /** @param  list<array<string, mixed>>  $reliefs */
    public function relievedBy(array $reliefs): self
    {
        return new self(
            $this->place, $this->pack, $this->rule, $this->version, $this->key, $this->which, $this->when, $this->about,
            $this->verdict, $this->gaps, $this->deadline, $this->behind, $this->read, $this->evidence, $reliefs,
        );
    }

    /** Whether a relief took the whole duty away on that day. One that lowers a rate leaves a return to file. */
    public function isExcused(): bool
    {
        return array_any($this->reliefs, static fn (array $relief): bool => $relief['is_full'] === true);
    }

    /** The five columns a duty is found by. @return array<string, int|string> */
    public function identity(int $entityId): array
    {
        return [
            'legal_entity_id' => $entityId,
            'jurisdiction_id' => (int) $this->place->id,
            'obligation_key' => $this->key,
            'period_key' => $this->which[0],
            'trigger_key' => $this->which[1],
        ];
    }

    /** One name for the duty it is, whichever of several rules asked for it. */
    public function name(): string
    {
        return $this->place->id.'|'.$this->key.'|'.implode('|', $this->which);
    }
}
