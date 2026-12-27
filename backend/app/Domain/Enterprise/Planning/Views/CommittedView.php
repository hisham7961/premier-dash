<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Planning\Commitment;
use App\Domain\Enterprise\Planning\Commitments;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** What a company is bound to already, by when it falls: orders, bills, rents, services, tax days and what the law costs. */
final class CommittedView implements View
{
    use OfPlans;

    public const KEY = 'treasury.committed';

    private const int DAYS = 180;

    private const array WHEN = ['late', 'this_month', 'next_month', 'later', 'no_day'];

    public function __construct(private readonly Commitments $commitments, private readonly EntityClock $clock) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('views.committed'), self::say('views.committed_about'), self::needs(), ['D11.03'], [], isOfDays: false, isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = array_map(fn (LegalEntity $one): string => $this->clock->today($one)->toDateString(), $companies);
        $all = array_merge(...array_values(array_map(fn (LegalEntity $one): array => $this->commitments->of($one, CarbonImmutable::parse($today[(int) $one->id])->addDays(self::DAYS)->toDateString()), $companies)));
        [$open, $hidden] = self::open($ask, $all);
        $counted = array_values(array_filter($open, static fn (Commitment $one): bool => ! $one->isToldTwice));
        $goesOut = array_values(array_filter($counted, static fn (Commitment $one): bool => ! $one->comesIn()));
        $comesIn = array_values(array_filter($counted, static fn (Commitment $one): bool => $one->comesIn()));

        return Building::for($ask)
            ->block('by_kind', self::say('blocks.by_kind'), static fn (): ?Table => self::byKind($goesOut, $companies, $today))
            ->block('commitments', self::say('blocks.commitments'), static fn (): ?Table => self::listed($ask, 'commitments', $goesOut, $companies, $today, self::say('views.commitments_say')))
            ->block('comes_in', self::say('blocks.comes_in'), static fn (): ?Table => self::listed($ask, 'comes_in', $comesIn, $companies, $today, self::say('views.comes_in_says')))
            ->block('to_know', self::say('blocks.to_know'), static fn () => self::toKnow($hidden, count($open) - count($counted)))
            ->answer(array_values(array_map(static fn (int $id, LegalEntity $one) => self::covered($one, array_any($all, static fn (Commitment $its): bool => $its->company === $id), 'views.nothing_bound'), array_keys($companies), $companies)),
                method: self::say('views.committed_method', ['n' => self::DAYS]), state: $counted === [] ? Answer::UNAVAILABLE : null);
    }

    /**
     * One line for each kind and currency, because currencies do not add up.
     *
     * @param  list<Commitment>  $some
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function byKind(array $some, array $companies, array $today): ?Table
    {
        $sums = [];

        foreach ($some as $one) {
            $when = self::when($one, $today[$one->company]);
            $at = implode('|', [$one->company, $one->kind, $one->amount->currency]);
            $sums[$at][$when] = ($sums[$at][$when] ?? Money::zero($one->amount->currency))->plus($one->amount);
        }

        uksort($sums, static fn (string $one, string $other): int => [explode('|', $one)[0], array_search(explode('|', $one)[1], Commitment::KINDS, true), $one] <=> [explode('|', $other)[0], array_search(explode('|', $other)[1], Commitment::KINDS, true), $other]);

        return $sums === [] ? null : new Table('by_kind', self::say('blocks.by_kind'), array_values(array_filter([self::column('kind', isMain: true), count($companies) === 1 ? null : self::column('company'), self::column('currency'), ...array_map(static fn (string $one): Column => new Column($one, self::say('when.'.$one), Column::FIGURE), self::WHEN)])),
            array_map(static function (string $at, array $its) use ($companies): array {
                [$company, $kind, $currency] = explode('|', $at);

                return ['key' => 'kind-'.$at, 'cells' => ['kind' => self::say('kinds.'.$kind), 'currency' => $currency] + (count($companies) === 1 ? [] : ['company' => self::whose($companies[(int) $company])])
                    + array_combine(self::WHEN, array_map(static fn (string $one): Metric => Metric::ok($its[$one] ?? Money::zero($currency)), self::WHEN)), 'link' => null, 'tone' => null];
            }, array_keys($sums), $sums), all: count($sums), says: self::say('views.by_kind_says'));
    }

    private static function when(Commitment $one, string $today): string
    {
        $month = CarbonImmutable::parse($today)->startOfMonth();

        return match (true) {
            $one->on === null => 'no_day',
            $one->isLate($today) => 'late',
            $one->on < $month->addMonth()->toDateString() => 'this_month',
            $one->on < $month->addMonths(2)->toDateString() => 'next_month',
            default => 'later',
        };
    }
}
