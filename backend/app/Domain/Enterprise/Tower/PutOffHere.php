<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\StrategyInboxMark;
use App\Models\User;

/**
 * What this reader does not want to be told of before its day, of things that have no putting off of their own. It is
 * kept where the inbox keeps it, so that a thing put off there is put off here. Graver than it was, it is back.
 */
final readonly class PutOffHere
{
    /** @param  array<int, PutOff>  $by */
    private function __construct(private array $by) {}

    /** @param  non-empty-list<int>  $companies */
    public static function of(User $reader, array $companies): self
    {
        return ReadOnce::of('put off by '.$reader->id.' at '.implode(',', $companies), static function () use ($reader, $companies): self {
            $by = [];

            foreach (StrategyInboxMark::query()->whereIn('legal_entity_id', $companies)->where('user_id', $reader->id)->whereNotNull('put_off_until')->get()->groupBy('legal_entity_id') as $company => $marks) {
                $today = app(EntityClock::class)->today(LegalEntity::query()->findOrFail($company))->toDateString();
                $by[(int) $company] = new PutOff($marks->filter(static fn (StrategyInboxMark $one): bool => $one->put_off_until->toDateString() > $today)
                    ->mapWithKeys(static fn (StrategyInboxMark $one): array => [$one->kind.':'.$one->record_id => ['until' => $one->put_off_until->toDateString(), 'severity' => (string) $one->severity]])->all());
            }

            return new self($by);
        });
    }

    /** The day it is back on, or null where it stands. */
    public function until(int $company, string $kind, int $record, string $severity): ?string
    {
        return ($this->by[$company] ?? null)?->until($kind, $record, $severity);
    }

    /** The same, as those who say what waits in a company are told it. */
    public static function whatWaits(User $reader, int $company): PutOff
    {
        return self::of($reader, [$company])->by[$company] ?? new PutOff([]);
    }
}
