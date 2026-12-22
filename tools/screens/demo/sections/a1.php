<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\Company;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * Closing periods and filings for the demo world. The authority, its form, its taxonomy and every
 * reference number are invented.
 *
 * Written through the API by the people who would write them, on days counted back from today, so
 * that each period stands somewhere different: one still being worked on, one waiting to be signed,
 * one signed, and one signed and opened again.
 */
return static function (LegalDemoWorld $world): void {
    $today = BusinessTime::today();
    [$medical, $emirates] = Company::query()->orderBy('id')->get()->all();
    $trading = $world->entities['trading'];

    $at = static function (CarbonImmutable $moment, callable $do): mixed {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);

        try {
            return $do();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    };

    /** Somebody who has just typed their password. */
    $sure = static function (User $who): User {
        $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
        $token?->forceFill(['reauth_confirmed_at' => now()])->save();

        return $who->withAccessToken($token);
    };

    $post = static fn (User $who, string $path, array $body = []): array => $world->call($sure($who), 'POST', $path, $body)['data'];
    $put = static fn (User $who, string $path, array $body = []): array => $world->call($sure($who), 'PUT', $path, $body)['data'];
    $get = static fn (User $who, string $path): array => $world->call($sure($who), 'GET', $path)['data'];

    $accountant = $world->person('Example accountant', 'accountant@example.test', [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX,
        Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_RECEIVABLES,
        Permissions::FINANCE_VIEW_EXPENSES, Permissions::REPORTS_VIEW_COMBINED,
    ]);
    $reviewer = $world->person('Example outside accountant', 'outside.accountant@example.test', [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::REPORTS_VIEW_COMBINED]);

    $paper = static function (string $name, string $says): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'a1');
        file_put_contents($path, $says);

        return new UploadedFile($path, $name, null, null, true);
    };

    // ── Closing periods ─────────────────────────────────────────────────────────────────────

    $world->fact($trading, LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1]);

    $opened = static fn (Company $of, string $scope, CarbonImmutable $day): int => $post($accountant, '/legal/closing/periods', [
        'company_id' => $of->id, 'scope' => $scope, 'as_of' => $day->toDateString(),
    ])['id'];
    $steps = static function (int $period, array $but = []) use ($get, $put, $accountant): void {
        foreach ($get($accountant, "/legal/closing/periods/{$period}")['readiness']['checklist']['items'] as $item) {
            if (! in_array($item['key'], $but, true)) {
                $put($accountant, "/legal/closing/periods/{$period}/checklist/{$item['key']}");
            }
        }
    };
    /** Answer for everything the checks found, which is what lets a period with drafts in it be signed. */
    $answered = static function (int $period) use ($get, $put, $accountant): void {
        foreach ($get($accountant, "/legal/closing/periods/{$period}")['readiness']['reconciliation']['findings'] as $finding) {
            if ($finding['status'] !== 'clean') {
                $put($accountant, "/legal/closing/periods/{$period}/findings/{$finding['key']}/explanation", [
                    'finding_digest' => $finding['finding_digest'],
                    'explanation' => 'These drafts were orders the customers withdrew. They will be cancelled in Odoo and none of them was issued.',
                ]);
            }
        }
    };
    $asked = static fn (int $period, string $stage): array => $post($accountant, "/legal/closing/periods/{$period}/{$stage}");
    $signed = static fn (User $by, int $period, string $stage, string $standing): array => $post($by, "/legal/closing/periods/{$period}/{$stage}/decision", [
        'decision' => 'approve', 'qualification' => $standing,
        'seen_digest' => $get($by, "/legal/closing/periods/{$period}")['waiting']['digest'],
    ]);
    $month = $today->startOfMonth();

    // Signed, and its package made.
    $at($month->subMonths(2)->addDays(11)->addHours(9), static function () use ($opened, $steps, $answered, $asked, $signed, $medical, $month, $world, $reviewer, $put, $accountant): void {
        $period = $opened($medical, 'month', $month->subMonths(3));
        $steps($period);
        $answered($period);
        $put($accountant, "/legal/closing/periods/{$period}/reviewer", ['reviewer_id' => $reviewer->id]);
        $asked($period, 'review');
        $signed($reviewer, $period, 'review', 'Outside accountant');
        $asked($period, 'approval');
        $signed($world->owner, $period, 'approval', 'Owner');
    });

    // The quarter it ends: signed as well, then opened again for a bill that came late.
    $at($month->subMonths(2)->addDays(20)->addHours(9), static function () use ($opened, $steps, $answered, $asked, $signed, $medical, $month, $world, $post): void {
        $period = $opened($medical, 'quarter', $month->subMonths(3));
        $steps($period);
        $answered($period);
        $asked($period, 'review');
        $signed($world->owner, $period, 'review', 'Owner');
        $asked($period, 'approval');
        $signed($world->owner, $period, 'approval', 'Owner');
        $post($world->owner, "/legal/closing/periods/{$period}/reopening", ['reason' => 'A supplier bill for the quarter arrived after it was signed.']);
    });

    // Reviewed, and waiting for the final approval.
    $waiting = $at($month->subMonths(1)->addDays(9)->addHours(10), static function () use ($opened, $steps, $answered, $asked, $signed, $medical, $month, $reviewer, $put, $accountant): int {
        $period = $opened($medical, 'month', $month->subMonths(2));
        $steps($period);
        $answered($period);
        $put($accountant, "/legal/closing/periods/{$period}/reviewer", ['reviewer_id' => $reviewer->id]);
        $asked($period, 'review');
        $signed($reviewer, $period, 'review', 'Outside accountant');
        $asked($period, 'approval');

        return $period;
    });

    // Last month: what is done, what is not, and what somebody still has to send.
    $current = $opened($medical, 'month', $month->subMonth());
    $steps($current, ['bank_and_cash_reconciled', 'unposted_documents_cleared', 'tax_lines_reviewed']);
    $put($accountant, "/legal/closing/periods/{$current}/reviewer", ['reviewer_id' => $reviewer->id]);
    $post($accountant, "/legal/closing/periods/{$current}/missing-data", [
        'subject' => 'Statement of Example Bank for the month', 'subject_ar' => 'كشف حساب بنك المثال عن الشهر',
        'affects' => 'The closing balance of the main bank account', 'affects_ar' => 'رصيد الإقفال للحساب المصرفي الرئيسي',
        'requested_from' => 'Example Bank, corporate desk', 'due_on' => $today->subDays(2)->toDateString(), 'blocking' => true,
    ]);
    $missing = $post($accountant, "/legal/closing/periods/{$current}/missing-data", [
        'subject' => 'Rent agreement of the northern branch', 'subject_ar' => 'عقد إيجار الفرع الشمالي',
        'affects' => 'Which months the rent paid this month belongs to', 'affects_ar' => 'الأشهر التي يخصها الإيجار المدفوع هذا الشهر',
        'due_on' => $today->addDays(5)->toDateString(), 'blocking' => false,
    ])['missing_data'];
    $post($accountant, '/legal/closing/missing-data/'.$missing[1]['id'], ['status' => 'answered', 'answer' => 'Paid monthly and in arrears. The copy is filed with the period.']);
    $world->call($sure($accountant), 'POST', "/legal/closing/periods/{$current}/documents", [
        'file' => $paper('rent-agreement.txt', "Rent agreement\nNorthern branch\nPaid monthly in arrears"),
    ]);
    $world->call($sure($accountant), 'POST', "/legal/closing/periods/{$current}/documents", [
        'file' => $paper('supplier-statements.csv', "supplier,balance\nExample Supplier One,1200.000\nExample Supplier Two,310.500"), 'item_key' => 'supplier_documents_entered',
    ]);

    // The other set of books, where nobody has begun.
    $opened($emirates, 'month', $month->subMonth());

    // ── An authority, its form and its taxonomy ─────────────────────────────────────────────

    $decided = static function (string $page, int $id) use ($world, $get, $post): void {
        $post($world->owner, "/legal/{$page}/{$id}/approval");
        $request = $get($world->owner, '/legal/approvals?status=pending')[0];
        $post($world->owner, "/legal/approvals/{$request['id']}/approval", [
            'seen_digest' => $request['payload_digest'], 'qualification' => 'Owner',
        ]);
    };

    $office = $world->call($world->owner, 'POST', "/legal/jurisdictions/{$world->kuwait->id}/authorities", [
        'code' => 'EXAMPLE-RETURNS', 'kind' => 'tax', 'name' => 'Example Returns Office', 'name_ar' => 'مكتب الإقرارات المثال',
    ])['data']['id'];

    $field = static fn (string $key, string $label, string $labelAr, string $type, string $source, ?string $from, string $section, string $sectionAr, bool $required = true): array => [
        'key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'type' => $type, 'source' => $source, 'from' => $from,
        'section' => $section, 'section_ar' => $sectionAr, 'required' => $required,
    ];
    $who = ['The business', 'المنشأة'];
    $sales = ['Tax for the period', 'ضريبة الفترة'];
    $signs = ['Declaration', 'الإقرار'];
    $form = $post($world->owner, '/legal/filing-forms', [
        'authority_id' => $office, 'code' => 'EXAMPLE-VAT-RETURN', 'version' => '2026.1',
        'title' => 'Example quarterly return', 'title_ar' => 'الإقرار الربعي المثال',
        'published_at' => 'https://example.gov/returns/2026', 'effective_from' => '2026-01-01',
        'fields' => [
            $field('A1', 'Legal name', 'الاسم القانوني', 'text', 'fact', 'entity.name', ...$who),
            $field('A2', 'Tax identification number', 'رقم التعريف الضريبي', 'text', 'fact', 'entity.tax_identification_number', ...$who),
            $field('B1', 'Taxable sales', 'المبيعات الخاضعة للضريبة', 'money', 'figure', 'vat_return.sales', ...$sales),
            $field('B2', 'Tax on sales', 'الضريبة على المبيعات', 'money', 'figure', 'vat_return.output_tax', ...$sales),
            $field('B3', 'Tax on purchases that may be recovered', 'الضريبة القابلة للاسترداد على المشتريات', 'money', 'figure', 'vat_return.input_tax', ...$sales),
            $field('B4', 'Net tax', 'صافي الضريبة', 'money', 'figure', 'vat_return.net_tax', ...$sales),
            $field('C1', 'Goods given away or used by the business', 'بضائع أُهديت أو استخدمتها المنشأة', 'money', 'none', null, ...$sales, required: false),
            $field('D1', 'Name of the person declaring', 'اسم مقدِّم الإقرار', 'text', 'answer', null, ...$signs),
            $field('D2', 'Their position', 'صفته', 'text', 'answer', null, ...$signs),
        ],
    ])['id'];
    $decided('filing-forms', $form);
};
