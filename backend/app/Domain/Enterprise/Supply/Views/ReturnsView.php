<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Articles;
use App\Domain\Enterprise\Supply\CameBack;
use App\Domain\Enterprise\Supply\Rates;
use App\Domain\Enterprise\Supply\SupplyCoverage;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What comes back, what of it can be sold again, what the way back costs, and which goods and lots were bad. */
final readonly class ReturnsView implements View
{
    use OfSupply;

    public const KEY = 'supply.returns';

    public function __construct(private SupplyCoverage $coverage, private Rates $rates) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'supply', self::say('returns.title'), self::say('returns.about'), [P::ENTERPRISE_VIEW_SUPPLY], ['D06.11', 'D06.17'], ['returns', 'parcels', 'defects']);
    }

    public function answer(Ask $ask): Answer
    {
        $coverage = $this->coverage->of($ask->companies, ['returns', 'parcels', 'defects']);

        if (! SupplyCoverage::tellsAny($ask->companies, 'returns', 'parcels', 'defects')) {
            return self::nothingYet($ask, 'returns', $coverage);
        }

        $currency = $ask->currency ?? $this->rates->ownOf($ask->companies[0]);
        [$returns, $pieces, $parcels, $defects] = [CameBack::returns($ask->companies, $ask->days), CameBack::pieces($ask->companies, $ask->days), CameBack::parcels($ask->companies, $ask->days), CameBack::defects($ask->companies, $ask->days)];

        $page = Building::for($ask)
            ->block('glance', self::say('returns.glance'), fn (): Figures => $this->glance($returns, $pieces, $parcels, $currency))
            ->block('look', self::say('returns.look'), static fn (): ?Sentences => self::look($parcels, $defects))
            ->block('reasons', self::say('returns.reasons'), static fn (): ?Bars => self::reasons($returns))
            ->block('articles', self::say('returns.articles'), static fn (): ?Table => self::articles($ask, $pieces))
            ->block('defects', self::say('returns.defects'), fn (): ?Table => $this->defects($ask, $defects, $currency))
            ->block('claims', self::say('returns.claims'), fn (): ?Bars => $this->claims($defects, $currency));

        if (array_any($defects, static fn (array $one): bool => $one['kind'] === 'faulty')) {
            $page->block('safety', self::say('returns.safety'), static fn (): Leads => new Leads('safety', self::say('returns.safety'), [['key' => 'files', 'title' => self::say('returns.files'), 'says' => self::say('returns.files_how'), 'link' => '/legal/products']]), P::LEGAL_VIEW);
        }

        return $page->answer($coverage, [], self::say('returns.method'));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  string  $what  the amount of a row to turn over
     */
    private function money(array $rows, string $what, string $currency): Metric
    {
        $rows = array_values(array_filter($rows, static fn (array $one): bool => $one[$what] !== null && ! BigDecimal::of($one[$what])->isZero()));

        return $rows === [] ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::sum(array_map(function (array $one) use ($what, $currency): Metric {
            $money = $this->rates->turned($one['company'], $one[$what], $one['currency'], $currency, $one['day'] ?? $one['last']);

            return $money === null ? Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE) : Metric::ok($money);
        }, $rows), $currency);
    }

    /**
     * @param  list<array<string, mixed>>  $returns
     * @param  list<array<string, mixed>>  $pieces
     * @param  array{coming: int, long: int, oldest: ?string, charged: list<array<string, mixed>>}  $parcels
     */
    private function glance(array $returns, array $pieces, array $parcels, string $currency): Figures
    {
        $sum = static fn (string $what): BigDecimal => array_reduce($pieces, static fn (BigDecimal $all, array $one): BigDecimal => $all->plus($one[$what]), BigDecimal::zero());
        [$sellable, $damaged] = [$sum('sellable'), $sum('damaged')];
        $seen = $sellable->plus($damaged);
        $told = array_sum(array_column($returns, 'back_told'));
        [$n, $back] = [array_sum(array_column($returns, 'n')), $this->money($returns, 'back', $currency)];

        return new Figures('glance', self::say('returns.glance'), [
            new Tile('n', self::say('returns.n'), Metric::ok($n), isMoreBetter: false, says: self::say('returns.n_how')), new Tile('coming', self::say('returns.coming'), Metric::ok($parcels['coming']), says: $parcels['oldest'] === null ? null : self::say('returns.coming_how', ['day' => $parcels['oldest']])),
            new Tile('sellable', self::say('returns.sellable'), $seen->isPositive() ? Unit::on(Metric::ok($sellable->multipliedBy(100)->dividedBy($seen, 1, RoundingMode::HalfUp)), Unit::PERCENT) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), isMoreBetter: true, says: self::say('returns.sellable_how', ['n' => self::plain($seen), 'unknown' => self::plain($sum('unknown'))])),
            // Both can tell of one way back, so they stand beside each other and are never added.
            new Tile('back', self::say('returns.back'), $told < $n && $back->isAvailable() ? $back->doubted(self::say('returns.back_untold', ['n' => $n - $told])->in('en'), self::say('returns.back_untold', ['n' => $n - $told])->in('ar')) : $back, isMoreBetter: false, says: self::say('returns.back_how')),
            new Tile('charged', self::say('returns.charged'), $this->money($parcels['charged'], 'amount', $currency), isMoreBetter: false, says: self::say('returns.charged_how')), new Tile('given', self::say('returns.given'), $this->money($returns, 'amount', $currency), isMoreBetter: false, says: self::say('returns.given_how')),
        ]);
    }

    /**
     * @param  array{coming: int, long: int, oldest: ?string, charged: list<array<string, mixed>>}  $parcels
     * @param  list<array<string, mixed>>  $defects
     */
    private static function look(array $parcels, array $defects): ?Sentences
    {
        $these = $parcels['long'] > 0 ? [self::sentence(self::say('returns.long', ['n' => $parcels['long'], 'day' => (string) $parcels['oldest']]), Block::ACT)] : [];
        $lots = [];

        foreach ($defects as $one) {
            if ($one['lot'] !== null && $one['kind'] === 'faulty') {
                $at = $one['company'].'|'.$one['sku'].'|'.$one['lot'];
                $lots[$at] = ['lot' => $one['lot'], 'sku' => (string) $one['sku'], 'n' => ($lots[$at]['n'] ?? BigDecimal::zero())->plus($one['pieces']), 'times' => ($lots[$at]['times'] ?? 0) + $one['times']];
            }
        }

        foreach (array_slice($lots, 0, 6) as $one) {
            $these[] = self::sentence(self::say('returns.bad_lot', ['lot' => $one['lot'], 'name' => $one['sku'], 'n' => self::plain($one['n']), 'times' => $one['times']]), Block::ACT, self::way('lots', ['search' => $one['lot']]));
        }

        $open = array_reduce(array_filter($defects, static fn (array $one): bool => $one['claim'] === 'open'), static fn (int $sum, array $one): int => $sum + $one['times'], 0);

        if ($open > 0) {
            $these[] = self::sentence(self::say('returns.open_claims', ['n' => $open]), Block::WATCH);
        }

        return self::sentences('look', self::say('returns.look'), $these);
    }

    /** @param  list<array<string, mixed>>  $returns */
    private static function reasons(array $returns): ?Bars
    {
        $by = [];

        foreach ($returns as $one) {
            $by[$one['reason'] ?? ''] = ($by[$one['reason'] ?? ''] ?? 0) + $one['n'];
        }

        arsort($by);
        $shown = array_slice($by, 0, 10, true);

        return $by === [] ? null : new Bars('reasons', self::say('returns.reasons'), self::say('returns.n'), array_map(static fn (string|int $why, int $n): array => ['key' => md5((string) $why), 'title' => $why === '' ? self::say('returns.no_reason') : self::told($why), 'value' => Metric::ok($n), 'beside' => null, 'link' => null], array_keys($shown), $shown),
            count($by) > 10 ? self::say('returns.other_reasons', ['n' => array_sum($by) - array_sum($shown)]) : null, self::say('returns.reasons_how'));
    }

    /** @param  list<array<string, mixed>>  $pieces */
    private static function articles(Ask $ask, array $pieces): ?Table
    {
        $by = [];

        foreach ($pieces as $one) {
            $its = Articles::bySku([$one['company']], $one['source'], $one['sku']);
            $by[$its['at']] ??= ['name' => $its['name'], 'sellable' => BigDecimal::zero(), 'damaged' => BigDecimal::zero(), 'unknown' => BigDecimal::zero()];

            foreach (['sellable', 'damaged', 'unknown'] as $what) {
                $by[$its['at']][$what] = $by[$its['at']][$what]->plus($one[$what]);
            }
        }

        $all = static fn (array $one): BigDecimal => $one['sellable']->plus($one['damaged'])->plus($one['unknown']);
        uasort($by, static fn (array $one, array $other): int => $all($other)->compareTo($all($one)));

        return $by === [] ? null : self::paged($ask, 'articles', self::say('returns.articles'), self::columns(['name' => Column::WORDS.'!', 'pieces' => Column::FIGURE.'!', 'sellable' => Column::FIGURE.'!', 'damaged' => Column::FIGURE, 'not_told' => Column::FIGURE]), array_map(static fn (string $at, array $one): array => self::row('back-'.md5($at), [
            'name' => self::told($one['name']), 'pieces' => self::pieces($all($one)), 'sellable' => self::pieces($one['sellable']), 'damaged' => self::pieces($one['damaged']), 'not_told' => self::pieces($one['unknown']),
        ]), array_keys($by), $by), self::say('returns.articles_how'));
    }

    /** @param  list<array<string, mixed>>  $defects */
    private function defects(Ask $ask, array $defects, string $currency): ?Table
    {
        return $defects === [] ? null : self::paged($ask, 'defects', self::say('returns.defects'), self::columns(['name' => Column::WORDS.'!', 'lot' => Column::WORDS, 'what' => Column::STATE.'!', 'found_at' => Column::WORDS, 'pieces' => Column::FIGURE.'!', 'amount' => Column::FIGURE, 'claim' => Column::WORDS, 'day' => Column::DAY]),
            array_map(fn (array $one, int $at): array => self::row('defect-'.$at, [
                'name' => self::told(Articles::bySku([$one['company']], $one['source'], $one['sku'])['name']), 'lot' => self::told($one['lot'] ?? '-'), 'what' => Column::state(self::word($one['kind']), $one['kind'] === 'faulty' ? Block::ACT : Block::WATCH), 'found_at' => self::say('returns.stage.'.$one['stage']),
                'pieces' => self::pieces($one['pieces']), 'amount' => $one['amount'] === null ? null : $this->money([$one], 'amount', $currency), 'claim' => self::say('returns.claim.'.($one['claim'] ?? 'none')), 'day' => $one['last'],
            ], $one['lot'] === null ? null : self::way('lots', ['search' => $one['lot']])), $defects, array_keys($defects)), self::say('returns.defects_how'));
    }

    /** @param  list<array<string, mixed>>  $defects */
    private function claims(array $defects, string $currency): ?Bars
    {
        $by = array_filter(array_map(fn (string $state): Metric => $this->money(array_values(array_filter($defects, static fn (array $one): bool => $one['claim'] === $state)), 'amount', $currency), ['open' => 'open', 'accepted' => 'accepted', 'paid' => 'paid', 'refused' => 'refused']), static fn (Metric $one): bool => $one->isAvailable());

        return $by === [] ? null : new Bars('claims', self::say('returns.claims'), self::say('columns.amount'), array_map(static fn (string $state, Metric $of): array => ['key' => $state, 'title' => self::say('returns.claim.'.$state), 'value' => $of, 'beside' => null, 'link' => null], array_keys($by), $by), says: self::say('returns.claims_how'));
    }
}
