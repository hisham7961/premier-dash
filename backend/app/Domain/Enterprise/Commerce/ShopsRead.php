<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Fabric\Contracts\Covered as Reading;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\Lives;
use App\Domain\Strategy\Said;
use App\Domain\Support\TellsAny;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which sources of the companies tell of one kind of fact, and how far each of them is read. One that ended here carries
 * the days until then as it did before: what it told of them stays, and nobody else can tell it.
 */
final readonly class ShopsRead
{
    /** Who sells: a table brought by hand is one as soon as it told an order. */
    public const array SELLERS = ['store', 'marketplace', 'app', 'table'];

    public function __construct(private TellsHowFarASourceGoes $runs) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  DateRange  $days  those that are asked about
     * @param  list<string>  $kinds
     * @param  list<int>|null  $only  asked about these sources alone, the others are not missing
     * @return list<Covered>
     */
    public function coverage(array $companies, string $dataset, DateRange $days, array $kinds = self::SELLERS, ?array $only = null): array
    {
        $sources = DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->whereIn('state', [ConnectSource::GIVEN, ConnectSource::ENDED])->whereNotNull('given_at')->whereIn('kind', $kinds)->when($only !== null, static fn ($some) => $some->whereIn('id', $only))
            ->orderByRaw('state = ?', [ConnectSource::ENDED])->orderBy('name')->orderBy('id')->select(['id', 'legal_entity_id', 'name', 'state'])->selectRaw(TellsAny::of('fabric_'.$dataset, 'connect_sources').' as tells_any')->get();
        sort($companies);
        $told = array_column($this->runs->among($companies, $dataset), null, 'source');
        $lives = Lives::of($sources->where('state', ConnectSource::ENDED)->pluck('id')->map(intval(...))->values()->all());
        $found = $goesOn = [];

        foreach ($sources as $one) {
            $reading = $told[(int) $one->id] ?? null;

            if ($one->state === ConnectSource::ENDED) {
                $its = self::ofOneThatEnded($one, $dataset, $reading, $lives, $days, isset($goesOn[(int) $one->legal_entity_id]));
                $its === null || $found[] = $its;

                continue;
            }

            $state = $reading->state ?? Reading::NOT_READ;
            $isTold = ! in_array($state, [Reading::NOT_READ, Reading::NEVER], true) || $one->tells_any;

            // One that never had anything to do with it is not missing: a page of its own says what a source can tell.
            if ($state === Reading::NOT_READ && ! $isTold) {
                continue;
            }

            $goesOn[(int) $one->legal_entity_id] = true;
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

    /**
     * It owes the days until it ended and no others. Read whole to the last of them, it is known for good.
     *
     * @param  bool  $goesOn  whether something else of the company tells of the same after it
     */
    private static function ofOneThatEnded(object $one, string $dataset, ?Reading $reading, Lives $lives, DateRange $days, bool $goesOn): ?Covered
    {
        [$company, $id] = [(int) $one->legal_entity_id, (int) $one->id];
        [$start, $end, $until] = [$days->startDate(), $days->endDate(), (string) $lives->until($id)];
        $wasHere = array_any($lives->heldBy($company, $id), static fn (array $its): bool => ($its[0] === null || $its[0] <= $end) && ($its[1] === null || $its[1] > $start));
        $to = $reading?->to;

        // One that ended before these days, or never had anything to do with it, is missing from nothing.
        if ($until <= $start || ! $wasHere || ($to === null && ! $one->tells_any)) {
            return null;
        }

        $last = min($end, CarbonImmutable::parse($until)->subDay()->toDateString());
        $zone = BusinessTime::zone();
        $isShort = $to !== null && $to->setTimezone($zone)->addSecond()->toDateString() <= $last;
        $hasHoles = array_any($reading->holes ?? [], static fn (array $its): bool => $its['from']->setTimezone($zone)->toDateString() <= $last && $its['to']->setTimezone($zone)->toDateString() >= $start);
        [$state, $why] = match (true) {
            $to === null => [Covered::PARTIAL, $reading === null || $reading->state === Reading::NOT_READ ? 'not_read' : 'never'],
            $isShort => [Covered::PARTIAL, 'partial'],
            $hasHoles => [Covered::PARTIAL, 'holes'],
            $end >= $until && ! $goesOn => [Covered::STALE, 'ended'],
            default => [Covered::COMPLETE, null],
        };

        return new Covered(
            $company, $dataset, $id, Said::of('enterprise_commerce.as_told', ['words' => (string) $one->name]), $state, $reading?->from?->toDateString(), $to?->toDateString(), $reading?->toldAt ?? $reading?->wholeAt,
            why: $why === null ? null : Said::of('enterprise_commerce.read.'.$why, $why === 'ended' ? ['day' => $until] : []),
        );
    }
}
