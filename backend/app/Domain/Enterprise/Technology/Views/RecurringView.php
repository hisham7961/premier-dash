<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\Billed;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Subscriptions;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Technology\Moved;
use App\Domain\Intelligence\Technology\Terms;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** What is subscribed by the month, how it moved, and beside it, never in it, what was billed, collected, credited and recognised. */
final class RecurringView implements OffersItsOwn, View
{
    use OfTechnology;

    /** How many months the course goes back. */
    private const int MONTHS = 12;

    private const array RENEWS_WITHIN = [30, 60, 90];

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly Billed $billed) {}

    public function definition(): ViewDefinition
    {
        return self::defined('recurring', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.01', 'S10.1.1'], ['subscriptions', 'bills', 'odoo:sales']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('movement', self::say('blocks.movement'), fn (): Steps|Table|null => $this->movement($ask, $companies))
            ->block('months', self::say('blocks.months'), fn (): ?Course => $this->months($ask, $companies))
            ->block('by_project', self::say('blocks.by_project'), fn (): ?Table => $this->byProject($ask, $companies))
            ->block('renewals', self::say('blocks.renewals'), fn (): ?Table => $this->renewals($ask, $companies))
            ->block('apart', self::say('blocks.apart'), fn (): ?Table => $this->apart($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'subscriptions'))
            ->answer(self::coverage($ask, ['subscriptions', 'bills']), method: self::say('recurring.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        $of = fn (LegalEntity $company, DateRange $days): array => array_diff_key($this->subscribed->figures($company, $days, $this->subscribed->currency($company, $ask->currency), self::project($ask)), ['kept_with_more' => 0]);
        $figures = array_map(static fn (LegalEntity $one): array => $of($one, $ask->days), $companies);

        return self::glance('recurring', $companies, $figures, count($companies) === 1 && $ask->against !== null ? $of($companies[array_key_first($companies)], $ask->against) : [], ['monthly', 'yearly', 'subscribers', 'per_subscriber', 'kept'], ['churn']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function movement(Ask $ask, array $companies): Steps|Table|null
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $moved = $this->subscribed->moved($company, $ask->days, $currency, self::project($ask));

            if ($moved === null) {
                continue;
            }

            $why = $this->subscribed->whyNotBefore($company, $ask->days);
            $amount = fn ($one, int $priced): Metric => $this->subscribed->amount($one, $currency, $moved, $priced);
            $parts = array_values(array_filter([...Moved::UP, ...Moved::DOWN], static fn (string $one): bool => $moved->counts[$one] > 0 || in_array($one, ['new', 'more', 'less', 'lost'], true)));
            [$opening, $closing] = [$why ?? $amount($moved->opening, $moved->counts['opening']), $amount($moved->closing, $moved->counts['closing'])];
            $signed = static fn (string $one): Metric => $why ?? $amount(in_array($one, Moved::DOWN, true) ? $moved->amounts[$one]->negated() : $moved->amounts[$one], $moved->counts['closing'] + $moved->counts['opening']);

            if ($ask->isAboutOne()) {
                return new Steps('movement', self::say('blocks.movement'), self::say('movement.opening'), $opening,
                    array_map(static fn (string $one): array => ['key' => $one, 'title' => self::say('movement.'.$one), 'value' => $signed($one), 'share' => null, 'link' => null], $parts), self::say('movement.closing'), $closing, self::say('movement.how'));
            }

            $rows[] = self::row('company-'.$id, ['company' => self::whose($company), 'opening' => $opening, 'closing' => $closing] + array_combine($all = ['new', 'more', 'back', 'less', 'paused', 'lost'], array_map($signed, $all)), self::page('recurring', $id));
        }

        return self::table($ask->onPage(1), 'movement', [self::column('company', isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('movement.'.$one), Column::FIGURE, $one === 'closing'), ['opening', 'new', 'more', 'back', 'less', 'paused', 'lost', 'closing'])], $rows, self::say('movement.how'));
    }

    /**
     * The end of each month. A month before anything was told is not known and breaks the line.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function months(Ask $ask, array $companies): ?Course
    {
        $company = $companies[array_key_first($companies)];

        if (! $ask->isAboutOne() || Subscriptions::of((int) $company->id) === []) {
            return null;
        }

        $currency = $this->subscribed->currency($company, $ask->currency);
        $last = CarbonImmutable::parse($ask->days->endDate())->startOfMonth();
        $steps = array_map(static fn (int $back): string => $last->subMonthsNoOverflow($back)->toDateString(), range(self::MONTHS - 1, 0));
        $values = array_map(function (string $first) use ($ask, $company, $currency): Metric {
            $month = DateRange::of($first, min(CarbonImmutable::parse($first)->endOfMonth()->toDateString(), max($ask->days->endDate(), $first)));

            // What stood at the end of a month is known from its first told day on.
            return $this->subscribed->whyNotBefore($company, DateRange::of(CarbonImmutable::parse($month->endDate())->addDay()->toDateString(), CarbonImmutable::parse($month->endDate())->addDay()->toDateString()))
                ?? $this->subscribed->figures($company, $month, $currency, self::project($ask))['monthly'];
        }, $steps);

        return new Course('months', self::say('blocks.months'), 'month', $steps, [['key' => 'monthly', 'title' => self::say('columns.monthly'), 'values' => $values]], says: self::say('recurring.months_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function byProject(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $found = [];

            foreach (Subscriptions::of($id) as $one) {
                $found[array_last($one->states)->project ?? 0] = true;
            }

            if (array_keys($found) === [0] && self::project($ask) === null) {
                continue;
            }

            foreach (self::project($ask) === null ? array_keys(array_intersect_key(Projects::of($id)->names, $found)) : [self::project($ask)] as $project) {
                $figures = $this->subscribed->figures($company, $ask->days, $currency, $project);
                isset($found[$project]) && $rows[] = self::row("project-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project)] + $figures, self::page('recurring', $id, ['project' => $project]));
            }
        }

        return self::table($ask, 'by_project', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('monthly', Column::FIGURE, true), ...array_map(static fn (string $one): Column => self::column($one, Column::FIGURE), ['subscribers', 'subscriptions', 'per_subscriber', 'churn', 'kept', 'kept_with_more'])], $rows, self::say('recurring.by_project_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function renewals(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $due = $this->subscribed->renewals($company, max(self::RENEWS_WITHIN), self::project($ask));
            $rates = $this->subscribed->ratesToday($company, $currency);

            foreach ($due === [] ? [] : self::RENEWS_WITHIN as $within) {
                $until = CarbonImmutable::now('UTC')->addDays($within);
                $its = array_filter($due, static fn (array $one): bool => $one['at'] < $until);
                $amounts = array_map(static function (array $one) use ($rates): ?string {
                    /** @var Terms $terms */
                    $terms = array_last($one['one']->states);
                    $rate = $terms->currency === null ? null : ($rates[$terms->currency] ?? null);

                    return $terms->price === null || $rate === null ? null : (string) $terms->due($one['at'])?->multipliedBy($rate);
                }, $its);
                $known = array_filter($amounts, static fn (?string $one): bool => $one !== null);
                $sum = $known === [] && $its !== [] ? Metric::unavailable(Unavailable::RECURRING_AMOUNT_NOT_RECORDED) : self::money(array_reduce($known, static fn (string $all, string $one): string => bcadd($all, $one, 6), '0'), $currency);
                $missing = count($amounts) - count($known);
                $missing > 0 && $sum->isAvailable() && $sum = $sum->doubted((string) __('enterprise_tech.untold.without_a_price', ['n' => $missing], 'en'), (string) __('enterprise_tech.untold.without_a_price', ['n' => $missing], 'ar'));
                $rows[] = self::row("within-{$id}-{$within}", ['company' => self::whose($company), 'within' => self::say('recurring.within', ['n' => $within]), 'subscriptions' => Metric::ok(count($its)), 'due' => $sum,
                    'overdue' => Metric::ok(count(array_filter($its, static fn (array $one): bool => array_last($one['one']->states)->state === 'overdue')))]);
            }
        }

        return self::table($ask->onPage(1), 'renewals', [self::whoseColumn($ask), self::column('within', isMain: true), self::column('subscriptions', Column::FIGURE), self::column('due', Column::FIGURE, true), self::column('overdue', Column::FIGURE)], $rows, self::say('recurring.renewals_how'));
    }

    /**
     * Other words for money, each in a line of its own and none of them added.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function apart(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->billed->of($company, $ask->days) as $currency => $told) {
                foreach ($told as $word => $figure) {
                    $rows[] = self::row("{$word}-{$id}-{$currency}", ['company' => self::whose($company), 'word' => self::say('billed.'.$word), 'amount' => $figure, 'means' => self::say('billed.'.$word.'_means')]);
                }
            }

            if ($rows !== [] || Subscriptions::of($id) !== []) {
                $currency = $this->subscribed->currency($company, $ask->currency);
                $rows[] = self::row("recognised-{$id}", ['company' => self::whose($company), 'word' => self::say('billed.recognised'), 'amount' => self::figures($ask, $company, ['ledger_revenue'], $currency)['ledger_revenue'], 'means' => self::say('billed.recognised_means')]);
            }
        }

        return self::table($ask->onPage(1), 'apart', [self::whoseColumn($ask), self::column('word', isMain: true), self::column('amount', Column::FIGURE, true), self::column('means')], $rows, self::say('recurring.apart_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            $moved = $this->subscribed->moved($company, $ask->days, $this->subscribed->currency($company, $ask->currency), self::project($ask));
            $states = array_count_values(array_map(static fn ($one): string => $one->at(CarbonImmutable::now('UTC'))?->state ?? 'none', array_filter(Subscriptions::of($id), static fn ($one): bool => self::project($ask) === null || array_last($one->states)->project === self::project($ask))));

            foreach (['overdue' => Block::WATCH, 'ending' => Block::WATCH, 'unknown' => Block::UNKNOWN] as $state => $tone) {
                ($states[$state] ?? 0) > 0 && $said[] = ['said' => self::say('recurring.look.'.$state, ['n' => $states[$state], 'company' => self::whose($company)]), 'tone' => $tone, 'link' => $ask->isAboutOne() ? null : self::page('recurring', $id)];
            }

            foreach ($this->billed->twice($company, $ask->days) as $one) {
                $said[] = ['said' => self::say('recurring.look.billed_twice', ['one' => $one['numbers'][0], 'other' => $one['numbers'][1], 'amount' => self::inWords(self::money($one['amount'], $one['currency']))]), 'tone' => Block::ACT, 'link' => null];
            }

            $moved !== null && $moved->unknown['unturned'] > 0 && $said[] = ['said' => self::say('recurring.look.no_rate', ['n' => $moved->unknown['unturned']]), 'tone' => Block::UNKNOWN, 'link' => null];
        }

        return self::sentences('look_at', $said);
    }
}
