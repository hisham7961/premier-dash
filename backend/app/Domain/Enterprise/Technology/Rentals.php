<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Intelligence\Technology\Rented;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\FabricResource;
use Illuminate\Support\Collection;

/** What one company rents or holds: servers, databases, names, seats and licences, with how busy they were seen. */
final readonly class Rentals
{
    /** What is held by a paper with a last day, and told of on the page of licences. The rest is told of with the clouds. */
    public static function isLicence(string $kind): bool
    {
        return in_array($kind, ['licence', 'seat_plan', 'domain', 'certificate'], true);
    }

    /** @return Collection<int, FabricResource> */
    public static function of(int $company): Collection
    {
        return ReadOnce::of('resources of company '.$company, static fn (): Collection => Read::of('resources', [$company])->where(static fn ($its) => $its->whereNull('state')->orWhere('state', '<>', 'ended'))->orderBy('kind')->orderBy('name')->orderBy('id')->get());
    }

    /** @return list<Rented> the same as the engine that looks for what lies idle takes them */
    public static function seen(int $company, DateRange $days): array
    {
        $busy = [];

        foreach (Told::rows(ToldSources::USAGE_DAYS, $company, $days)?->where('f.measure', 'cpu')->whereNotNull('f.resource_key')->selectRaw('f.connect_source_id as source, f.resource_key as key, f.on_day, max(f.value) as value')->groupBy('f.connect_source_id', 'f.resource_key', 'f.on_day')->get() ?? [] as $one) {
            $busy[$one->source.':'.$one->key][] = (string) $one->value;
        }

        return self::of($company)->map(static fn (FabricResource $one): Rented => new Rented((string) $one->id, $one->kind, $one->name, $one->state, $one->price_month === null || $one->currency === null ? null : Money::fromDatabase($one->price_month, trim($one->currency)),
            $one->seats, $one->seats_used, $busy[$one->connect_source_id.':'.$one->key] ?? [], (int) $one->connect_source_id))->values()->all();
    }
}
