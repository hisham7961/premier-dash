<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Support\ReadOnce;
use App\Models\StrategyInboxMark;
use App\Models\User;

/**
 * What this reader does not want to be told of before its day, of things that have no putting off of their own. It is
 * kept where the inbox keeps it, so that a thing put off there is put off here. Graver than it was, it is back, and so is a
 * line that counts several things when another joins them.
 */
final readonly class PutOffHere
{
    /**
     * @param  array<int, PutOff>  $by
     * @param  array<int, array<string, array{n: int, ids: list<int|string>|null}>>  $held  what a line held when it was put off, by company and thing
     */
    private function __construct(private array $by, private array $held) {}

    /** @param  non-empty-list<int>  $companies */
    public static function of(User $reader, array $companies): self
    {
        return ReadOnce::of('put off by '.$reader->id.' at '.implode(',', $companies), static function () use ($reader, $companies): self {
            [$by, $held] = [[], []];

            foreach (StrategyInboxMark::query()->whereIn('legal_entity_id', $companies)->where('user_id', $reader->id)->whereNotNull('put_off_until')->get()->groupBy('legal_entity_id') as $company => $marks) {
                $today = app(EntityClock::class)->today(TheseCompanies::of([(int) $company])[(int) $company])->toDateString();
                $by[(int) $company] = new PutOff($marks->filter(static fn (StrategyInboxMark $one): bool => $one->put_off_until->toDateString() > $today)
                    ->mapWithKeys(static fn (StrategyInboxMark $one): array => [$one->kind.':'.$one->record_id => ['until' => $one->put_off_until->toDateString(), 'severity' => (string) $one->severity]])->all());
                $held[(int) $company] = $marks->whereNotNull('holds')->mapWithKeys(static fn (StrategyInboxMark $one): array => [$one->kind.':'.$one->record_id => $one->holds])->all();
            }

            return new self($by, $held);
        });
    }

    /**
     * The day it is back on, or null where it stands.
     *
     * @param  array{n: int, ids: list<int|string>|null}|null  $holds  as {@see Signal::$holds}
     */
    public function until(int $company, string $kind, int $record, string $severity, ?array $holds = null): ?string
    {
        $was = $this->held[$company][$kind.':'.$record] ?? null;

        return $holds !== null && $was !== null && self::isMore($holds, $was) ? null : ($this->by[$company] ?? null)?->until($kind, $record, $severity);
    }

    /** @return list<int> the records of a kind that are put off in one of these companies */
    public function recordsOf(string $kind): array
    {
        $its = array_filter(array_merge(...array_map(static fn (PutOff $one): array => $one->things(), array_values($this->by))), static fn (string $one): bool => str_starts_with($one, $kind.':'));

        return array_values(array_map(static fn (string $one): int => (int) substr($one, strlen($kind) + 1), $its));
    }

    /** There are more than there were, or another is among them. */
    private static function isMore(array $holds, array $was): bool
    {
        return $holds['n'] > $was['n'] || ($holds['ids'] !== null && $was['ids'] !== null && array_diff($holds['ids'], $was['ids']) !== []);
    }

    /** The same, as those who say what waits in a company are told it. */
    public static function whatWaits(User $reader, int $company): PutOff
    {
        return self::of($reader, [$company])->by[$company] ?? new PutOff([]);
    }
}
