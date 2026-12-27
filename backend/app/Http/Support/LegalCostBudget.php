<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\BudgetSubject;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\CashFlow\DatedPayments;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\LegalPayment;
use App\Domain\Intelligence\CashFlow\LegalPaymentSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Domain\Money\Money;
use App\Models\Budget;
use App\Models\BudgetPlan;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * A year's budget for legal and compliance costs, with what was spent of it and what is still expected.
 *
 * What was spent is what the books say of the accounts an owner gave to that kind of expense. What is
 * expected stands on the legal register with the day it falls due, as the cash statement reads it. The
 * two are not added: the bill for an agreed cost may be in the books already, and nothing ties them.
 */
final readonly class LegalCostBudget
{
    private const MEASURE = 'operating_expenses';

    private const KIND = ExpenseCategory::LEGAL_AND_COMPLIANCE;

    public function __construct(
        private BudgetProgress $progress,
        private LegalPaymentSource $register,
        private DatedPayments $payments,
        private CompanyContext $companies,
        private ReadableBooks $books,
    ) {}

    /** @return array<string, mixed> */
    public function of(LegalEntity $entity, int $year, User $reader): array
    {
        $companies = $this->books->companies($entity);
        $outOfReach = count(EntityBooks::verifiedCompanies($entity)) - $companies->count();
        $kind = ExpenseCategory::catalogue()[self::KIND];

        return $this->books->opened($companies->modelKeys(), fn (): array => [
            'year' => $year,
            // What a budget of this kind is set on, for whoever sets one.
            'subject' => [
                'measure' => self::MEASURE,
                'scope' => BudgetScope::EXPENSE_CATEGORY,
                'member_key' => self::KIND,
                ...array_intersect_key($kind, array_flip(['label', 'label_ar', 'description', 'description_ar'])),
            ],
            'books' => $companies->map(fn (Company $company): array => $this->ofOne($company, $year, $reader))->values()->all(),
            'expected' => $companies->isEmpty() ? null : $this->expected($entity, $companies->first(), $year, $reader),
            'note' => match (true) {
                $outOfReach > 0 => self::words('out_of_reach', $outOfReach),
                $companies->isEmpty() => self::words('no_books'),
                default => null,
            },
        ]);
    }

    /** @return array<string, mixed> */
    private function ofOne(Company $company, int $year, User $reader): array
    {
        $id = (int) $company->id;
        $subject = BudgetSubject::of($id, self::MEASURE, BudgetScope::EXPENSE_CATEGORY, self::KIND);
        $context = $this->context($year, (string) $company->currency_code)->withCompanies([$id]);
        $about = ['company_id' => $id, 'measure' => self::MEASURE, 'scope' => $subject->scope, 'member_key' => $subject->memberKey];

        $budgets = Budget::query()->where($about)->whereYear('period_start', $year)->orderBy('period_start')
            ->limit(BudgetProgress::MAX_BUDGETS)->get()->all();
        $groups = $this->progress->measure($budgets, $context, $reader)['groups'];
        $plans = BudgetPlan::query()->where($about)->where('fiscal_year', $year)->get()->keyBy('id');

        return [
            'company' => ['id' => $id, 'name' => $company->displayName()],
            'currency' => $context->reportingCurrency,
            'has_accounts' => ExpenseClassification::hasAccounts($id, self::KIND),
            'budgets' => array_map(static fn (array $group): array => [...$group, 'set' => self::setAs($group, $plans)], BesideItsVersion::of($groups)),
            // Said without a budget as well, so that the first one is not set in the dark.
            'spent' => $groups[0]['year']['actual_to_date'] ?? $this->progress->toDate($subject, $year, $context, $reader),
        ];
    }

    /**
     * What is still to be paid in the year according to the legal register, once for the whole company:
     * nothing on it says which of its books will pay.
     *
     * @return array<string, mixed>|null null for a year that is over
     */
    private function expected(LegalEntity $entity, Company $book, int $year, User $reader): ?array
    {
        $today = BusinessTime::today();
        $first = CarbonImmutable::create($year, 1, 1, 0, 0, 0, BusinessTime::zone())->max($today);
        $last = CarbonImmutable::create($year, 12, 31, 0, 0, 0, BusinessTime::zone());
        $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity)) ?? strtoupper((string) $book->currency_code);

        if ($last->lessThan($today)) {
            return null;
        }

        $said = ['from' => $first->toDateString(), 'to' => $last->toDateString(), 'count' => null, 'left_out' => []];

        if (! $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE)) {
            return [...$said, 'amount' => Metric::missing(Unavailable::NOT_PERMITTED, ...self::words('withheld'))];
        }

        $context = $this->context($year, $currency);
        $now = Horizon::of($today, 1, Grain::DAY);
        $sum = Money::zero($currency);
        $count = 0;
        $refused = null;
        $leftOut = [];

        // Everything due by the year's last day is asked for, and what fell due before today is told apart here.
        foreach ($this->register->agreed($context, Horizon::of($last, 1, Grain::DAY)) as $cost) {
            if ($cost->on === null || $cost->on < $today->toDateString()) {
                $why = $cost->on === null ? LegalPayment::NO_DAY_KNOWN : LegalPayment::PAYMENT_NOT_RECORDED;
                $leftOut[$why] = ($leftOut[$why] ?? 0) + 1;

                continue;
            }

            // Due before the year asked about begins, so it is of the year before.
            if ($cost->on < $said['from']) {
                continue;
            }

            $money = $this->payments->counted($cost->amount, $context, $cost->companyId, $now);
            $count++;

            if ($money instanceof Money) {
                $sum = $sum->plus($money);
            } else {
                $refused ??= $money;
            }
        }

        return [
            ...$said,
            'amount' => match (true) {
                $refused !== null => Metric::missingAs($refused),
                $count === 0 => Metric::missing(Unavailable::NO_ACTIVITY, ...self::words('nothing')),
                default => Metric::estimated($sum, self::words('basis')['en'], basisAr: self::words('basis')['ar']),
            },
            'count' => $count,
            'left_out' => array_map(
                static fn (string $why, int $how): array => ['code' => $why, 'count' => $how, ...self::words($why, $how)],
                array_keys($leftOut),
                array_values($leftOut),
            ),
        ];
    }

    private function context(int $year, string $currency): MetricContext
    {
        return MetricContext::from($this->companies, DateRange::of($year.'-01-01', $year.'-12-31'), $currency);
    }

    /**
     * What somebody wrote down, and where it is changed: one amount for the year, or a plan that wrote
     * its months. Null for months set one by one, which have no amount of their own for the year, and for what
     * was approved in a version: that is changed by another version, and beside each month stands which it is.
     *
     * @param  array<string, mixed>  $group  as the engine measures it
     * @param  Collection<int, BudgetPlan>  $plans
     * @return array<string, mixed>|null
     */
    private static function setAs(array $group, Collection $plans): ?array
    {
        if (array_filter(array_column($group['periods'], 'budget_version_id')) !== []) {
            return null;
        }

        [$first] = $group['periods'];
        $plan = $plans->get($first['budget_plan_id']);

        if ($plan === null && ($group['subject']['period_type'] !== 'year' || $first['set_in'] === null)) {
            return null;
        }

        $currency = $plan === null ? $first['set_in']['currency'] : (string) $plan->currency_code;

        return [
            'via' => $plan === null ? 'budget' : 'plan',
            'id' => $plan === null ? $first['id'] : (int) $plan->id,
            'cadence' => $plan?->cadence,
            'amount' => WrittenAmount::of($plan === null ? $first['set_in']['amount'] : (string) $plan->amount, $currency),
            'currency' => $currency,
            'alert_at_percent' => $plan === null ? $first['alert_at_percent'] : (int) $plan->alert_at_percent,
            'note' => $plan === null ? $first['note'] : $plan->note,
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function words(string $key, int $count = 1): array
    {
        $say = static fn (string $locale): string => trans_choice('legal.cost_budget.'.$key, $count, ['count' => $count], $locale);

        return ['en' => $say('en'), 'ar' => $say('ar')];
    }
}
