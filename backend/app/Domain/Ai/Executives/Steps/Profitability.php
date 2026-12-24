<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Ai\Executives\TaxOnProfit;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\WhatIf\SimulationEngine;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Models\LegalExecutiveStep;

/**
 * The business analyst: what the period earned, and what the law leaves of it.
 *
 * The six figures are the finance page's own, taken from the one baseline everything else starts from.
 * The tax on them is worked out and stays beside them: a profit in the books is before it.
 */
final readonly class Profitability implements ExecutiveStep
{
    public function __construct(private OnBehalfOf $behalf, private CompanyContext $companies, private TaxOnProfit $tax) {}

    public function key(): string
    {
        return 'profitability';
    }

    public function role(): string
    {
        return ExecutiveRoles::BUSINESS_ANALYST;
    }

    public function task(): string
    {
        return 'overview';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW];
    }

    public function opens(): array
    {
        return [
            Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE,
        ];
    }

    public function take(StepAt $at): StepTold
    {
        if ($at->readsOwnBooks()) {
            return $this->ofOwnBooks($at, new StepTold('own_books', MetricRegistry::version()));
        }

        $told = new StepTold('finance_baseline', MetricRegistry::version());

        foreach ($at->books as $book) {
            $id = (int) $book->id;
            $currency = strtoupper((string) $book->currency_code);
            $read = $this->behalf->company($at->by, $id, function () use ($at, $currency): array {
                $engine = app(SimulationEngine::class);
                [$charged, $rules] = $this->tax->charged($at->entity, $at->from(), $at->to(), $at->by);
                $baseline = $engine->baseline(MetricContext::from($this->companies, DateRange::of($at->from(), $at->to()), $currency, false));

                return [
                    ...$engine->under($baseline, [], static fn (): array => ['tax' => self::inTheSameMoney($charged, $currency), 'trace' => []]),
                    'charged' => $charged,
                    'rules' => $rules,
                ];
            });

            if ($read === null) {
                $told->doubt('books_not_read');

                continue;
            }

            foreach ($read['baseline'] as $key => $measured) {
                $told->figure($key, $measured, LegalExecutiveStep::MEASURED, $id);
            }

            $told->restsOn($read['rules']);
            $told->figure('tax_on_profit', $read['charged'], LegalExecutiveStep::ESTIMATED, $id, [], 'tax_rules', StepTold::ofRules($read['rules']));
            $told->figure('profit_after_tax', $read['statutory_tax']['net_profit_after_tax']['baseline'], LegalExecutiveStep::ESTIMATED, $id);
            $this->judged($told, $read['baseline']['net_profit'], $id);
        }

        return $at->books->isEmpty() ? $told->withoutBooks($at) : $told;
    }

    /**
     * The same for an entity that is not on Odoo, from the entries of its own books. They say income and
     * expenses and nothing finer, so what an article cost and what is left of a sale is not asked of them.
     */
    private function ofOwnBooks(StepAt $at, StepTold $told): StepTold
    {
        $read = OwnBooks::over($at->entity, $at->from(), $at->to());

        if ($read === null) {
            return $told->withoutBooks($at);
        }

        $mayRead = static fn (string $permission, Metric $figure): Metric => $at->by->hasPermission($permission)
            ? $figure : Metric::unavailable(Unavailable::NOT_PERMITTED, null, ['permission' => $permission]);
        // An account somebody closed is in every total it is part of, and the step is kept for later readers.
        $closed = static fn (array $types): ?Metric => AccountsClosed::whyNotTo($at->by, $at->entity, $at->from(), $at->to(), $types);
        $profit = $mayRead(Permissions::FINANCE_VIEW_PROFIT, $closed(['income', 'expense']) ?? $read->profit());

        if ($closed(['income', 'expense']) === null && AccountsClosed::areUsed($at->entity, $at->from(), $at->to(), ['income', 'expense'])) {
            $told->permissions[] = Permissions::BOOKS_VIEW_SENSITIVE;
        }

        $currency = $profit->money()?->currency;
        [$charged, $rules] = $this->tax->charged($at->entity, $at->from(), $at->to(), $at->by);
        $tax = $currency === null ? $charged : self::inTheSameMoney($charged, $currency);
        $left = match (true) {
            ! $profit->isAvailable() => $profit,
            $tax->money() === null => $tax,
            default => Metric::estimated($profit->money()->minus($tax->money()), $read->saidOfThem('en'), $read->meta(), $read->saidOfThem('ar')),
        };

        if (! $read->hasSomethingInEveryMonth()) {
            $told->found('own_books_gaps', ['count' => count($read->without)], StepTold::UNKNOWN)->doubt('own_books_gaps');
        } elseif (! $read->isApproved()) {
            $told->found('own_books_not_approved', [], StepTold::UNKNOWN)->doubt('own_books_not_approved');
        }

        $told->figure('own_income', $closed(['income']) ?? $read->turnover(), LegalExecutiveStep::MEASURED);
        $told->figure('net_profit', $profit, LegalExecutiveStep::MEASURED);
        $told->restsOn($rules);
        $told->figure('tax_on_profit', $charged, LegalExecutiveStep::ESTIMATED, null, [], 'tax_rules', StepTold::ofRules($rules));
        $told->figure('profit_after_tax', $left, LegalExecutiveStep::ESTIMATED);
        $this->judged($told, $profit, null);

        return $told;
    }

    /** A law may work its tax out in other money than the books are kept in. One is not taken from the other. */
    private static function inTheSameMoney(Metric $tax, string $currency): Metric
    {
        $charged = $tax->isAvailable() ? $tax->money() : null;

        return $charged === null || $charged->currency === $currency ? $tax : Metric::unavailable(
            Unavailable::MISSING_EXCHANGE_RATE,
            'The tax is worked out in '.$charged->currency.' and the books are kept in '.$currency.'. One is not taken from the other on an unstated rate.',
            [],
            'تُحتسب الضريبة بعملة '.$charged->currency.' وتُمسك الدفاتر بعملة '.$currency.'. ولا تُطرح إحداهما من الأخرى بسعر صرف غير مذكور.',
        );
    }

    private function judged(StepTold $told, Metric $profit, ?int $book): void
    {
        if (! $profit->isAvailable()) {
            $told->doubt('figure:net_profit', ['figure' => 'net_profit']);
        } elseif ($profit->money()?->isNegative() === true) {
            $told->found('loss', [], StepTold::PLAIN, null, $book);
        }
    }
}
