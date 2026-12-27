<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\ShareOfTotal;
use App\Models\EnterpriseEssential;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** How much of the sales, the payments, the parcels or the purchases of a company went by each of its stores, payers, carriers and suppliers. Read from the figures and worked out nowhere else. */
final readonly class HowMuch
{
    /** So many days behind one share: long enough that one good day decides nothing. */
    public const DAYS = 90;

    /** What those shares rest on. */
    public const DATASETS = ['orders', 'charges', 'parcels', 'supplies'];

    /** What each share is a part of: the figure and what it is parted by. */
    public const OF = [
        'sales' => ['store_sales', 'source'], 'payments' => ['captured', 'source'], 'parcels' => ['parcels_sent', 'carrier'], 'purchases' => ['purchase_total', 'supplier'],
    ];

    private const MOST = 50;

    public function __construct(private FigureNow $figures) {}

    /**
     * @return array<string, array{amount: Metric, share: string, is_estimated: bool, name: string}> by what it is known by, `sales:12`
     */
    public function of(LegalEntity $company, CarbonImmutable $today): array
    {
        return $this->read($company, $today)[0];
    }

    /**
     * The shares, and of what every part is among them: whoever is not there carried nothing of it. Of the others nothing can be said.
     *
     * @return array{0: array<string, array{amount: Metric, share: string, is_estimated: bool, name: string}>, 1: array<string, bool>} the second says of each such whole whether it is estimated
     */
    public function read(LegalEntity $company, CarbonImmutable $today): array
    {
        $found = [];
        $complete = [];

        foreach (self::OF as $what => [$figure, $by]) {
            $told = $this->figures->run((int) $company->id, ['metrics' => [$figure], 'dimensions' => [$by], 'limit' => self::MOST], ...self::span($today), currency: FigureNow::currencyOf($company));
            $whole = $told->totals[$figure] ?? null;
            $isAll = $whole !== null && $whole->isAvailable() && $told->rows !== [] && count($told->rows) < self::MOST;

            /** @var ResultRow $row */
            foreach ($whole === null || ! $whole->isAvailable() ? [] : $told->rows as $row) {
                $key = $row->keys[$by] ?? null;

                $share = $key === null ? null : ShareOfTotal::of($row->metrics[$figure], $whole);

                $isAll = $isAll && $share !== null;

                if ($share !== null) {
                    $found[$what.':'.$key] = ['amount' => $row->metrics[$figure], 'share' => $share, 'is_estimated' => $row->metrics[$figure]->isEstimated() || $whole->isEstimated(), 'name' => (string) ($row->labels[$by] ?? $key)];
                }
            }

            if ($isAll) {
                $complete[$what] = $whole->isEstimated();
            }
        }

        return [$found, $complete];
    }

    /** By which key of the shares a thing is told: `sales:12` for the store of the source 12. */
    public static function keyOf(EnterpriseEssential $one): string
    {
        return $one->share_of.':'.preg_replace('/^(?:source|carrier|supplier):/', '', $one->key);
    }

    /**
     * Whether this reader may know the share. One that came from a figure costs what the figure costs, and whatever is concluded from it as well.
     *
     * @param  callable(string): bool  $has
     */
    public static function isOpen(EnterpriseEssential $one, callable $has): bool
    {
        return $one->share === null || $one->share_basis !== EnterpriseEssential::FIGURE || array_all(MetricRegistry::get(self::OF[$one->share_of][0])->needs(), static fn (string $right): bool => $has($right));
    }

    /** @return array{from: string, to: string} */
    public static function span(CarbonImmutable $today): array
    {
        return ['from' => $today->subDays(self::DAYS - 1)->toDateString(), 'to' => $today->toDateString()];
    }

    /**
     * The share that is written down, for a reader who may see the figure it is a part of. What a person said is told as an estimate with who said it.
     *
     * @param  callable(string): bool  $has
     */
    public static function shown(EnterpriseEssential $one, callable $has): Metric
    {
        if ($one->share === null) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        $share = BigDecimal::of($one->share)->strippedOfTrailingZeros();
        $day = $one->share_to->toDateString();
        $by = (string) $one->shareSaidBy?->name;

        return match (true) {
            ! self::isOpen($one, $has) => Metric::unavailable(Unavailable::NOT_PERMITTED),
            $one->share_basis === EnterpriseEssential::SAID => Unit::on(Metric::estimated($share, "Said by {$by} on {$day}.", basisAr: "قالها {$by} بتاريخ {$day}."), Unit::PERCENT),
            $one->is_share_estimated => Unit::on(Metric::estimated($share, 'The figures behind it are not known in full.', basisAr: 'الأرقام التي وراءها غير معروفة بالكامل.'), Unit::PERCENT),
            default => Unit::on(Metric::ok($share), Unit::PERCENT),
        };
    }
}
