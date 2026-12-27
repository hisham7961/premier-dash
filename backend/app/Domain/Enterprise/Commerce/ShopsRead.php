<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Enterprise\Views\Covered;
use App\Domain\Fabric\Contracts\Covered as Reading;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** Which sources of the companies tell of one kind of fact, and how far each of them is read. */
final readonly class ShopsRead
{
    /** Who sells: a table brought by hand is one as soon as it told an order. */
    public const array SELLERS = ['store', 'marketplace', 'app', 'table'];

    public function __construct(private TellsHowFarASourceGoes $runs) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $kinds
     * @param  list<int>|null  $only  asked about these sources alone, the others are not missing
     * @return list<Covered>
     */
    public function coverage(array $companies, string $dataset, array $kinds = self::SELLERS, ?array $only = null): array
    {
        $sources = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->where('state', ConnectSource::GIVEN)->whereIn('kind', $kinds)->when($only !== null, static fn ($some) => $some->whereIn('id', $only))
            ->orderBy('name')->orderBy('id')->get(['id', 'legal_entity_id', 'name', 'kind']);
        $told = array_column($this->runs->among($companies, $dataset), null, 'source');
        $found = [];

        foreach ($sources as $one) {
            $reading = $told[(int) $one->id] ?? null;

            // One that never had anything to do with it is not missing: a page of its own says what a source can tell.
            $state = $reading->state ?? Reading::NOT_READ;
            $isTold = ! in_array($state, [Reading::NOT_READ, Reading::NEVER], true) || DB::table('fabric_'.$dataset)->where('connect_source_id', $one->id)->exists();

            // One that never had anything to do with it is not missing: a page of its own says what a source can tell.
            if ($state === Reading::NOT_READ && ! $isTold) {
                continue;
            }

            $found[] = new Covered(
                (int) $one->legal_entity_id, $dataset, (int) $one->id, Said::of('enterprise_commerce.as_told', ['words' => (string) $one->name]),
                match ($state) {
                    Reading::WHOLE => Covered::COMPLETE, Reading::LATE, Reading::HALTED => Covered::STALE, Reading::NEVER => $isTold ? Covered::PARTIAL : Covered::UNAVAILABLE, Reading::NOT_READ => Covered::PARTIAL, default => Covered::PARTIAL,
                },
                $reading?->from?->toDateString(), $reading?->to?->toDateString(), $reading?->toldAt ?? $reading?->wholeAt, why: $state === Reading::WHOLE ? null : Said::of('enterprise_commerce.read.'.$state),
            );
        }

        $silent = $only === null ? array_values(array_diff($companies, array_map(static fn (Covered $one): int => $one->company, $found))) : [];

        foreach ($silent === [] ? [] : LegalEntity::query()->whereKey($silent)->orderBy('id')->get() as $company) {
            $found[] = new Covered((int) $company->id, $dataset, null, Said::of('enterprise_commerce.read.nothing_of', ['company' => (string) $company->name]), Covered::UNAVAILABLE, why: Said::of('enterprise_commerce.read.nothing_connected'));
        }

        return $found;
    }
}
