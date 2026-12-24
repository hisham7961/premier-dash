<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;
use JsonSerializable;

/**
 * What the compliance center has on record about something a company thinks of doing.
 *
 * It is told as it stands there. None of the states but the first says that nothing is in the way.
 */
final readonly class LegalStanding implements JsonSerializable
{
    /** Looked into, and nothing on record forbids it. The conditions still have to be met. */
    public const CLEAR = 'clear';

    /** Looked into, and something on record stands in the way. */
    public const BLOCKED = 'blocked';

    /** On record, and part of it is still open. */
    public const PARTLY_KNOWN = 'partly_known';

    /** Nobody has looked into it. */
    public const NOT_RESEARCHED = 'not_researched';

    /** This reader may not read the law of the company. */
    public const NOT_PERMITTED = 'not_permitted';

    /** The compliance center, or this part of it, is turned off. */
    public const OFF = 'off';

    public const STATES = [self::CLEAR, self::BLOCKED, self::PARTLY_KNOWN, self::NOT_RESEARCHED, self::NOT_PERMITTED, self::OFF];

    /**
     * @param  list<Said>  $blockers
     * @param  list<Said>  $conditions
     * @param  list<array{what: Said, metric: Metric}>  $costs  the ones that are known, each by itself and never added up
     * @param  list<LegalReference>  $references
     * @param  string|null  $asOf  the day the records and the rules in force were read
     * @param  string|null  $oldestOn  the oldest day of the research it rests on; null where it rests on none
     */
    public function __construct(
        public string $state,
        public array $blockers = [],
        public array $conditions = [],
        public array $costs = [],
        public array $references = [],
        public ?string $asOf = null,
        public ?string $oldestOn = null,
    ) {}

    public function said(): Said
    {
        return Said::of('strategy_core.law.'.$this->state);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'state' => $this->state, 'said' => $this->said(), 'blockers' => $this->blockers, 'conditions' => $this->conditions,
            'costs' => $this->costs, 'references' => $this->references, 'as_of' => $this->asOf,
            'oldest_on' => $this->oldestOn,
        ];
    }
}
