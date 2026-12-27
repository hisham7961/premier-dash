<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Subscriptions;
use App\Domain\Enterprise\Technology\Used;
use App\Domain\Enterprise\Technology\UsedOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Cohorts;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Technology\Recurring;
use App\Domain\Intelligence\Technology\Subscribed;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Who stays: those who began in one month and how many of them, and how much of what they paid, is still there month by month. */
final class StayingView implements OffersItsOwn, View
{
    use OfTechnology;

    private const int MONTHS = 12;

    /** With fewer at the beginning one person more or less moves a share by more than three of a hundred. */
    private const int FEW = 30;

    private const int RENEWS_WITHIN = 90;

    public function __construct(private readonly SubscribedFigures $subscribed) {}

    public function definition(): ViewDefinition
    {
        return self::defined('staying', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.02', 'S10.1.2'], ['subscriptions', 'usage_days']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('cohorts', self::say('blocks.cohorts'), fn (): ?array => $this->cohorts($ask, $companies))
            ->block('use_moved', self::say('blocks.use_moved'), fn (): ?Table => $this->useMoved($ask, $companies))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'subscriptions'))
            ->answer(self::coverage($ask, ['subscriptions', 'usage_days']), method: self::say('staying.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('staying', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $told = $this->subscribed->figures($company, $ask->days, $currency, self::project($ask));
            $moved = $this->subscribed->moved($company, $ask->days, $currency, self::project($ask));
            $before = $moved === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : $this->subscribed->whyNotBefore($company, $ask->days);
            $count = static fn (string $one): Metric => $before ?? Metric::ok($moved->people[$one]);

            return ['at_first' => $count('opening'), 'lost' => $before ?? SubscribedFigures::between($moved->people['lost'], $moved->people['lost'] + $moved->unclear, $moved), 'paused' => $count('paused'), 'churn' => $told['churn'], 'kept' => $told['kept'], 'kept_with_more' => $told['kept_with_more']];
        }, $companies), good: ['kept', 'kept_with_more'], bad: ['lost', 'churn', 'paused']);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @return list<Cohorts>|null
     */
    private function cohorts(Ask $ask, array $companies): ?array
    {
        $company = $companies[array_key_first($companies)];
        $all = array_filter(Subscriptions::of((int) $company->id), static fn (Subscribed $one): bool => self::project($ask) === null || array_last($one->states)->project === self::project($ask));

        if (! $ask->isAboutOne() || $all === []) {
            return null;
        }

        $currency = $this->subscribed->currency($company, $ask->currency);
        $first = CarbonImmutable::parse($ask->days->endDate())->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $starts = array_map(fn (int $nth): CarbonImmutable => $this->subscribed->dawn($company, $first->addMonthsNoOverflow($nth)->toDateString()), range(0, self::MONTHS));
        // The month that runs ends now, and is told as it stands.
        $starts[self::MONTHS] = $starts[self::MONTHS]->min($this->subscribed->close($company, $ask->days->endDate()));
        $rows = array_values(array_filter(Recurring::together($all, $starts, $this->subscribed->ratesToday($company, $currency)), static fn (array $row): bool => $row['people'] > 0));

        if ($rows === []) {
            return null;
        }

        $of = fn (string $what): array => array_map(function (array $row) use ($what, $company): array {
            $whole = $what === 'stay' ? BigDecimal::of($row['people']) : $row['amount'];
            $of = static fn (BigDecimal|int $one): BigDecimal => BigDecimal::of($one)->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::HalfUp);
            $values = array_map(static fn (BigDecimal|int $one, int $after): Metric => Unit::on(match (true) {
                $whole->isZero() => Metric::unavailable(Unavailable::NO_ACTIVITY),
                $what === 'worth' => $row['unknown'] + $row['untold'][$after] > 0 ? Metric::unavailable(Unavailable::RECURRING_AMOUNT_NOT_RECORDED) : Metric::ok($of($one)),
                $row['unsure'][$after] > 0 => Metric::range($of($one), $of($one + $row['unsure'][$after]), (string) __('enterprise_tech.untold.no_longer_told', ['n' => $row['unsure'][$after]], 'en'), basisAr: (string) __('enterprise_tech.untold.no_longer_told', ['n' => $row['unsure'][$after]], 'ar')),
                default => Metric::ok($of($one)),
            }, Unit::PERCENT), $row[$what], array_keys($row[$what]));

            return ['began' => $row['began']->setTimezone($this->subscribed->zone($company))->toDateString(), 'number' => $row['people'], 'values' => array_pad($values, self::MONTHS, null)];
        }, $rows);
        $after = array_map(static fn (int $nth): string => (string) $nth, range(0, self::MONTHS - 1));

        return [new Cohorts('cohorts', self::say('blocks.cohorts'), 'month', $after, $of('stay'), self::say('staying.cohorts_how')), new Cohorts('cohorts_worth', self::say('blocks.cohorts_worth'), 'month', $after, $of('worth'), self::say('staying.worth_how'))];
    }

    /**
     * How many used each app or project now and in the days before. Fewer who use it is a sign and no loss.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function useMoved(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->active($ask, $id, $ask->days) ?? [] as $key => $now) {
                $before = $this->active($ask, $id, $ask->days->previous())[$key] ?? null;
                $share = $before === null || BigDecimal::of($before->value)->isZero() ? Metric::unavailable(Unavailable::BEFORE_COVERAGE)
                    : Metric::ok(BigDecimal::of($now->value)->minus($before->value)->multipliedBy(100)->dividedBy($before->value, 6, RoundingMode::HalfUp));
                $rows[] = self::row('use-'.$id.'-'.md5($key), ['company' => self::whose($company), 'project' => self::projectNamed($id, $now->project), 'platform' => $now->platform, 'active_people' => self::number((int) $now->value), 'before' => self::number($before === null ? null : (int) $before->value), 'moved' => Unit::on($share, Unit::PERCENT)],
                    tone: str_starts_with($share->decimal() ?? '', '-') ? Block::WATCH : null);
            }
        }

        return self::table($ask, 'use_moved', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('platform'), self::column('active_people', Column::FIGURE, true), self::column('before', Column::FIGURE), self::column('moved', Column::FIGURE)], $rows, self::say('staying.use_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            $moved = $this->subscribed->moved($company, $ask->days, $this->subscribed->currency($company, $ask->currency), self::project($ask));
            $due = $this->subscribed->renewals($company, self::RENEWS_WITHIN, self::project($ask));
            $states = array_count_values(array_map(static fn (array $one): string => array_last($one['one']->states)->state, $due));
            ($states['overdue'] ?? 0) > 0 && $said[] = ['said' => self::say('staying.look.renews_late', ['n' => $states['overdue'], 'days' => self::RENEWS_WITHIN, 'company' => self::whose($company)]), 'tone' => Block::WATCH, 'link' => self::page('recurring', $id)];
            $leaving = count(array_filter(Subscriptions::of($id), static fn (Subscribed $one): bool => array_last($one->states)->state === 'ending' && (self::project($ask) === null || array_last($one->states)->project === self::project($ask))));
            $leaving > 0 && $said[] = ['said' => self::say('recurring.look.ending', ['n' => $leaving, 'company' => self::whose($company)]), 'tone' => Block::WATCH, 'link' => null];

            foreach ($this->active($ask, $id, $ask->days) ?? [] as $key => $now) {
                $before = $this->active($ask, $id, $ask->days->previous())[$key] ?? null;
                // A tenth fewer, so that a quiet weekend is no warning.
                $before !== null && BigDecimal::of($now->value)->multipliedBy(10)->isLessThan(BigDecimal::of($before->value)->multipliedBy(9)) && $said[] = ['said' => self::say('staying.look.fewer', ['name' => self::projectNamed($id, $now->project), 'now' => (int) $now->value, 'before' => (int) $before->value]), 'tone' => Block::WATCH, 'link' => null];
            }

            $moved !== null && $moved->people['opening'] > 0 && $moved->people['opening'] < self::FEW && $said[] = ['said' => self::say('staying.look.few', ['n' => $moved->people['opening'], 'company' => self::whose($company)]), 'tone' => Block::UNKNOWN, 'link' => null];
            $unclear = $moved === null ? 0 : max($moved->unclear, $moved->counts['unclear']);
            $unclear > 0 && $said[] = ['said' => self::say('untold.no_longer_told', ['n' => $unclear]), 'tone' => Block::UNKNOWN, 'link' => null];
            $moved !== null && $moved->unknown['inferred'] > 0 && $said[] = ['said' => self::say('untold.from_dates', ['n' => $moved->unknown['inferred']]), 'tone' => Block::UNKNOWN, 'link' => null];
        }

        return self::sentences('look_at', $said);
    }

    /** @return array<string, UsedOf>|null by who counts what */
    private function active(Ask $ask, int $company, DateRange $days): ?array
    {
        $found = [];

        foreach (Used::of($company, $days) ?? [] as $one) {
            if ($one->measure === 'active_people' && (self::project($ask) === null || $one->project === self::project($ask))) {
                $found[$one->source.'|'.$one->project.'|'.$one->platform.'|'.$one->plan] = $one;
            }
        }

        return $found;
    }
}
