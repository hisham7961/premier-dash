<?php

declare(strict_types=1);

/*
 * People who may do part of it: who reads the figures and holds none of the permissions for journals,
 * who sells and sees little else, and who runs the platform and is no owner. Files one of them asked
 * for, in every state a file can be in, and a target and a budget of each of the two companies.
 */

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\ReportExport;
use App\Models\User;

return static function (LegalDemoWorld $world): void {
    $world->afterwards[] = static function () use ($world): void {
        /** @var list<Company> $companies */
        $companies = Company::query()->orderBy('id')->limit(2)->get()->all();
        $today = now('Asia/Kuwait');

        // ── What each of the two companies set out to do ────────────────────────────────────
        foreach ([[$companies[0], '185000', '96000'], [$companies[1], '420000', '150000']] as [$company, $sales, $costs]) {
            foreach (['month' => $today->copy()->startOfMonth(), 'year' => $today->copy()->startOfYear()] as $span => $from) {
                $world->call($world->owner, 'POST', '/targets', [
                    'company_id' => $company->id, 'metric' => 'net_invoiced_sales', 'period_type' => $span, 'period_start' => $from->toDateString(),
                    'target_amount' => $span === 'month' ? $sales : bcmul($sales, '11'), 'currency_code' => $company->currency_code,
                ]);
            }
            $world->call($world->owner, 'POST', '/budgets/plans', [
                'company_id' => $company->id, 'name' => 'Operating expenses '.$today->year, 'measure' => 'operating_expenses', 'scope' => 'company', 'member_key' => (string) $company->id,
                'fiscal_year' => $today->year, 'cadence' => 'monthly', 'amount' => $costs, 'currency_code' => $company->currency_code, 'alert_at_percent' => 85,
            ]);
        }

        // ── Who may do part of it ───────────────────────────────────────────────────────────
        $analyst = $world->person('Example Analyst', 'analyst@example.test', [
            Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_ORDER_DETAIL, Permissions::SALES_VIEW_CUSTOMERS, Permissions::PRODUCTS_VIEW,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
            // Reads entries line by line, but for tax, stock and the accounts kept apart.
            Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
            Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED,
        ]);
        $few = $world->person('Example Sales Assistant', 'sales.assistant@example.test', [Permissions::SALES_VIEW]);
        $few->companies()->sync([$companies[0]->id]);
        $runs = $world->person('Example Administrator', 'platform.administrator@example.test', array_values(array_filter(
            array_keys(Permissions::catalogue()), static fn (string $one): bool => str_starts_with($one, 'admin.'),
        )));

        // ── Files, of the second company: a policy of `g1.php` holds those of the first ───────────────────────────────────────────────────────────────────────────
        $asked = static fn (User $by, string $report, string $format, string $mode): int => (int) $world->call($by, 'POST', '/exports', [
            'report' => $report, 'format' => $format, 'range' => 'last_month', 'mode' => $mode, 'companies' => $companies[1]->id,
        ])['data']['id'];

        foreach ([$world->owner, $analyst] as $by) {
            $asked($by, 'sales_by_product', 'xlsx', 'sync');
            $asked($by, 'invoices', 'csv', 'async');
            // There is no worker behind a demonstration: what one would have written down is written here.
            ReportExport::query()->whereKey($asked($by, 'sales_over_time', 'pdf', 'async'))->update([
                'status' => ReportExport::RUNNING, 'attempts' => 1, 'started_at' => now()->subSeconds(40), 'progress_rows' => 1200,
            ]);
            ReportExport::query()->whereKey($asked($by, 'receivables_ageing', 'xlsx', 'async'))->update([
                'status' => ReportExport::FAILED, 'attempts' => 3, 'started_at' => now()->subMinutes(9), 'completed_at' => now()->subMinutes(4), 'error' => 'The file took longer than it may.',
            ]);
        }

        $world->tokens += ['analyst' => $world->token($analyst), 'few' => $world->token($few), 'administrator' => $world->token($runs)];
    };
};
