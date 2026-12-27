<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\Cases\MakesCases;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * How what the questions rest on was read, for the days they are asked about and as many before. A fall in what
 * was not read is the reading and not the business, so a dataset is only as good as its worst source that tells
 * of these days. One no source tells of is left out: that is no silence.
 */
final readonly class HowItIsRead
{
    /** What the books of a company tell as well, by the stream of the mirror. */
    private const BOOKS = ['supplies' => 'purchase_lines', 'stock' => 'inventory', 'parcels' => 'deliveries'];

    public function __construct(private TellsHowFarASourceGoes $reach, private EntityClock $clock, private SourcesStand $mirror) {}

    /**
     * @param  list<string>  $datasets
     * @param  int  $atLeast  so many days up to the last one, where that is more
     * @return array<string, SourceStanding>
     */
    public function of(LegalEntity $company, array $datasets, DateRange $days, int $atLeast = 0): array
    {
        $zone = $this->clock->zoneOf($company)['zone'];
        $from = CarbonImmutable::parse(min($days->previous()->startDate(), CarbonImmutable::parse($days->endDate())->subDays(max(0, $atLeast - 1))->toDateString()), $zone)->startOfDay();
        $until = CarbonImmutable::parse($days->endDate(), $zone)->endOfDay();
        $all = [];

        foreach ($this->reach->among([(int) $company->id]) as $one) {
            $one->state === Covered::NOT_READ || $all[$one->dataset][] = $one;
        }

        $books = array_intersect_key(self::BOOKS, array_flip($datasets));
        $inBooks = $books === [] || ($its = Stock::booksOf((int) $company->id)) === [] ? [] : $this->mirror->of(array_values($books), $its);
        $told = [];

        foreach ($datasets as $dataset) {
            $tell = self::thatTell($all[$dataset] ?? [], $from);
            $each = array_map(static fn (Covered $one): SourceStanding => self::one($dataset, $one, $from, $until), $tell);
            $book = $inBooks[$books[$dataset] ?? ''] ?? null;
            // Books that were never read tell nothing here, and there is somebody else who does.
            $book === null || $book->state === SourceStanding::NEVER || $each[] = new SourceStanding($dataset, $book->state, $book->lastRead, $book->readBackTo);

            if ($each !== []) {
                $worst = self::worst($each);
                $ended = array_filter(array_map(static fn (Covered $one): ?CarbonImmutable => in_array($one, $tell, true) || $one->state !== Covered::HALTED ? null : $one->to, $all[$dataset] ?? []));
                // It goes back as far as the shortest of them: what one of them does not know is not known of all.
                $back = array_filter(array_map(static fn (SourceStanding $one): ?string => $one->readBackTo, $each));
                $told[$dataset] = new SourceStanding($dataset, $worst->state, $worst->lastRead, $back === [] ? null : max($back), $ended === [] ? null : max($ended));
            }
        }

        return $told;
    }

    /**
     * Those whose datasets were read for these days. What is not read in time looks like work that is not done.
     *
     * @template T of MakesCases
     *
     * @param  array<string, T>  $processes
     * @return array<string, T>
     */
    public function wellEnough(LegalEntity $company, array $processes, DateRange $days): array
    {
        $ours = static fn (MakesCases $one): array => array_values(array_intersect($one->datasets(), array_keys(Datasets::all())));
        $told = $processes === [] ? [] : $this->of($company, array_values(array_unique(array_merge(...array_values(array_map($ours, $processes))))), $days);

        return array_filter($processes, static fn (MakesCases $one): bool => array_all($ours($one), static fn (string $dataset): bool => ! in_array(($told[$dataset] ?? null)?->state, SourceStanding::CANNOT_BE_TRUSTED, true)));
    }

    /**
     * The sources that know nothing of the first of the days before these: what they tell now is not new by that.
     *
     * @return list<int>
     */
    public function thatBeganSince(LegalEntity $company, string $dataset, DateRange $days): array
    {
        $first = $days->previous()->startDate();

        return array_values(array_map(static fn (Covered $one): int => $one->source, array_filter(
            $this->reach->among([(int) $company->id], $dataset), fn (Covered $one): bool => $one->dataset === $dataset && $one->from !== null && $one->from->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString() > $first,
        )));
    }

    /**
     * One that ended before these days feeds neither of them. One that never told anything is only meant where there is no other.
     *
     * @param  list<Covered>  $all
     * @return list<Covered>
     */
    private static function thatTell(array $all, CarbonImmutable $from): array
    {
        $tell = array_values(array_filter($all, static fn (Covered $one): bool => $one->state !== Covered::NEVER && ! ($one->state === Covered::HALTED && $one->to?->lessThan($from) === true)));

        return $tell === [] ? array_values(array_filter($all, static fn (Covered $one): bool => $one->state === Covered::NEVER)) : $tell;
    }

    private static function one(string $dataset, Covered $one, CarbonImmutable $from, CarbonImmutable $until): SourceStanding
    {
        $state = match (true) {
            $one->state === Covered::NEVER => $one->why === null ? SourceStanding::ARRIVING : SourceStanding::FAILED,
            // Read up to the end of the last day, whatever became of it since.
            $one->to?->greaterThanOrEqualTo($until->startOfSecond()) === true => array_any($one->holes, static fn (array $hole): bool => $hole['to']->greaterThanOrEqualTo($from) && $hole['from']->lessThanOrEqualTo($until)) ? SourceStanding::STALE : SourceStanding::READ,
            $one->state === Covered::PARTIAL => SourceStanding::FAILED,
            default => SourceStanding::STALE,
        };

        return new SourceStanding($dataset, $state, ($one->wholeAt ?? $one->to)?->utc(), $one->from?->setTimezone($from->getTimezone())->toDateString());
    }

    /** @param  non-empty-list<SourceStanding>  $each */
    private static function worst(array $each): SourceStanding
    {
        $order = [SourceStanding::FAILED, SourceStanding::STALE, SourceStanding::NEVER, SourceStanding::ARRIVING, SourceStanding::READ];
        usort($each, static fn (SourceStanding $one, SourceStanding $other): int => [array_search($one->state, $order, true), $one->lastRead?->getTimestamp() ?? 0] <=> [array_search($other->state, $order, true), $other->lastRead?->getTimestamp() ?? 0]);

        return $each[0];
    }
}
