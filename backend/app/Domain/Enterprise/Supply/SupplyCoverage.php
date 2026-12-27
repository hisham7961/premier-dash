<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Fabric\Contracts\Covered as Read;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Strategy\Said;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** How far the sources and the books of companies carry an answer about supply, and who tells nothing of it. */
final readonly class SupplyCoverage
{
    public function __construct(private SaysHowFarItIsRead $reach, private TellsHowFarASourceGoes $runs, private ProvenanceLine $books) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $datasets  each asked on its own: a company without any of it is named
     * @param  bool  $orBooks  the books tell the same, so whoever has them is not silent
     * @return list<Covered>
     */
    public function of(array $companies, array $datasets, bool $orBooks = false): array
    {
        $found = [];
        $hasBooks = [];

        foreach ($orBooks ? $companies : [] as $company) {
            $books = Stock::booksOf($company);
            $at = $books === [] ? null : $this->books->iso($books);

            if ($at !== null) {
                $hasBooks[$company] = true;
                $seen = CarbonImmutable::parse($at);
                $isOld = $seen->lessThan(CarbonImmutable::now()->subHours(26));
                $found[] = new Covered($company, 'odoo:stock', null, self::say('coverage.books'), $isOld ? Covered::STALE : Covered::COMPLETE, seenAt: $seen, why: $isOld ? self::say('coverage.stale') : null);
            }
        }

        foreach ($datasets as $dataset) {
            $read = array_column(array_map(static fn (Read $one): array => ['source' => $one->source, 'its' => $one], $this->runs->among($companies, $dataset)), 'its', 'source');
            $heard = [];

            foreach ($this->reach->of($companies, $dataset) as $one) {
                $heard[$one->company] = true;
                $found[] = self::ofASource($one, $dataset, $read[$one->source] ?? null);
            }

            foreach (array_diff($companies, array_keys($heard), array_keys($hasBooks)) as $silent) {
                $found[] = new Covered($silent, $dataset, null, self::say('datasets.'.$dataset), Covered::UNAVAILABLE, why: self::say('coverage.nobody_'.$dataset));
            }
        }

        return $found;
    }

    /** @param  non-empty-list<int>  $companies  @return bool whether anybody tells any of these at all */
    public static function tellsAny(array $companies, string ...$tables): bool
    {
        return array_any($tables, static fn (string $one): bool => DB::table('fabric_'.$one)->whereIn('legal_entity_id', $companies)->exists());
    }

    private static function ofASource(Reach $one, string $dataset, ?Read $its): Covered
    {
        $state = match (true) {
            $one->isNothingYet() => Covered::UNAVAILABLE,
            $its !== null && in_array($its->state, [Read::HOLES, Read::PARTIAL], true) => Covered::PARTIAL,
            $its !== null && in_array($its->state, [Read::LATE, Read::HALTED], true) => Covered::STALE,
            default => Covered::COMPLETE,
        };
        $what = ['en' => (string) __('enterprise_supply.datasets.'.$dataset, [], 'en'), 'ar' => (string) __('enterprise_supply.datasets.'.$dataset, [], 'ar')];

        return new Covered($one->company, $dataset, $one->source, self::say('coverage.told_by', ['what' => $what, 'source' => $one->name]), $state,
            $one->isNothingYet() || $one->from < '1980-01-01' ? null : $one->from, $one->isNothingYet() ? null : $one->to, $its?->wholeAt, why: $state === Covered::COMPLETE ? null : self::say('coverage.'.($one->isNothingYet() ? 'never' : $state)));
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_supply.'.$what, $with);
    }
}
