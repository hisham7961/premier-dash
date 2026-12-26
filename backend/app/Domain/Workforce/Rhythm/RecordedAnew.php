<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The clock and the weekend of an office are those of the place its company is in, and they are recorded there. When
 * one of them is recorded anew the next times of its schedules move in the same moment, or not at all.
 */
final class RecordedAnew
{
    public static function watch(): void
    {
        Jurisdiction::updated(static fn (Jurisdiction $place) => $place->wasChanged(['timezone', 'weekend_days', 'parent_id']) ? self::of(self::within($place)) : null);
        LegalEntity::updated(static fn (LegalEntity $company) => $company->wasChanged('jurisdiction_id') ? self::of(collect([(int) $company->id])) : null);
    }

    /** @param  Collection<int, int>  $companies */
    private static function of(Collection $companies): void
    {
        if ($companies->isEmpty()) {
            return;
        }

        $offices = app(OfficeContext::class);
        $hours = app(OfficeHours::class);

        // Of several companies in one office the first one says where it is.
        $offices->upkeep(static fn (): Collection => WorkforceOffice::query()->with('members')->orderBy('id')->get())
            ->filter(static fn (WorkforceOffice $office): bool => $companies->contains($office->companyIds()[0] ?? 0))
            ->each(static fn (WorkforceOffice $office): int => $offices->upkeep(static fn (): int => $hours->reckonAnew($office), $office));
    }

    /** @return Collection<int, int> the companies in the place and in the places within it */
    private static function within(Jurisdiction $place): Collection
    {
        $places = array_map(static fn (object $one): int => (int) $one->id, DB::select('
            with recursive within(id) as (
                select ?::bigint union select one.id from jurisdictions one join within on one.parent_id = within.id
            ) select id from within', [$place->id]));

        // Whoever records a place anew does it for every company there. Nothing of a company is told to them.
        return LegalEntity::query()->withoutGlobalScopes()->whereIn('jurisdiction_id', $places)->pluck('id')->map(intval(...))->toBase();
    }
}
