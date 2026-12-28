<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseTargetException;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/** How the targets of a company stand over some days. Only an approved one is a target, and only a value that is known is judged. */
final readonly class Targets
{
    public const KEPT = 'kept';

    public const MISSED = 'missed';

    public const EXCEPTED = 'excepted';

    public const NOT_KNOWN = 'not_known';

    /** It counts from a day that is not in these, or ended before them. */
    public const NOT_THEN = 'not_then';

    public const STATES = [self::KEPT, self::MISSED, self::EXCEPTED, self::NOT_KNOWN, self::NOT_THEN];

    public function __construct(private Looks $looks, private Processes $processes) {}

    /**
     * @return list<array{target: EnterpriseTarget, now: Metric, state: string, exception: ?EnterpriseTargetException, over: ?DateRange, cases: int}> of processes the reader may see: `over` are the days it was measured on, where these are not all
     */
    public function of(LegalEntity $company, DateRange $days, ?User $reader): array
    {
        $open = $this->processes->openTo($reader, $company);

        return $this->standing($company)->filter(static fn (EnterpriseTarget $one): bool => isset($open[$one->process]))->map(fn (EnterpriseTarget $one): array => $this->judged($one, $company, $days))->values()->all();
    }

    /** @return Collection<int, EnterpriseTarget> */
    public function standing(LegalEntity $company): Collection
    {
        return EnterpriseTarget::query()->with(['owner', 'exceptions' => static fn ($some) => $some->whereNull('ended_at')])->where('legal_entity_id', $company->id)->where('state', EnterpriseTarget::APPROVED)->orderBy('process')->orderBy('measure')->get();
    }

    /**
     * Judged on the days on which it counts, without the excepted ones. These fall apart where an exception lies in the
     * middle: then each stretch is judged by itself, and one that missed it is not made good by another.
     *
     * @return array{target: EnterpriseTarget, now: Metric, state: string, exception: ?EnterpriseTargetException, over: ?DateRange, cases: int}
     */
    private function judged(EnterpriseTarget $one, LegalEntity $company, DateRange $days): array
    {
        $exceptions = $one->exceptions->filter(static fn (EnterpriseTargetException $its): bool => $its->from_day->toDateString() <= $days->endDate() && $its->until_day->toDateString() >= $days->startDate())->sortBy('from_day')->values();
        $told = static fn (string $state, Metric $now, ?DateRange $over = null, int $cases = 0): array => ['target' => $one, 'now' => $now, 'state' => $state, 'exception' => $exceptions->first(), 'over' => $over === null || $over->key() === $days->key() ? null : $over, 'cases' => $cases];
        [$from, $until] = [max($one->from_day->toDateString(), $days->startDate()), min($one->until_day?->toDateString() ?? $days->endDate(), $days->endDate())];

        if ($from > $until) {
            return $told(self::NOT_THEN, Metric::unavailable(Unavailable::NO_ACTIVITY));
        }

        $found = [];

        foreach (self::without($from, $until, $exceptions->all()) as $over) {
            $look = $this->looks->one($company, $one->process, $over);
            $now = Measures::of($one->measure, $look, $over);
            $found[] = $told($this->stateOf($one, $now), $now, $over, $look->mined?->cases() ?? 0);
        }

        $of = static fn (string $state): ?array => array_find($found, static fn (array $its): bool => $its['state'] === $state);

        // With no day left nothing is judged, and what it came to stands beside the exception.
        return $of(self::MISSED) ?? $of(self::KEPT) ?? $of(self::NOT_KNOWN) ?? $told(self::EXCEPTED, Measures::of($one->measure, $this->looks->one($company, $one->process, $all = DateRange::of($from, $until)), $all));
    }

    private function stateOf(EnterpriseTarget $one, Metric $now): string
    {
        $value = $now->money() === null ? $now->decimal() : (string) $now->money()->amount;
        $isOfItsMoney = $now->money() === null || $now->money()->currency === trim((string) $one->currency);

        return match (true) {
            $value === null || $now->isRange() || ! $isOfItsMoney => self::NOT_KNOWN,
            default => Measures::isKept($one->measure, (string) $value, (string) $one->value) ? self::KEPT : self::MISSED,
        };
    }

    /**
     * What is left of some days without the excepted ones, the latest first.
     *
     * @param  list<EnterpriseTargetException>  $exceptions  by their first day
     * @return list<DateRange>
     */
    private static function without(string $from, string $until, array $exceptions): array
    {
        $left = [];

        foreach ($exceptions as $its) {
            $its->from_day->toDateString() > $from && array_unshift($left, DateRange::of($from, min($until, $its->from_day->subDay()->toDateString())));
            $from = max($from, $its->until_day->addDay()->toDateString());
        }

        $from <= $until && array_unshift($left, DateRange::of($from, $until));

        return $left;
    }
}
