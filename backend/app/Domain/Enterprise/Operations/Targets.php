<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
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
     * @return list<array{target: EnterpriseTarget, now: Metric, state: string, exception: ?EnterpriseTargetException}> of processes the reader may see
     */
    public function of(LegalEntity $company, DateRange $days, User $reader): array
    {
        $open = $this->processes->openTo($reader, $company);

        return $this->standing($company)->filter(static fn (EnterpriseTarget $one): bool => isset($open[$one->process]))->map(fn (EnterpriseTarget $one): array => $this->judged($one, $company, $days))->values()->all();
    }

    /** @return Collection<int, EnterpriseTarget> */
    public function standing(LegalEntity $company): Collection
    {
        return EnterpriseTarget::query()->with(['owner', 'exceptions' => static fn ($some) => $some->whereNull('ended_at')])->where('legal_entity_id', $company->id)->where('state', EnterpriseTarget::APPROVED)->orderBy('process')->orderBy('measure')->get();
    }

    /** @return array{target: EnterpriseTarget, now: Metric, state: string, exception: ?EnterpriseTargetException} */
    private function judged(EnterpriseTarget $one, LegalEntity $company, DateRange $days): array
    {
        $now = Measures::of($one->measure, $this->looks->one($company, $one->process, $days), $days);
        $exception = $one->exceptions->first(static fn (EnterpriseTargetException $its): bool => $its->from_day->toDateString() <= $days->endDate() && $its->until_day->toDateString() >= $days->startDate());
        $value = $now->money() === null ? $now->decimal() : (string) $now->money()->amount;
        $isOfItsMoney = $now->money() === null || $now->money()->currency === trim((string) $one->currency);

        return ['target' => $one, 'now' => $now, 'exception' => $exception, 'state' => match (true) {
            $one->from_day->toDateString() > $days->endDate(), $one->until_day !== null && $one->until_day->toDateString() < $days->startDate() => self::NOT_THEN,
            $exception !== null => self::EXCEPTED,
            $value === null || $now->isRange() || ! $isOfItsMoney => self::NOT_KNOWN,
            default => Measures::isKept($one->measure, $value, (string) $one->value) ? self::KEPT : self::MISSED,
        }];
    }
}
