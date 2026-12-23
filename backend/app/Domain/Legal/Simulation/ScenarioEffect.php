<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What a scenario does to sales, to profit and to what is left after tax: for the company, and for
 * the companies seen together.
 *
 * What changes is worked out from what the author typed, what an approved rule charges and what
 * somebody researched. It is set against the last year of the company's own books where the reader
 * may see them, and stands by itself where not. The tax is the difference between two charges on
 * two profits by the same approved rules, never a rate applied to the change: a profit that climbs
 * into another band pays that band's rate on the part inside it.
 *
 * ## A missing part leaves the profit unsaid
 *
 * The parts that are known are listed. The profit is not drawn from them, because one that is silent
 * about a cost looks better than it is, and it is the figure somebody decides on. What is missing is
 * named with the field of the form that states it.
 *
 * ## The group
 *
 * The companies in view added up as their books stand. What they sell to each other is not taken
 * out, and each is taxed by itself, so for the group a tax is shown only as what changes.
 */
final class ScenarioEffect
{
    public const FROM = 'from';

    public const TO = 'to';

    public const GROUP = 'group';

    /** What is shown of each, in the order a profit and loss is read. */
    private const LINES = [
        'sales' => ['Sales', 'المبيعات'],
        'profit' => ['Profit before tax', 'الربح قبل الضريبة'],
        'tax' => ['Tax on the profit', 'الضريبة على الربح'],
        'left' => ['Left after tax', 'المتبقي بعد الضريبة'],
    ];

    public function __construct(
        private readonly SupposedChanges $changes = new SupposedChanges,
        private readonly ProfitTax $profitTax = new ProfitTax,
    ) {}

    /**
     * @param  array<string, mixed>  $outcome  as `ScenarioOutcome::for()` gives it
     * @param  array<string, mixed>|null  $figures  what the what-if engine worked out, for the kinds that start from the books
     * @return array{why: Metric|null, period: array{from: string, to: string}|null, parts: list<array<string, mixed>>, unknown: list<array{key: string, en: string, ar: string, field: string|null}>, notes: list<array{en: string, ar: string}>}
     */
    public function of(ScenarioRun $run, array $outcome, ?array $figures, BooksInHand $books): array
    {
        $unknown = [];
        $notes = [];

        if ($figures === null) {
            $changes = $this->changes->of($run, $outcome, $books);
            $parts = array_map(fn (SupposedChange $change): array => $this->company($run, $change, $books), $changes);
            $unknown = self::missingFrom($run, $changes);
        } elseif (! isset($figures['period'])) {
            return ['why' => $figures['revenue'], 'period' => null, 'parts' => [], 'unknown' => [], 'notes' => []];
        } elseif (isset($figures['moved'])) {
            $parts = [$this->side($run, self::FROM, $figures, $books), $this->side($run, self::TO, $figures, $books)];
            $notes[] = [
                'en' => 'The sales and what they cost move whole, as if the other company sold to the customers itself. Where one of the two sells through the other, the price between them divides the profit, and that price is not stated here.',
                'ar' => 'تنتقل المبيعات وتكلفتها كاملة، كأن الشركة الأخرى تبيع للعملاء بنفسها. وحيث تبيع إحداهما عبر الأخرى يقسم السعرُ بينهما الربحَ، وهذا السعر غير مذكور هنا.',
            ];

            if ($figures['to']['scenario']['revenue']->reason === Unavailable::MISSING_EXCHANGE_RATE) {
                $unknown['rate_between_the_two'] = [
                    'key' => 'rate_between_the_two',
                    'en' => 'The two companies keep their books in different currencies, and no exchange rate between them is stated or on file.',
                    'ar' => 'تمسك الشركتان دفاترهما بعملتين مختلفتين، ولا يوجد سعر صرف مذكور أو محفوظ بينهما.',
                    'field' => 'rate_between_the_two',
                ];
            }
        } else {
            $parts = [$this->grown($run, $figures, $books)];

            if ($run->entity === null) {
                $unknown['legal_entity_id'] = [
                    'key' => 'legal_entity_id',
                    'en' => 'Which company this is about is not stated, so no tax on the profit is worked out.',
                    'ar' => 'لا يُذكر أي شركة يخصّها هذا، فلا تُحتسب ضريبة على الربح.',
                    'field' => 'legal_entity_id',
                ];
            }
        }

        [$group, $about] = $this->together($run, $outcome, $parts, $books, $unknown);
        $parts = [...$parts, ...($group === null ? [] : [$group])];
        $notes = [...$notes, ...$about];

        if (array_filter($parts, static fn (array $part): bool => $part['rules'] !== []) !== []) {
            $notes[] = [
                'en' => 'Each tax is worked out on the profit as it stands here. A tax return adjusts that profit, and those adjustments are not in it.',
                'ar' => 'تُحتسب كل ضريبة على الربح كما هو هنا. والإقرار الضريبي يعدّل هذا الربح، وتلك التعديلات ليست فيه.',
            ];
        }

        return [
            'why' => null,
            'period' => array_filter($parts, static fn (array $part): bool => $part['lines']['sales']['before'] !== null || $part['lines']['profit']['before'] !== null) === []
                ? null
                : ['from' => $books->from->toDateString(), 'to' => $books->to->toDateString()],
            'parts' => array_map(self::shown(...), $parts),
            'unknown' => array_values($unknown),
            'notes' => $notes,
        ];
    }

    /**
     * What the scenario does to the one company it is about, for a client or a comparison that has
     * room for one figure. Null where it compares places, which are answers and not parts of one.
     *
     * @param  array<string, mixed>  $effect  as `of()` gives it
     * @return array{sales: Metric, profit: Metric, tax: Metric, left: Metric}|null
     */
    public static function onTheCompany(array $effect): ?array
    {
        $companies = self::companiesIn($effect);

        return count($companies) === 1 ? self::changesOf($companies[0]) : null;
    }

    /**
     * @param  array<string, mixed>  $effect
     * @return array{sales: Metric, profit: Metric, tax: Metric, left: Metric}|null
     */
    public static function onTheGroup(array $effect): ?array
    {
        $group = self::groupIn($effect);

        return $group === null ? null : self::changesOf($group);
    }

    /**
     * What one line of it changes by, or why there is no one figure for it.
     *
     * @param  array<string, mixed>  $effect
     * @param  bool  $together  for the companies in view, and not for the one it is about
     */
    public static function changeIn(array $effect, string $line, bool $together = false): Metric
    {
        $changes = $together ? self::onTheGroup($effect) : self::onTheCompany($effect);

        if ($changes !== null) {
            return $changes[$line];
        }

        $parts = $together ? array_filter([self::groupIn($effect)]) : self::companiesIn($effect);

        return $effect['why'] ?? (count($parts) === 1 ? array_values($parts)[0]['why'] : null) ?? SimulatedBasis::unavailable(...match (true) {
            count($parts) > 1 => [
                Unavailable::NOTHING_TO_COMPARE,
                'This scenario is about several companies or places, and each has its own figure.',
                'هذا السيناريو عن عدة شركات أو أماكن، ولكلٍّ منها رقمه.',
            ],
            $together => [
                Unavailable::NOTHING_TO_COMPARE,
                'This scenario was not worked out for several companies together.',
                'لم يُحتسب هذا السيناريو لعدة شركات معاً.',
            ],
            $parts === [] => [
                Unavailable::NO_COMPANY_IN_SCOPE,
                'This scenario names no company.',
                'لا يذكر هذا السيناريو شركة.',
            ],
            default => [
                Unavailable::DATA_NOT_AVAILABLE,
                'There are no books to set this against, so what it changes is not known.',
                'لا توجد دفاتر يُقارن بها هذا، فلا يُعرف ما يغيّره.',
            ],
        });
    }

    /** @return list<array<string, mixed>> */
    private static function companiesIn(array $effect): array
    {
        return array_values(array_filter($effect['parts'] ?? [], static fn (array $part): bool => $part['whose'] !== self::GROUP));
    }

    /**
     * @param  array<string, mixed>  $effect
     * @return array<string, mixed>|null
     */
    private static function groupIn(array $effect): ?array
    {
        return array_values(array_filter($effect['parts'] ?? [], static fn (array $part): bool => $part['whose'] === self::GROUP))[0] ?? null;
    }

    /**
     * What each line changes by. A company that does not exist yet changes from nothing to itself.
     *
     * @param  array<string, mixed>  $part
     * @return array<string, Metric>|null
     */
    private static function changesOf(array $part): ?array
    {
        $changes = array_map(
            static fn (array $line): ?Metric => $part['whose'] === SupposedChange::PLANNED ? $line['after'] : $line['change'],
            array_column($part['lines'], null, 'key'),
        );

        return count(array_filter($changes)) === count(self::LINES) ? $changes : null;
    }

    /**
     * What nobody has stated, once each. Where some of the places compared have it and others do not,
     * the ones that lack it are named.
     *
     * @param  list<SupposedChange>  $changes
     * @return array<string, array{key: string, en: string, ar: string, field: string|null}>
     */
    private static function missingFrom(ScenarioRun $run, array $changes): array
    {
        $unknown = array_merge(...array_map(static fn (SupposedChange $change): array => $change->unknown, $changes));

        foreach ($unknown as $key => $missing) {
            $lack = array_filter($changes, static fn (SupposedChange $change): bool => isset($change->unknown[$key]) && $change->place !== null);

            if ($lack === [] || count($lack) === count($changes)) {
                continue;
            }

            $places = array_map(static fn (SupposedChange $change) => $run->place((int) $change->place), $lack);
            $unknown[$key]['en'] = rtrim($missing['en'], '.').': '.implode(', ', array_map(static fn ($place): string => (string) $place?->name, $places)).'.';
            $unknown[$key]['ar'] = rtrim($missing['ar'], '.').': '.implode('، ', array_map(static fn ($place): string => (string) ($place?->name_ar ?? $place?->name), $places)).'.';
        }

        return $unknown;
    }

    /**
     * One company in one place, as the scenario leaves it.
     *
     * @return array<string, mixed>
     */
    private function company(ScenarioRun $run, SupposedChange $change, BooksInHand $books): array
    {
        [$had, $why, $rate] = $this->had($run, $change, $books);

        $in = static fn (SupposedAmount $amount): SupposedAmount => $rate === null ? $amount : $rate->convert($amount);
        $sales = $in($change->sales);
        $profit = $in($change->profit());
        $later = $change->recurs && ! $change->once->isNought() && $change->laterProfit()->isKnown() ? $in($change->laterProfit()) : null;

        $part = [
            ...self::part($change->whose, $change->entity, $change->place, $rate === null ? $change->currency : $rate->to),
            'why' => $why,
            'made_of' => array_map(static fn (array $line): array => [...$line, 'amount' => $in($line['amount'])], $change->madeOf),
            'rates' => array_map(static fn (StatedRate $one): array => $one->shown(), [...array_values($change->rates), ...($rate === null ? [] : [$rate])]),
            'notes' => $change->notes,
            'rate' => $rate,
        ];

        $part = match (true) {
            $change->shapeBefore !== null => $this->underAnotherForm($run, $change, $part, $had, $in, $books),
            $change->whose === SupposedChange::PLANNED => $this->newlyFormed($run, $change, $part, $sales, $profit, $later),
            default => $this->changed($run, $change, $part, $had, $sales, $profit, $later, $books),
        };

        if ($later !== null && $change->once->isKnown()) {
            $part['notes'][] = [
                'en' => 'This is the first year: it carries what is paid once and a full year of what is paid every year.',
                'ar' => 'هذه هي السنة الأولى: تتحمّل ما يُدفع مرة واحدة وسنة كاملة مما يُدفع كل سنة.',
            ];
        }

        return $part;
    }

    /**
     * A company nobody has formed: all of it is supposed, and taxed where it would be.
     *
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function newlyFormed(ScenarioRun $run, SupposedChange $change, array $part, SupposedAmount $sales, SupposedAmount $profit, ?SupposedAmount $later): array
    {
        [$from, $to] = self::aYearFrom($run->date());
        $charge = fn (SupposedAmount $on): array => $this->charged($run, null, $change->shape ?? new Supposition, (int) $change->taxedIn, $on, $from, $to);
        $first = $charge($profit);

        return [
            ...$part,
            'lines' => [
                'sales' => self::line(after: $sales),
                'profit' => self::line(after: $profit),
                'tax' => self::line(after: $first['tax']),
                'left' => self::line(after: $first['left']),
            ],
            'later' => $later === null ? null : ['profit' => $later, 'left' => $charge($later)['left']],
            'taxed_in' => $change->taxedIn,
            'rules' => $first['trace'],
        ];
    }

    /**
     * A company that exists, with what the scenario adds to it or puts in its place.
     *
     * @param  array<string, mixed>  $part
     * @param  array{sales: SupposedAmount, profit: SupposedAmount}|null  $had
     * @return array<string, mixed>
     */
    private function changed(
        ScenarioRun $run,
        SupposedChange $change,
        array $part,
        ?array $had,
        SupposedAmount $sales,
        SupposedAmount $profit,
        ?SupposedAmount $later,
        BooksInHand $books,
    ): array {
        // A supposed turnover is the whole of what is sold, so what it changes is the rest of it.
        $by = static fn (string $key, SupposedAmount $said): ?SupposedAmount => ! $change->isTheWhole ? $said : ($had === null ? null : $said->minus($had[$key]));
        $after = static fn (string $key, SupposedAmount $said): ?SupposedAmount => $change->isTheWhole ? $said : ($had === null ? null : $had[$key]->plus($said));

        $part['lines'] = [
            'sales' => self::line($had['sales'] ?? null, $after('sales', $sales), $by('sales', $sales)),
            'profit' => self::line($had['profit'] ?? null, $after('profit', $profit), $by('profit', $profit)),
        ];

        if ($change->taxedIn !== null) {
            return $this->taxedElsewhere($run, $change, $part, $profit, $later);
        }

        $home = $change->entity?->jurisdiction_id === null ? null : (int) $change->entity->jurisdiction_id;
        $then = $after('profit', $profit);
        $untaxed = match (true) {
            $change->entity === null => $change->lacks('legal_entity_id', [
                'Which company this is about is not stated, so it is not set against its books and no tax on profit is worked out.',
                'لا يُذكر أي شركة يخصّها هذا، فلا يُقارن بدفاترها ولا تُحتسب ضريبة على الربح.',
            ]),
            $home === null => SupposedAmount::unknown(SimulatedBasis::noCoverage(
                'This company names no jurisdiction, so no rule can be read for it.',
                'لا تحدّد هذه الشركة ولاية قضائية، فلا يمكن قراءة قاعدة لها.',
            )),
            ! $profit->isKnown() => $profit,
            $had === null => SupposedAmount::unknown($part['why'] ?? self::notSetAgainstBooks()),
            ! $had['profit']->isKnown() => $had['profit'],
            default => null,
        };

        // What is paid out of a profit does not change the tax on it, whatever that is.
        $unchanged = $change->paidOut !== null;
        $nought = SupposedAmount::of(0, (string) $part['currency']);

        if ($untaxed !== null) {
            $tax = $unchanged ? $nought : $untaxed;
            $left = $unchanged ? $this->paid($change, $part)->negated() : $untaxed;

            return [
                ...$part,
                'lines' => $change->isTheWhole && $had === null
                    ? [...$part['lines'], 'tax' => self::line(after: $tax), 'left' => self::line(after: $left)]
                    : [...$part['lines'], 'tax' => self::line(change: $tax), 'left' => self::line(change: $left)],
            ];
        }

        $before = $this->charged($run, $change->entity, new Supposition, (int) $home, $had['profit'], $books->from, $books->to);
        $selling = self::selling($after('sales', $sales));
        $charge = fn (SupposedAmount $on): array => $unchanged ? $before : $this->charged($run, $change->entity, $selling, (int) $home, $on, $books->from, $books->to);
        $now = $charge($then);
        $leftNow = $unchanged ? $now['left']->minus($this->paid($change, $part)) : $now['left'];

        return [
            ...$part,
            'lines' => [
                ...$part['lines'],
                'tax' => self::line($before['tax'], $now['tax'], $unchanged ? $nought : $now['tax']->minus($before['tax'])),
                'left' => self::line($before['left'], $leftNow, $unchanged ? $this->paid($change, $part)->negated() : $now['left']->minus($before['left'])),
            ],
            'later' => $later === null ? null : ['profit' => $later, 'left' => $charge($had['profit']->plus($later))['left']->minus($before['left'])],
            'taxed_in' => $home,
            'rules' => $now['trace'] === [] ? $before['trace'] : $now['trace'],
        ];
    }

    /**
     * A branch in another country. Its place charges what it makes there, and what the company's own
     * country does about the same profit is said not to be known.
     *
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function taxedElsewhere(ScenarioRun $run, SupposedChange $change, array $part, SupposedAmount $profit, ?SupposedAmount $later): array
    {
        [$from, $to] = self::aYearFrom($run->date());
        $charge = fn (SupposedAmount $on): array => $this->charged($run, null, $change->shape ?? new Supposition, (int) $change->taxedIn, $on, $from, $to);
        $first = $charge($profit);
        $home = $change->entity?->jurisdiction_id === null ? null : $run->place((int) $change->entity->jurisdiction_id);

        $part['notes'][] = $home === null ? [
            'en' => 'The tax is the one of the place of the branch. Whether the company\'s own country charges the same profit is not worked out, because no company is named.',
            'ar' => 'الضريبة هي ضريبة مكان الفرع. ولا يُحتسب إن كانت دولة الشركة تفرض ضريبة على الربح نفسه، لأن الشركة غير مذكورة.',
        ] : [
            'en' => 'The tax is the one of the place of the branch. Whether '.$home->name.' charges the same profit too, and what it takes off for the tax paid there, is not worked out here.',
            'ar' => 'الضريبة هي ضريبة مكان الفرع. ولا يُحتسب هنا إن كانت '.($home->name_ar ?? $home->name).' تفرض ضريبة على الربح نفسه، ولا ما تخصمه مقابل الضريبة المدفوعة هناك.',
        ];

        return [
            ...$part,
            'lines' => [...$part['lines'], 'tax' => self::line(change: $first['tax']), 'left' => self::line(change: $first['left'])],
            'later' => $later === null ? null : ['profit' => $later, 'left' => $charge($later)['left']],
            'taxed_in' => $change->taxedIn,
            'rules' => $first['trace'],
        ];
    }

    /**
     * One profit charged under two legal forms, and what the change costs once.
     *
     * @param  array<string, mixed>  $part
     * @param  array{sales: SupposedAmount, profit: SupposedAmount}|null  $had
     * @param  callable(SupposedAmount): SupposedAmount  $in
     * @return array<string, mixed>
     */
    private function underAnotherForm(ScenarioRun $run, SupposedChange $change, array $part, ?array $had, callable $in, BooksInHand $books): array
    {
        $supposed = $change->profitEitherWay;
        $profit = $supposed !== null ? $in($supposed) : ($had['profit'] ?? SupposedAmount::unknown($part['why'] ?? self::notSetAgainstBooks()));
        $nought = SupposedAmount::of(0, (string) $part['currency']);
        $once = $in($change->once);

        $charge = fn (Supposition $shape): array => $this->charged($run, $change->entity, $shape, (int) $change->taxedIn, $profit, $books->from, $books->to);
        $before = $charge($change->shapeBefore ?? new Supposition);
        $after = $charge($change->shape ?? new Supposition);
        $saved = $before['tax']->minus($after['tax']);

        $part['notes'][] = [
            'en' => 'Both forms are charged on the same profit, before what the change costs once.',
            'ar' => 'يُحتسب الشكلان على الربح نفسه، قبل ما يكلّفه التغيير مرة واحدة.',
        ];

        return [
            ...$part,
            'lines' => [
                'sales' => $supposed === null && $had !== null ? self::line($had['sales'], $had['sales'], $nought) : self::line(change: $nought),
                'profit' => self::line($profit->isKnown() ? $profit : null, $profit->isKnown() ? $profit->minus($once) : null, $once->negated()),
                'tax' => self::line($before['tax'], $after['tax'], $saved->negated()),
                'left' => self::line($before['left'], $after['left']->minus($once), $saved->minus($once)),
            ],
            'later' => $change->once->isNought() ? null : ['profit' => $nought, 'left' => $saved],
            'taxed_in' => $change->taxedIn,
            'rules' => $after['trace'],
        ];
    }

    /**
     * More sales, as the what-if engine worked them out and as the law would charge them.
     *
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function grown(ScenarioRun $run, array $figures, BooksInHand $books): array
    {
        $of = static fn (string $figure): array => self::line(
            SupposedAmount::read($figures['baseline'][$figure]),
            SupposedAmount::read($figures['scenario'][$figure]),
            SupposedAmount::read($figures['impact'][$figure]['change']),
        );
        $tax = $figures['statutory_tax'];
        $left = $tax['net_profit_after_tax'];
        $sales = $of('revenue');

        return [
            ...self::part(
                $run->entity !== null ? SupposedChange::COMPANY : (count($books->inView) > 1 ? self::GROUP : SupposedChange::UNNAMED),
                $run->entity,
                null,
                (string) ($sales['before']->currency ?? $books->groupCurrency),
            ),
            'made_of' => self::knownOnly([
                ['key' => 'sales', 'label' => 'Sales', 'label_ar' => 'المبيعات', 'amount' => $sales['change'], 'adds' => true],
                ['key' => 'cost_of_sales', 'label' => 'Cost of what is sold', 'label_ar' => 'تكلفة ما يُباع', 'amount' => $of('cost_of_sales')['change'], 'adds' => false],
                ['key' => 'operating_expenses', 'label' => 'Operating expenses', 'label_ar' => 'المصروفات التشغيلية', 'amount' => $of('operating_expenses')['change'], 'adds' => false],
            ]),
            'lines' => [
                'sales' => $sales,
                'profit' => $of('net_profit'),
                'tax' => self::line(SupposedAmount::read($tax['baseline']), SupposedAmount::read($tax['scenario']), SupposedAmount::read($tax['change'])),
                'left' => self::line(SupposedAmount::read($left['baseline']), SupposedAmount::read($left['scenario']), SupposedAmount::read($left['change'])),
            ],
            'taxed_in' => $tax['trace'] === [] ? null : (int) $tax['trace'][0]['jurisdiction_id'],
            'rules' => $tax['trace'],
        ];
    }

    /**
     * One of two companies that sales move between, charged by the rules of its own place.
     *
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    private function side(ScenarioRun $run, string $side, array $figures, BooksInHand $books): array
    {
        $entity = LegalEntity::query()->find((int) $run->definition->integer($side.'_legal_entity_id'));
        $at = $figures[$side];
        $sales = [SupposedAmount::read($at['baseline']['revenue']), SupposedAmount::read($at['scenario']['revenue'])];
        $profit = [SupposedAmount::read($at['baseline']['net_profit']), SupposedAmount::read($at['scenario']['net_profit'])];

        $home = $entity?->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id;
        $nowhere = SupposedAmount::unknown(SimulatedBasis::noCoverage(
            'This company names no jurisdiction, so no rule can be read for it.',
            'لا تحدّد هذه الشركة ولاية قضائية، فلا يمكن قراءة قاعدة لها.',
        ));
        $charge = fn (Supposition $shape, SupposedAmount $on): array => $home === null
            ? ['tax' => $nowhere, 'left' => $nowhere, 'trace' => []]
            : $this->charged($run, $entity, $shape, $home, $on, $books->from, $books->to);

        $before = $charge(new Supposition, $profit[0]);
        $after = $charge(self::selling($sales[1]), $profit[1]);

        $part = [
            ...self::part($side, $entity, null, (string) ($sales[0]->currency ?? $profit[0]->currency ?? $books->groupCurrency)),
            'lines' => [
                'sales' => self::line($sales[0], $sales[1], $sales[1]->minus($sales[0])),
                'profit' => self::line($profit[0], $profit[1], $profit[1]->minus($profit[0])),
                'tax' => self::line($before['tax'], $after['tax'], $after['tax']->minus($before['tax'])),
                'left' => self::line($before['left'], $after['left'], $after['left']->minus($before['left'])),
            ],
            'taxed_in' => $home,
            'rules' => $after['trace'] === [] ? $before['trace'] : $after['trace'],
        ];

        $rate = $books->betweenTheTwo;

        return $rate === null ? $part : [...$part, 'rate' => $rate, 'rates' => $side === self::TO ? [$rate->shown()] : []];
    }

    /**
     * What it does to the companies in view together, where there is more to them than the company
     * the scenario is about.
     *
     * @param  array<string, mixed>  $outcome
     * @param  list<array<string, mixed>>  $parts
     * @param  array<string, array{key: string, en: string, ar: string, field: string|null}>  $unknown
     * @return array{0: array<string, mixed>|null, 1: list<array{en: string, ar: string}>}
     */
    private function together(ScenarioRun $run, array $outcome, array $parts, BooksInHand $books, array &$unknown): array
    {
        $moves = count($parts) === 2 && $parts[0]['whose'] === self::FROM;

        if ($parts === [] || $books->inView === [] || $parts[0]['whose'] === self::GROUP) {
            return [null, []];
        }

        // Asked about no company: either these are the ones it starts from, or a turnover was stated
        // whole and nothing says whose it replaces.
        if ($parts[0]['whose'] === SupposedChange::UNNAMED && ($run->restates() || $parts[0]['lines']['sales']['change'] === null)) {
            return [null, []];
        }

        if (count($parts) > 1 && ! $moves) {
            return [null, [[
                'en' => 'This compares several places. Ask about one of them to see what it does to the companies together.',
                'ar' => 'يقارن هذا بين عدة أماكن. اسأل عن واحد منها لترى أثره على الشركات معاً.',
            ]]];
        }

        $own = array_merge(...array_map(static fn (array $part): array => $part['entity'] === null || $part['whose'] === SupposedChange::PLANNED ? [] : EntityBooks::verifiedCompanies($part['entity']), $parts));

        if (! $moves && $own !== [] && array_diff($books->inView, $own) === []) {
            return [null, [$books->mayCombine ? [
                'en' => 'Only this company is in view, so what it does to the group is not shown. Choose the group\'s other companies as well to see it.',
                'ar' => 'هذه الشركة وحدها معروضة، فلا يظهر أثره على المجموعة. اختر شركات المجموعة الأخرى أيضاً لتراه.',
            ] : [
                'en' => 'What it does to the group is not shown, because your role does not show several companies as one figure.',
                'ar' => 'لا يظهر أثره على المجموعة، لأن دورك لا يعرض عدة شركات في رقم واحد.',
            ]]];
        }

        $group = [...self::part(self::GROUP, null, null, $books->groupCurrency), 'companies' => count($books->inView)];
        $joins = count($books->inView) > 1 || $parts[0]['whose'] === SupposedChange::PLANNED;
        $all = $joins && ! $books->mayCombine
            ? SimulatedBasis::unavailable(
                Unavailable::NOT_PERMITTED,
                'Seeing several companies as one figure needs permission to view combined reports.',
                'تتطلب رؤية عدة شركات في رقم واحد صلاحية عرض التقارير المجمّعة.',
                ['permission' => Permissions::REPORTS_VIEW_COMBINED],
            )
            : ($books->ofAll)();

        if ($all instanceof Metric) {
            return [[...$group, 'why' => $all], []];
        }

        $sum = ['sales' => null, 'profit' => null, 'tax' => null, 'left' => null];

        foreach ($parts as $part) {
            $rate = $this->toTheGroup($run, $part, $books);

            foreach (array_keys($sum) as $line) {
                // A company nobody has formed is new to the group with everything it has.
                $change = $part['lines'][$line][$part['whose'] === SupposedChange::PLANNED ? 'after' : 'change'];

                if ($line === 'left' && $run->definition->type === LegalScenarioType::DIVIDENDS) {
                    $change = $this->leavesTheGroup($run, $outcome, $part, $unknown);
                }

                $change ??= SupposedAmount::unknown($part['why'] ?? self::notSetAgainstBooks());
                $change = $rate instanceof StatedRate ? $rate->convert($change) : ($rate instanceof Metric && $change->isKnown() ? SupposedAmount::unknown($rate) : $change);
                $sum[$line] = $sum[$line] === null ? $change : $sum[$line]->plus($change);
            }

            if ($rate instanceof StatedRate) {
                $group['rates'][] = $rate->shown();
            }
        }

        $had = ['sales' => SupposedAmount::read($all['revenue']), 'profit' => SupposedAmount::read($all['net_profit'])];
        $set = static fn (string $line): array => $had[$line]->isKnown() && $sum[$line]->isKnown()
            ? self::line($had[$line], $had[$line]->plus($sum[$line]), $sum[$line])
            : self::line($had[$line]->isKnown() ? $had[$line] : null, null, $sum[$line]);

        return [[
            ...$group,
            'why' => $had['sales']->why ?? $had['profit']->why,
            'lines' => ['sales' => $set('sales'), 'profit' => $set('profit'), 'tax' => self::line(change: $sum['tax']), 'left' => self::line(change: $sum['left'])],
            'notes' => ! $joins ? [] : [[
                'en' => 'The companies are added up as their books stand, and what they sell to each other is not taken out. Each is taxed by itself, so the tax is shown only as what changes.',
                'ar' => 'تُجمع الشركات كما هي دفاترها، ولا يُستبعد ما تبيعه إحداها للأخرى. وكلٌّ منها تُفرض عليها ضريبتها وحدها، فلا تظهر الضريبة إلا بما يتغيّر منها.',
            ]],
        ], []];
    }

    /**
     * What a distribution takes out of the companies seen together: all of it where the shareholder
     * is outside them, and only what is withheld where the shareholder is one of them.
     *
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $part  the company that pays it out
     * @param  array<string, array{key: string, en: string, ar: string, field: string|null}>  $unknown
     */
    private function leavesTheGroup(ScenarioRun $run, array $outcome, array $part, array &$unknown): ?SupposedAmount
    {
        $inside = $run->definition->boolean('recipient_is_in_the_group');

        if ($inside === null) {
            $says = [
                'Whether the shareholder is a company of the group is not stated, so what leaves the group is not known.',
                'كون المساهم شركة من المجموعة غير مذكور، فلا يُعرف ما يخرج من المجموعة.',
            ];
            $unknown['recipient_is_in_the_group'] = ['key' => 'recipient_is_in_the_group', 'en' => $says[0], 'ar' => $says[1], 'field' => 'recipient_is_in_the_group'];

            return SupposedAmount::unknown(SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, ...$says));
        }

        if (! $inside) {
            return $part['lines']['left']['change'];
        }

        $withheld = SupposedAmount::read($outcome['tax']['liability'])->negated();

        return $part['rate'] instanceof StatedRate ? $part['rate']->convert($withheld) : $withheld;
    }

    /**
     * The rate that takes this company's figures into the group's money, null where they are in it
     * already, or why there is none.
     *
     * @param  array<string, mixed>  $part
     */
    private function toTheGroup(ScenarioRun $run, array $part, BooksInHand $books): StatedRate|Metric|null
    {
        if ($part['currency'] === $books->groupCurrency) {
            return null;
        }

        // There and back on one rate, or an amount typed in the group's own money comes out changed.
        foreach ($part['rate'] instanceof StatedRate ? [$part['rate'], $part['rate']->reversed()] : [] as $stated) {
            if ($stated->from === $part['currency'] && $stated->to === $books->groupCurrency) {
                return $stated;
            }
        }

        $typed = $part['whose'] === SupposedChange::COMPANY ? null : $run->definition->decimal('exchange_rate');

        return $typed !== null
            ? StatedRate::typed((string) $part['currency'], $books->groupCurrency, $typed)
            : StatedRate::onFile($run->record, (string) $part['currency'], $books->groupCurrency, $books->to, $books->inView) ?? SimulatedBasis::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'These figures are in '.$part['currency'].' and the companies together are shown in '.$books->groupCurrency.'. No exchange rate between the two is on file, so they are not added.',
                'هذه الأرقام بعملة '.$part['currency'].' والشركات معاً تُعرض بعملة '.$books->groupCurrency.'. ولا يوجد سعر صرف محفوظ بينهما، فلا تُجمع.',
            );
    }

    /**
     * What the company had in the last year of its books, why that cannot be read, and the rate that
     * takes what the author typed into the money those books are kept in.
     *
     * @return array{0: array{sales: SupposedAmount, profit: SupposedAmount}|null, 1: Metric|null, 2: StatedRate|null}
     */
    private function had(ScenarioRun $run, SupposedChange $change, BooksInHand $books): array
    {
        if ($change->entity === null || $change->whose === SupposedChange::PLANNED) {
            return [null, null, null];
        }

        $figures = ($books->ofOne)($change->entity);

        if ($figures instanceof Metric) {
            return [null, $figures, null];
        }

        $had = ['sales' => SupposedAmount::read($figures['revenue']), 'profit' => SupposedAmount::read($figures['net_profit'])];
        $kept = $had['sales']->currency ?? $had['profit']->currency;

        if ($kept === null || $kept === $change->currency) {
            return $kept === null ? [null, $had['sales']->why ?? $had['profit']->why, null] : [$had, null, null];
        }

        $typed = $run->definition->decimal('exchange_rate');
        $rate = $typed !== null
            ? StatedRate::typed($change->currency, $kept, $typed)
            : StatedRate::onFile($run->record, $change->currency, $kept, $books->to, $books->companiesOf($change->entity));

        if ($rate !== null) {
            return [$had, null, $rate];
        }

        $says = [
            'Its books are in '.$kept.' and these amounts are in '.$change->currency.'. No exchange rate between the two is stated or on file, so they are not set against each other.',
            'دفاترها بعملة '.$kept.' وهذه المبالغ بعملة '.$change->currency.'. ولا يوجد سعر صرف مذكور أو محفوظ بينهما، فلا تُقارن.',
        ];
        $change->lacks('exchange_rate', $says);

        return [null, SimulatedBasis::unavailable(Unavailable::MISSING_EXCHANGE_RATE, ...$says), null];
    }

    /**
     * What approved rules take from a profit and what they leave, at each end of what it may be.
     *
     * @return array{tax: SupposedAmount, left: SupposedAmount, trace: list<array<string, mixed>>}
     */
    private function charged(
        ScenarioRun $run,
        ?LegalEntity $payer,
        Supposition $shape,
        int $place,
        SupposedAmount $profit,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): array {
        /** @var array<string, array{tax: SupposedAmount, trace: list<array<string, mixed>>}> $asked */
        $asked = [];
        $on = function (BigDecimal $amount) use (&$asked, $run, $payer, $shape, $place, $profit, $from, $to): SupposedAmount {
            $key = (string) $amount;

            if (! isset($asked[$key])) {
                $worked = $this->profitTax->chargedTo($run, $payer, $shape, $place, SimulatedBasis::estimated(Money::of($amount, (string) $profit->currency)), $from, $to);
                $asked[$key] = ['tax' => SupposedAmount::read($worked['tax']), 'trace' => $worked['trace']];
            }

            return $asked[$key]['tax'];
        };

        $tax = $profit->eachEnd($on);
        $left = $profit->eachEnd(static fn (BigDecimal $amount): SupposedAmount => SupposedAmount::of($amount, (string) $profit->currency)->minus($on($amount)));
        $trace = $asked === [] ? [] : $asked[array_key_last($asked)]['trace'];

        return ['tax' => $tax, 'left' => $left, 'trace' => count($asked) < 2 ? $trace : array_map(
            // The working is of one end of the profit, and would pass for the working of all of it.
            static fn (array $line): array => [...$line, 'base' => null, 'amount' => null],
            $trace,
        )];
    }

    /** What a rule that asks about turnover is told of the business as the scenario leaves it. */
    private static function selling(?SupposedAmount $sales): Supposition
    {
        if ($sales === null || ! $sales->isKnown()) {
            return new Supposition;
        }

        $amount = Supposition::money((string) $sales->low, (string) $sales->currency);

        return new Supposition(named: [SuppositionName::TURNOVER => $amount], figures: [DerivedFigure::TURNOVER => $amount]);
    }

    /** @param  array<string, mixed>  $part */
    private function paid(SupposedChange $change, array $part): SupposedAmount
    {
        $rate = $part['rate'];
        $amount = $change->paidOut ?? SupposedAmount::of(0, $change->currency);

        return $rate instanceof StatedRate ? $rate->convert($amount) : $amount;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function aYearFrom(CarbonImmutable $day): array
    {
        return [$day, $day->addYearNoOverflow()->subDay()];
    }

    private static function notSetAgainstBooks(): Metric
    {
        return SimulatedBasis::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'There are no books to set this against, so what it changes is not known.',
            'لا توجد دفاتر يُقارن بها هذا، فلا يُعرف ما يغيّره.',
        );
    }

    /**
     * @param  list<array{key: string, label: string, label_ar: string, amount: SupposedAmount, adds: bool}>  $lines
     * @return list<array<string, mixed>>
     */
    private static function knownOnly(array $lines): array
    {
        return array_values(array_map(
            static fn (array $line): array => [...$line, 'paid' => ScenarioCosts::YEARLY, 'stated_by' => null],
            array_filter($lines, static fn (array $line): bool => $line['amount']->isKnown() && ! $line['amount']->isNought()),
        ));
    }

    /** @return array{before: SupposedAmount|null, after: SupposedAmount|null, change: SupposedAmount|null} */
    private static function line(?SupposedAmount $before = null, ?SupposedAmount $after = null, ?SupposedAmount $change = null): array
    {
        return ['before' => $before, 'after' => $after, 'change' => $change];
    }

    /** @return array<string, mixed> */
    private static function part(string $whose, ?LegalEntity $entity, ?int $place, string $currency): array
    {
        return [
            'whose' => $whose,
            'entity' => $entity,
            'place' => $place,
            'currency' => $currency,
            'why' => null,
            'lines' => ['sales' => self::line(), 'profit' => self::line()],
            'made_of' => [],
            'later' => null,
            'taxed_in' => null,
            'rates' => [],
            'rate' => null,
            'rules' => [],
            'notes' => [],
        ];
    }

    /**
     * One part as a client draws it.
     *
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private static function shown(array $part): array
    {
        $figure = static fn (?SupposedAmount $amount): ?Metric => $amount?->metric();
        $lines = [];

        foreach (count($part['lines']) === count(self::LINES) ? self::LINES : [] as $key => [$en, $ar]) {
            $lines[] = ['key' => $key, 'label' => $en, 'label_ar' => $ar, ...array_map($figure, $part['lines'][$key])];
        }

        return [
            'whose' => $part['whose'],
            'legal_entity_id' => $part['entity'] === null ? null : (int) $part['entity']->id,
            'name' => $part['entity'] === null ? null : (string) $part['entity']->name,
            'name_ar' => $part['entity'] === null ? null : (string) ($part['entity']->name_ar ?? $part['entity']->name),
            'jurisdiction_id' => $part['place'],
            'companies' => $part['companies'] ?? null,
            'currency' => $part['currency'],
            'why' => $part['why'],
            'lines' => $lines,
            'made_of' => array_map(static fn (array $line): array => [...$line, 'amount' => $line['amount']->metric()], $part['made_of']),
            'later' => $part['later'] === null ? null : array_map($figure, $part['later']),
            'taxed_in' => $part['taxed_in'],
            'rates' => $part['rates'],
            'rules' => $part['rules'],
            'notes' => $part['notes'],
        ];
    }
}
