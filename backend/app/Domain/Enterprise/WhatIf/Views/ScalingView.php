<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\WhatIf\Advice;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\Grounds\MarketingGround;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Enterprise\WhatIf\WeeksOfAdvertising;
use App\Domain\Intelligence\Response\ResponseTold;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Access\Permissions as P;

/**
 * Where another amount of advertising would bring most, and from which weeks that was learned. Limits a person sets, the
 * cash and the stock are weighed on the page of the what-if, to which this one leads: here nobody supposed anything yet.
 */
final readonly class ScalingView implements View
{
    public function __construct(private MarketingGround $ground, private Advice $advice, private WeeksOfAdvertising $weeks, private AdAccounts $accounts) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition('marketing.scaling', 'marketing', Page::word('scaling.title'), Page::word('scaling.about'), [P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT], ['D03.12', 'D03.03'], ['ad_days', 'orders']);
    }

    public function answer(Ask $ask): Answer
    {
        $asked = new Asked($ask->reader, $ask->companies, $ask->days, AdFigures::currencyOf($ask));
        $in = $this->ground->of($asked)->supposed();
        $covered = $this->accounts->coverage($ask->companies, 'ad_days', 'orders');
        $building = Building::for($ask);
        $ways = static fn (): Leads => new Leads('ways', Page::word('blocks.leads'), [['key' => 'what_if', 'title' => Page::word('questions.marketing_budget'), 'says' => Page::word('about.marketing_budget'), 'link' => '/what-if?model='.MarketingBudget::KEY.'&companies='.implode(',', $ask->companies)]]);

        if ($in->parts === []) {
            return $building->block('ways', Page::word('blocks.leads'), $ways)->answer($covered, [Page::word('scaling.nothing')], Page::word('scaling.method'), state: Answer::UNAVAILABLE);
        }

        $advice = $this->advice->of($asked, $in, []);
        $learned = $this->weeks->learnedOf($asked, 'source', array_map(static fn (int|string $one): string => substr((string) $one, 1), array_keys($in->parts)));

        return $building
            ->block('advice', Page::word('blocks.advice'), static fn (): Block => Page::advised($advice, $asked->currency))
            ->block('learned', Page::word('scaling.learned'), static fn (): Table => self::learned($in->parts, $learned, $asked->currency))
            ->block('to_know', Page::word('blocks.to_know'), static fn (): Sentences => new Sentences('to_know', Page::word('blocks.to_know'), array_map(static fn (string $one): array => ['said' => Page::word('scaling.'.$one), 'tone' => null, 'link' => null], ['together', 'nothing_changed'])))
            ->block('ways', Page::word('blocks.leads'), $ways)
            ->answer($covered, method: Page::word('scaling.method'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $parts
     * @param  array<string, ResponseTold>  $learned
     */
    private static function learned(array $parts, array $learned, string $currency): Table
    {
        $money = static fn (Number|string|null $value): ?Metric => $value === null ? null : Page::estimated(Money::of(Number::of((string) ($value instanceof Number ? $value->told(6) : $value))->told(CurrencyPrecision::for($currency)) ?? '0', $currency));

        return new Table('learned', Page::word('scaling.learned'), [
            new Column('channel', Page::word('columns.channel'), Column::WORDS, true), new Column('state', Page::word('coming.columns.state'), Column::STATE, true), new Column('weeks', Page::word('scaling.columns.weeks'), Column::FIGURE, true),
            new Column('seen_most', Page::word('scaling.columns.seen_most'), Column::FIGURE), new Column('error', Page::word('scaling.columns.error'), Column::FIGURE), new Column('without', Page::word('scaling.columns.without'), Column::FIGURE),
        ], array_map(static function (int|string $key) use ($parts, $learned, $money): array {
            $its = $learned[substr((string) $key, 1)] ?? null;

            return ['key' => (string) $key, 'link' => null, 'tone' => null, 'cells' => array_filter([
                'channel' => $parts[$key]['name'], 'state' => Column::state(Page::word('scaling.states.'.($its?->state ?? ResponseTold::TOO_FEW_WEEKS)), $its?->isLearned() === true ? null : Block::UNKNOWN), 'weeks' => Metric::ok($its->weeks ?? 0),
                'seen_most' => $money($its?->seenMost), 'error' => $money($its?->error), 'without' => $money($its?->without),
            ])];
        }, array_keys($parts)));
    }
}
