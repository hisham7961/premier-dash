<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** One system a company is told by, as its page says it: how it does, how far it goes, what is missing and the one next step. */
final readonly class ConnectedSystem
{
    /** Tables somebody brings. Nobody asks them, so they neither do well nor badly. */
    public const BY_FILE = 'by_file';

    /** An account of this company, whose sources all belong to others: how they are read is told there. */
    public const NOT_HERE = 'not_here';

    /** Ended by somebody. What it told stays. */
    public const ENDED = 'ended';

    /** In the order somebody has to know of them. */
    public const STATES = ['failing', 'halted', 'degraded', 'unknown', 'healthy', self::NOT_HERE, self::BY_FILE, self::ENDED];

    /**
     * @param  array{en: string, ar: string}  $provider
     * @param  array{code: string, en: string, ar: string}|null  $why
     * @param  array{code: string, en: string, ar: string}|null  $next
     * @param  ?CarbonImmutable  $since  everything that is read is there from here on, by the clock of its source; null with `$until` is from its beginning
     * @param  ?CarbonImmutable  $until  up to where everything that is read was read whole; null is never yet
     * @param  list<array{en: string, ar: string}>  $missing
     */
    public function __construct(
        public string $key,
        public LegalEntity $company,
        public string $name,
        public array $provider,
        public string $area,
        public string $state,
        public ?array $why,
        public ?array $next,
        public ?CarbonImmutable $since,
        public ?CarbonImmutable $until,
        public array $missing,
        public ?CarbonImmutable $rightEndsAt,
        public string $link,
    ) {}

    /** How something stands, in one word that every page and every employee says. */
    public static function inWords(string $state): Said
    {
        return Said::of((in_array($state, [self::NOT_HERE, self::BY_FILE, self::ENDED], true) ? 'enterprise_center.connected.states.' : 'enterprise_runs.health.').$state);
    }

    /** What is tried again by itself waits for nobody. */
    public function needsSomebody(): bool
    {
        return $this->next !== null && $this->next['code'] !== 'wait';
    }

    /** Read whole at least once: before that nobody calls it well. */
    public function isWell(): bool
    {
        return $this->state === 'healthy' && $this->until !== null;
    }
}
