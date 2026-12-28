<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;
use Closure;

/**
 * One engine telling of one thing. Several of one cause are one alert, and each stays readable in it with where it
 * is from, how old it is and where it stands.
 */
final readonly class Signal
{
    public const OPEN = 'open';

    public const TAKEN = 'taken';

    public const PUT_OFF = 'put_off';

    public const STATES = [self::OPEN, self::TAKEN, self::PUT_OFF];

    /** Whoever only passes on what another found. It never opens a matter again that was put off where it lives. */
    public const NOTICES = 'notices';

    /** Before the name of a guardian, which speaks for itself: four of them who see one matter are four. */
    public const GUARDIAN = 'guardian.';

    /**
     * @param  string  $kind  `<piece>.<what>`, as what waits is named in the inbox
     * @param  string  $severity  one of `Severity::ALL`
     * @param  string|null  $since  the day it began, or was first told on, null where nobody said
     * @param  Closure(): array{title: Said, says: ?Said}  $words  read only of what is shown: there may be thousands
     * @param  list<string>  $causes  what it is about, `payout:12:po-7`. Two that share one tell of the same thing
     * @param  list<string>  $areas  of `EnterpriseHealth::DIMENSIONS`
     * @param  Metric|null  $worth  what hangs on it, where that is an amount
     * @param  string|null  $sure  high, medium or low, null where nobody said
     * @param  string|null  $asOf  how old what it rests on is
     * @param  array{n: int, ids: list<int|string>|null}|null  $holds  of a line that counts several things how many they are, and which where all of them are known
     * @param  list<int>  $earlier  other records of this kind that told of the same matter before
     */
    public function __construct(
        public string $from,
        public string $kind,
        public int $record,
        public int $company,
        public string $severity,
        public string $state,
        public ?string $since,
        public Closure $words,
        public ?string $link,
        public array $causes = [],
        public array $areas = [],
        public ?string $due = null,
        public ?int $holder = null,
        public ?Metric $worth = null,
        public ?string $sure = null,
        public ?string $asOf = null,
        public bool $isLaw = false,
        public ?string $effort = null,
        public ?string $until = null,
        public ?array $holds = null,
        public array $earlier = [],
    ) {}

    public function key(): string
    {
        return $this->kind.':'.$this->record;
    }

    /** What whoever told of it is called. */
    public static function nameOf(string $from): Said
    {
        return str_starts_with($from, self::GUARDIAN) ? Said::of('strategy_guard.guardians.'.substr($from, strlen(self::GUARDIAN)).'.name') : Said::of('enterprise_tower.from.'.$from);
    }
}
