<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Used;
use App\Domain\Enterprise\Technology\Watched;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Interfaces that are used: how often, how near to their limits, how long they take and what they cost. */
final class InterfacesView implements OffersItsOwn, View
{
    use OfTechnology;

    /** From here on a limit is near. */
    private const int NEAR_PERCENT = 80;

    private const array REFUSED = ['failed_calls', 'rate_limited', 'invalid', 'filtered', 'abuse'];

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly Costs $costs, private readonly Watched $watched) {}

    public function definition(): ViewDefinition
    {
        return self::defined('interfaces', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.07'], ['usage_days', 'service_checks', 'cost_lines']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('interfaces', self::say('blocks.interfaces'), fn (): ?Table => $this->interfaces($ask, $companies))
            ->block('measures', self::say('blocks.measures'), fn (): ?Table => $this->measures($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'usage_days'))
            ->answer(self::coverage($ask, ['usage_days', 'service_checks', 'cost_lines']), method: self::say('interfaces.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('interfaces', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $its = $this->bySource($ask, $company);
            $sum = static fn (string $what): Metric => ($told = array_filter(array_column($its, $what), static fn (?BigDecimal $one): bool => $one !== null)) === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::sum(...$told)->toInt());
            $costs = array_filter(array_column($its, 'cost'), static fn (?Metric $one): bool => $one !== null);
            $unknown = array_find($costs, static fn (Metric $one): bool => $one->money() === null);
            $cost = $costs === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : ($unknown ?? Metric::ok(array_reduce($costs, static fn (?Money $all, Metric $one): Money => $all === null ? $one->money() : $all->plus($one->money())))->asSureAs(...$costs));

            $judged = array_filter($its, static fn (array $one): bool => $one['judged'] !== null);
            $of = static fn (array $some, string $what): ?int => $some === [] ? null : (int) array_reduce($some, static fn (int $all, array $one): int => $all + ($one[$what]?->toInt() ?? 0), 0);

            return ['calls' => $sum('calls'), 'failed' => $sum('failed'), 'failed_share' => self::failedShare($of($judged, 'failed'), $of($judged, 'judged'), $of($its, 'calls') ?? 0), 'cost' => $cost];
        }, $companies), bad: ['failed', 'failed_share', 'cost']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function interfaces(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->bySource($ask, $company) as $key => $one) {
                $count = static fn (?BigDecimal $number): Metric => self::number($number?->toInt());
                $rows[] = self::row('interface-'.$id.'-'.$key, ['company' => self::whose($company), 'source' => self::named(self::sources($ask)[$one['source']] ?? ''), 'project' => self::projectNamed($id, $one['project']), 'calls' => $count($one['calls']), 'failed_share' => self::failedShare($one['judged'] === null ? null : $one['failed']?->toInt(), $one['judged']?->toInt(), $one['calls']?->toInt() ?? 0),
                    'of_limit' => Unit::on($one['of_limit'] === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($one['of_limit']), Unit::PERCENT), 'middle' => self::number($one['middle']), 'slow' => self::number($one['slow']), 'cost' => $one['cost'] ?? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT),
                    'thousand' => ($one['cost'] ?? null)?->money() === null || $one['calls'] === null || $one['calls']->isZero() ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($one['cost']->money()->multipliedBy(1000)->dividedBy($one['calls']))->asSureAs($one['cost'])],
                    tone: $one['of_limit']?->isGreaterThanOrEqualTo(self::NEAR_PERCENT) ?? false ? Block::ACT : null);
            }
        }

        return self::table($ask, 'interfaces', [self::whoseColumn($ask), self::column('source', isMain: true), self::column('project'), self::column('calls', Column::FIGURE, true), self::column('failed_share', Column::FIGURE), self::column('of_limit', Column::FIGURE), self::column('middle', Column::FIGURE), self::column('slow', Column::FIGURE), self::column('cost', Column::FIGURE), self::column('thousand', Column::FIGURE)], $rows, self::say('interfaces.how'));
    }

    /**
     * What a source counts, each in its own unit.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function measures(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach (Used::of($id, $ask->days) ?? [] as $at => $one) {
                if (str_starts_with($one->measure, 'feature:') || (self::project($ask) !== null && $one->project !== self::project($ask))) {
                    continue;
                }

                $rows[] = self::row("measure-{$id}-{$at}", ['company' => self::whose($company), 'measure' => self::measured($one->measure), 'source' => self::named(self::sources($ask)[$one->source] ?? ''), 'project' => self::projectNamed($id, $one->project), 'used' => Metric::ok(BigDecimal::of($one->value)->strippedOfTrailingZeros()), 'of_limit' => Unit::on($one->ofLimit === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::of($one->ofLimit)), Unit::PERCENT)]);
            }
        }

        return self::table($ask, 'measures', [self::whoseColumn($ask), self::column('measure', isMain: true), self::column('source'), self::column('project'), self::column('used', Column::FIGURE, true), self::column('of_limit', Column::FIGURE)], $rows, self::say('interfaces.measures_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            foreach (Used::of($id, $ask->days) ?? [] as $one) {
                if ($one->ofLimit !== null && (self::project($ask) === null || $one->project === self::project($ask)) && BigDecimal::of($one->ofLimit)->isGreaterThanOrEqualTo(self::NEAR_PERCENT)) {
                    $said[] = ['said' => self::say('interfaces.look.near', ['name' => self::sources($ask)[$one->source] ?? '', 'measure' => self::measured($one->measure), 'percent' => (string) BigDecimal::of($one->ofLimit)->toScale(0, RoundingMode::Down)]), 'tone' => BigDecimal::of($one->ofLimit)->isGreaterThanOrEqualTo(100) ? Block::ACT : Block::WATCH, 'link' => null];
                }
            }
        }

        return self::sentences('look_at', $said);
    }

    private static function measured(string $measure): Said
    {
        return __('enterprise_tech.measures.'.$measure, locale: 'en') === 'enterprise_tech.measures.'.$measure ? self::named(str_replace('_', ' ', $measure)) : self::say('measures.'.$measure);
    }

    /**
     * Calls, what failed, limits, delays and costs of each source and project. Calls that a watcher counts are told only
     * where the source counts none itself: two counts of one call are not added. `judged` are those of which it is told
     * whether they failed.
     *
     * @return array<string, array{source: int, project: ?int, calls: ?BigDecimal, judged: ?BigDecimal, failed: ?BigDecimal, of_limit: ?BigDecimal, middle: ?int, slow: ?int, cost: ?Metric}>
     */
    private function bySource(Ask $ask, LegalEntity $company): array
    {
        $found = [];
        $none = ['calls' => null, 'judged' => null, 'failed' => null, 'of_limit' => null, 'middle' => null, 'slow' => null, 'cost' => null];
        $isAsked = static fn (?int $project): bool => self::project($ask) === null || $project === self::project($ask);

        foreach (Used::of((int) $company->id, $ask->days) ?? [] as $one) {
            $what = $one->measure === 'calls' ? 'calls' : (in_array($one->measure, self::REFUSED, true) ? 'failed' : null);

            if ($what === null || ! $isAsked($one->project)) {
                continue;
            }

            $its = $found[$one->source.'-'.($one->project ?? 0)] ?? ['source' => $one->source, 'project' => $one->project] + $none;
            $its[$what] = BigDecimal::of($one->value)->plus($its[$what] ?? 0);
            $one->ofLimit !== null && $its['of_limit'] = BigDecimal::max($its['of_limit'] ?? BigDecimal::zero(), $one->ofLimit);
            $found[$one->source.'-'.($one->project ?? 0)] = $its;
        }

        // A source that counts its calls and what failed of them tells of all of them.
        $found = array_map(static fn (array $one): array => ['judged' => $one['failed'] === null ? null : $one['calls']] + $one, $found);
        $counted = array_filter(array_map(static fn (array $one): bool => $one['calls'] !== null, $found));

        foreach ($this->watched->of($company, $ask->days) ?? [] as $one) {
            if ($one->calls === null || ! $isAsked($one->project)) {
                continue;
            }

            $key = $one->source.'-'.($one->project ?? 0);
            $its = $found[$key] ?? ['source' => $one->source, 'project' => $one->project] + $none;

            if (! isset($counted[$key])) {
                $its['calls'] = BigDecimal::of($one->calls)->plus($its['calls'] ?? 0);
                $one->errors !== null && $its['failed'] = BigDecimal::of($one->errors)->plus($its['failed'] ?? 0);
                $one->judged !== null && $its['judged'] = BigDecimal::of($one->judged)->plus($its['judged'] ?? 0);
            }

            $its['middle'] = $one->middleMs === null ? $its['middle'] : max($its['middle'] ?? 0, $one->middleMs);
            $its['slow'] = $one->slowMs === null ? $its['slow'] : max($its['slow'] ?? 0, $one->slowMs);
            $found[$key] = $its;
        }

        $currency = $ask->currency ?? $this->subscribed->currency($company, null);
        $costs = CostFigures::by($this->costs->of($company, $ask->days, $currency) ?? [], static fn (CostPart $one): string => $one->source.'-'.($one->project ?? 0));

        foreach (array_intersect_key($costs, $found) as $key => $parts) {
            $found[$key]['cost'] = $this->costs->sum($company, $ask->days, $parts, $currency, $parts[0]->source);
        }

        uasort($found, static fn (array $a, array $b): int => ($b['calls'] ?? BigDecimal::of(-1))->compareTo($a['calls'] ?? BigDecimal::of(-1)));

        return $found;
    }
}
