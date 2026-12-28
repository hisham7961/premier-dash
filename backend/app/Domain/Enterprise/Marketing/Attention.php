<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Strategy\Said;

/**
 * What of the advertising to look at first, out of what the engines of this area found. It orders and words; it works
 * nothing out. The guardian of marketing asks the same engines, so a page and an incident never say two things.
 */
final readonly class Attention
{
    /** Each kind is told by its heaviest few. */
    private const EACH = 3;

    public function __construct(private ChangedBudgets $budgets, private Tiredness $tiredness, private MonthOfMoney $month) {}

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return array{told: list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string}>, changed: list<array<string, mixed>>, left: int} with how many sharply changed budgets nobody looked at
     */
    public function of(AdFigures $figures, array $filters = []): array
    {
        ['found' => $changed, 'left' => $left] = $this->budgets->in($figures, within: $filters['source'] ?? null);
        $of = static fn (array $these): array => array_slice(array_map(static fn (array $one): array => array_diff_key($one, ['of' => 0]), $these), 0, self::EACH);

        return ['told' => [...$of(self::moved($changed)), ...$of($this->tired($figures, $filters)), ...($filters === [] ? $of($this->pace($figures)) : [])], 'changed' => $changed, 'left' => $left];
    }

    /** @return array{told: list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string, of: array<string, mixed>}>, left: int} */
    public function budgets(AdFigures $figures): array
    {
        ['found' => $changed, 'left' => $left] = $this->budgets->in($figures);

        return ['told' => self::moved($changed), 'left' => $left];
    }

    /** That some were not looked at is another thing than that nothing was found. */
    public static function notLookedAt(int $left): Said
    {
        return self::say('not_looked', ['n' => $left]);
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string, of: array<string, mixed>}>
     */
    public function tired(AdFigures $figures, array $filters = []): array
    {
        $rows = array_values(array_filter($this->tiredness->in($figures, $filters, isPriced: false)['rows'] ?? [], static fn (array $one): bool => $one['state'] === Fatigue::TIRES));

        return array_map(static fn (array $one): array => self::it('fatigue', self::say('tires', ['name' => $one['name'], 'often' => (string) $one['moved']['ad_frequency'], 'clicks' => (string) $one['moved']['ad_click_rate']]), Block::WATCH, 'creatives') + ['of' => $one], $rows);
    }

    /** @return list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string, of: array<string, mixed>}> none or one */
    public function pace(AdFigures $figures): array
    {
        ['pace' => $pace, 'without' => $without] = $this->month->of($figures);
        $said = match ($pace->state) {
            Pace::AHEAD, Pace::BEHIND, Pace::SPENT => self::say('pace_'.$pace->state, ['gone' => $pace->gone, 'of' => $pace->of, 'spent' => self::words($pace->spent), 'planned' => self::words($pace->planned)]),
            Pace::UNKNOWN, Pace::NO_RATE => $pace->whyUnknown(),
            default => null,
        };

        if ($said === null) {
            return [];
        }

        $tone = match ($pace->state) {
            Pace::AHEAD, Pace::SPENT => Block::ACT, Pace::BEHIND => Block::WATCH, default => Block::UNKNOWN
        };

        return [self::it('pace', $without === null ? $said : self::say('pace_without', ['pace' => $said, 'names' => $without]), $tone, 'budget') + ['of' => ['pace' => $pace]]];
    }

    /**
     * @param  list<array<string, mixed>>  $changed
     * @return list<array{kind: string, said: Said, tone: string, view: string, campaign: ?string, of: array<string, mixed>}>
     */
    private static function moved(array $changed): array
    {
        return array_map(static function (array $one): array {
            $span = $one['its']->spans['after']['verdict'] === Disruption::TOO_LITTLE ? $one['its']->spans['during'] : $one['its']->spans['after'];
            $cost = $span['moved']['ad_cost_per_claimed_order'];

            return self::it('budget', self::say('budget_'.($one['its']->isBack() ? 'back' : ($one['its']->isRepeated() ? 'again' : 'once')), [
                'name' => $one['name'], 'first' => $one['its']->first(), 'last' => $one['its']->last(), 'n' => count($one['its']->changes),
                'orders' => self::say('moved', ['by' => (string) ($span['moved']['attributed_orders'] ?? '?')]), 'cost' => $cost === null ? self::say('cost_unknown') : self::say('cost_moved', ['by' => (string) $cost]),
                'else' => $one['else']['found'] === [] ? self::say($one['else']['unseen'] === [] ? 'nothing_else' : 'nothing_else_seen') : self::say('something_else', ['n' => count($one['else']['found'])]),
            ]), $cost?->isPositive() === true ? Block::WATCH : Block::UNKNOWN, 'campaigns', $one['source'].':'.$one['campaign']) + ['of' => $one + ['moved' => $span['moved']]];
        }, array_values(array_filter($changed, static fn (array $one): bool => $one['its']->verdict() === Disruption::WENT_TOGETHER)));
    }

    /** @return array{kind: string, said: Said, tone: string, view: string, campaign: ?string} */
    private static function it(string $kind, Said $said, string $tone, string $view, ?string $campaign = null): array
    {
        return ['kind' => $kind, 'said' => $said, 'tone' => $tone, 'view' => $view, 'campaign' => $campaign];
    }

    public static function words(Metric $amount): string
    {
        return $amount->money() === null ? (string) $amount->decimal() : $amount->money()->rounded()->toResponseString().' '.$amount->money()->currency;
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_marketing.look.'.$what, $with);
    }
}
