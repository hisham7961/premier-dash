<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Operations\PaidAgain;
use App\Domain\Enterprise\Operations\Rented;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Costs that come again: what renews and when, what it cost last, how much of it is used and who connected it, beside what the books show. */
final readonly class RecurringView implements View
{
    use OfWork;

    public const KEY = 'excellence.recurring';

    /** Renewals this many days ahead stand on their own, while there is time to say no. */
    private const AHEAD = 60;

    public function __construct(private PaidAgain $paid, private EntityClock $clock) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('recurring.title'), self::say('recurring.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.11'], ['case_events', 'resources', 'cost_lines']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = array_map($this->clock->today(...), $companies);
        $rented = $ask->has(P::ENTERPRISE_VIEW_TECHNOLOGY) ? Rented::of($ask->companies) : [];
        $books = [];

        if ($ask->has(P::FINANCE_VIEW_EXPENSES)) {
            foreach ($companies as $id => $company) {
                $books[$id] = $this->paid->inTheBooks($company, $today[$id]);
            }
        }

        $gaps = array_values(array_map(static fn (int $id): mixed => self::say('gaps.books', ['company' => self::whose($companies[$id])]), array_keys(array_filter($books, static fn (array $one): bool => $one['missing'] !== null))));
        count($rented) > Rented::MOST && $gaps[] = self::say('gaps.too_many', ['n' => Rented::MOST]);

        return Building::for($ask)
            ->block('renewals', self::say('blocks.renewals'), static fn (): Block => self::renewals($ask, $rented, $today) ?? self::nothing('renewals'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('rented', self::say('blocks.rented'), static fn (): Block => self::rented($ask, $rented) ?? self::nothing('rented'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('by_service', self::say('blocks.by_service'), static fn (): Block => self::byService($ask, reset($today)) ?? self::nothing('by_service'), P::ENTERPRISE_VIEW_TECHNOLOGY)
            ->block('in_the_books', self::say('blocks.in_the_books'), static fn (): Block => self::inTheBooks($ask, $books) ?? self::nothing('in_the_books'), P::FINANCE_VIEW_EXPENSES)
            ->answer(self::coverage($ask, ['resources', 'cost_lines']), [...$gaps, ...self::toolsUntold($ask)], self::say('recurring.method'));
    }

    /** @param  array<int, CarbonImmutable>  $today */
    private static function renewals(Ask $ask, array $rented, array $today): ?Table
    {
        $soon = [];

        foreach ($rented as $one) {
            $on = $one['renews'] ?? $one['ends'];
            $left = $on === null ? null : (int) $today[$one['company']]->startOfDay()->diffInDays(CarbonImmutable::parse($on, $today[$one['company']]->timezone), false);
            $left !== null && $left >= 0 && $left <= self::AHEAD && $soon[] = [...self::one($ask, $one, 'renews-'), 'on' => $on, 'left' => $left];
        }

        usort($soon, static fn (array $one, array $other): int => $one['on'] <=> $other['on']);

        return self::whole('renewals', [self::column('what', isMain: true), self::ofWhom($ask), self::column('renews', Column::DAY, true), self::figures('price', true), self::figures('used'), self::column('connected_by')],
            array_map(static fn (array $one): array => ['tone' => $one['left'] <= 14 ? Block::WATCH : null, ...array_diff_key($one, ['on' => 1, 'left' => 1, 'tone' => 1])], $soon), self::say('recurring.renewals_says', ['n' => self::AHEAD]));
    }

    private static function rented(Ask $ask, array $rented): ?Table
    {
        return $rented === [] ? null : self::table($ask, 'rented', [self::column('what', isMain: true), self::ofWhom($ask), self::column('kind'), self::figures('price', true), self::figures('used', true), self::figures('unused'), self::column('renews', Column::DAY), self::column('told_by'), self::column('connected_by')],
            array_map(static fn (array $one): array => self::one($ask, $one, 'rented-'), array_slice($rented, 0, Rented::MOST)), self::say('recurring.rented_says'));
    }

    private static function one(Ask $ask, array $one, string $key): array
    {
        $company = self::companies($ask)[$one['company']];

        return self::row($key.$one['id'], [
            'what' => self::plain($one['name']), 'company' => self::whose($company), 'kind' => self::say('kinds.'.$one['kind']), 'price' => Rented::price($one), 'used' => $one['capacity']->share, 'unused' => Rented::unused($one),
            'renews' => $one['renews'] ?? $one['ends'], 'told_by' => self::plain($one['from']), 'connected_by' => $one['by'] === null ? null : self::plain($one['by']),
        ]);
    }

    private static function byService(Ask $ask, CarbonImmutable $today): ?Table
    {
        $companies = self::companies($ask);
        $reaches = app(SaysHowFarItIsRead::class)->of($ask->companies, 'cost_lines');
        $rows = array_map(static function (object $one) use ($companies, $reaches, $today): array {
            [$now, $before] = [self::money($one->now, $one->currency), self::money($one->before, $one->currency)];
            $sources = json_decode($one->sources, true);
            [$isWhole, $wasWhole] = [PaidAgain::isWhole($reaches, $sources, $today->startOfMonth()->subMonth()), PaidAgain::isWhole($reaches, $sources, $today->startOfMonth()->subMonths(2))];
            $part = static fn (Metric $of): Metric => Metric::estimated($of->money(), 'Not every day of this month was read.', [], 'لم تُقرأ كل أيام هذا الشهر.');
            $grew = match (true) {
                ! $isWhole || ! $wasWhole => Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Not every day of both months was read, so they are not compared.', 'لم تُقرأ كل أيام الشهرين، فلا يُقارن بينهما.'),
                bccomp((string) $one->before, '0', 6) <= 0 => Metric::unavailable(Unavailable::NEW_ACTIVITY),
                default => Metric::ok(BigRational::of($one->now)->minus($one->before)->multipliedBy(100)->dividedBy($one->before)->toScale(1, RoundingMode::HalfUp), ['unit' => 'percent']),
            };

            return self::row($one->legal_entity_id.'|'.$one->service.'|'.trim($one->currency), [
                'service' => self::plain($one->service), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'last_month' => ! $isWhole ? $part($now) : ($one->is_estimate ? Metric::estimated($now->money(), 'The service still counts this month.', [], 'ما زالت الخدمة تحسب هذا الشهر.') : $now), 'month_before' => $wasWhole ? $before : $part($before), 'grew' => $grew,
            ]);
        }, PaidAgain::byService($ask->companies, $today));

        return self::whole('by_service', [self::column('service', isMain: true), self::ofWhom($ask), self::figures('last_month', true), self::figures('month_before'), self::figures('grew', true)], $rows, self::say('recurring.by_service_says'));
    }

    /** @param  array<int, array{series: list<array<string, mixed>>, missing: ?Metric}>  $books */
    private static function inTheBooks(Ask $ask, array $books): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($books as $id => $its) {
            foreach ($its['series'] as $at => $one) {
                $rows[] = self::row("books-{$id}-{$at}", [
                    'what' => self::plain($one['name'] ?? $one['account']), 'company' => self::whose($companies[$id]), 'account' => self::plain($one['account']), 'rhythm' => self::say('as_told', ['what' => $one['rhythm']]), 'times' => self::count($one['times']),
                    'usual_amount' => Metric::ok($one['amount']), 'last_amount' => Metric::ok($one['latest']), 'last' => $one['last'], 'due' => self::count($one['due']),
                ], tone: $one['varies'] ? Block::WATCH : null);
            }
        }

        return $rows === [] ? null : self::table($ask, 'in_the_books', [self::column('what', isMain: true), self::ofWhom($ask), self::column('account'), self::column('rhythm'), self::figures('times'), self::figures('usual_amount', true), self::figures('last_amount', true), self::column('last', Column::DAY), self::figures('due')], $rows, self::say('recurring.books_says'));
    }
}
