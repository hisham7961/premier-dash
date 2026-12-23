<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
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
    // Half a year's work in a minute, by three people.
    foreach (['api', 'exports'] as $limited) {
        RateLimiter::for($limited, static fn (): Limit => Limit::none());
    }

    // A signature covers the books as they are, so whoever writes into them comes first.
    $world->section('b1');
    $world->section('c1');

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
        Permissions::FINANCE_VIEW_EXPENSES, Permissions::REPORTS_VIEW, Permissions::REPORTS_VIEW_COMBINED, Permissions::REPORTS_EXPORT,
        Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE,
        Permissions::TAX_PREPARE_CALCULATIONS, Permissions::TAX_PREPARE_RETURNS, Permissions::TAX_EXPORT,
        Permissions::LEGAL_PREPARE_CLOSING,
    ]);
    $reviewer = $world->person('Example outside accountant', 'outside.accountant@example.test', [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::REPORTS_VIEW_COMBINED, Permissions::LEGAL_REVIEW_CLOSING]);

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
    /** After what the checks found has been answered for: a step that one of them speaks against is refused. */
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
                    'explanation' => match ($finding['key']) {
                        'bank_statement_agreement' => 'What is apart is a charge of the bank and a statement nobody has entered yet. The bank was asked for both, and they are entered with the next month.',
                        default => 'These drafts were orders the customers withdrew. They will be cancelled in Odoo and none of them was issued.',
                    },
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
    // The last quarter that ended long enough ago for its return to have been handed in.
    $quarter = $today->subDays(45)->startOfQuarter()->subQuarter();
    /** The quarter's books, reviewed by one person and approved by another. */
    $closed = static function (Company $of, CarbonImmutable $begins) use ($opened, $steps, $answered, $asked, $signed, $world, $reviewer, $put, $accountant): int {
        $period = $opened($of, 'quarter', $begins);
        $answered($period);
        $steps($period);
        $put($accountant, "/legal/closing/periods/{$period}/reviewer", ['reviewer_id' => $reviewer->id]);
        $asked($period, 'review');
        $signed($reviewer, $period, 'review', 'Outside accountant');
        $asked($period, 'approval');
        $signed($world->owner, $period, 'approval', 'Owner');

        return $period;
    };

    // Signed, and its package made.
    $at($month->subMonths(2)->addDays(11)->addHours(9), static function () use ($opened, $steps, $answered, $asked, $signed, $medical, $month, $world, $reviewer, $put, $accountant): void {
        $period = $opened($medical, 'month', $month->subMonths(3));
        $answered($period);
        $steps($period);
        $put($accountant, "/legal/closing/periods/{$period}/reviewer", ['reviewer_id' => $reviewer->id]);
        $asked($period, 'review');
        $signed($reviewer, $period, 'review', 'Outside accountant');
        $asked($period, 'approval');
        $signed($world->owner, $period, 'approval', 'Owner');
    });

    // Reviewed, and waiting for the final approval. Once every section has written into the month.
    $world->afterwards[] = static function () use ($at, $opened, $steps, $answered, $asked, $signed, $medical, $month, $reviewer, $put, $accountant): void {
        $at($month->subMonths(1)->addDays(9)->addHours(10), static function () use ($opened, $steps, $answered, $asked, $signed, $medical, $month, $reviewer, $put, $accountant): void {
            $period = $opened($medical, 'month', $month->subMonths(2));
            $answered($period);
            $steps($period);
            $put($accountant, "/legal/closing/periods/{$period}/reviewer", ['reviewer_id' => $reviewer->id]);
            $asked($period, 'review');
            $signed($reviewer, $period, 'review', 'Outside accountant');
            $asked($period, 'approval');
        });
    };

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
    // Asked of a colleague who does not prepare the period: work on their own list, and theirs to answer.
    $post($accountant, "/legal/closing/periods/{$current}/missing-data", [
        'subject' => 'Which of the goods sent back were credited', 'subject_ar' => 'البضائع المرتجعة التي صدر لها إشعار دائن',
        'affects' => 'The sales of the month', 'affects_ar' => 'مبيعات الشهر',
        'asked_of' => $world->reader->id, 'due_on' => $today->addDays(3)->toDateString(), 'blocking' => true,
    ]);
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
        $request = $get($world->second(), '/legal/approvals?status=pending')[0];
        $post($world->second(), "/legal/approvals/{$request['id']}/approval", [
            'seen_digest' => $request['payload_digest'], 'qualification' => 'Example tax adviser',
        ]);
    };

    $field = static fn (string $key, string $label, string $labelAr, string $type, string $source, ?string $from, array $section, bool $required = true): array => [
        'key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'type' => $type, 'source' => $source, 'from' => $from,
        'section' => $section[0], 'section_ar' => $section[1], 'required' => $required,
    ];
    $who = ['The business', 'المنشأة'];
    $sales = ['Tax for the period', 'ضريبة الفترة'];
    $signs = ['Declaration', 'الإقرار'];
    $declared = [
        $field('C1', 'Name of the person declaring', 'اسم مقدِّم الإقرار', 'text', 'answer', null, $signs),
        $field('C2', 'Their position', 'صفته', 'text', 'answer', null, $signs),
    ];
    $return = [
        $field('A1', 'Legal name', 'الاسم القانوني', 'text', 'fact', 'entity.name', $who),
        $field('A2', 'Tax identification number', 'رقم التعريف الضريبي', 'text', 'fact', 'entity.tax_identification_number', $who),
        $field('B1', 'Taxable sales', 'المبيعات الخاضعة للضريبة', 'money', 'figure', 'vat_return.sales', $sales),
        $field('B2', 'Tax on sales', 'الضريبة على المبيعات', 'money', 'figure', 'vat_return.output_tax', $sales),
        $field('B3', 'Tax on purchases that may be recovered', 'الضريبة القابلة للاسترداد على المشتريات', 'money', 'figure', 'vat_return.input_tax', $sales, required: false),
        ...$declared,
    ];

    $office = static fn (Jurisdiction $place, string $kind, string $code, string $name, string $nameAr): int => $post($world->owner, "/legal/jurisdictions/{$place->id}/authorities", [
        'code' => $code, 'kind' => $kind, 'name' => $name, 'name_ar' => $nameAr,
    ])['id'];
    $form = static fn (int $of, string $code, string $year, string $title, string $titleAr, array $fields): int => $post($world->owner, '/legal/filing-forms', [
        'authority_id' => $of, 'code' => $code, 'version' => $year.'.1', 'test_only' => true, 'title' => $title, 'title_ar' => $titleAr,
        'published_at' => 'https://example.gov/forms/'.$year, 'effective_from' => $year.'-01-01', 'fields' => $fields,
    ])['id'];

    $returns = $office($world->kuwait, 'tax', 'EXAMPLE-RETURNS', 'Example Returns Office', 'مكتب الإقرارات المثال');
    $quarterly = $form($returns, 'EXAMPLE-VAT-RETURN', '2026', 'Example quarterly return', 'الإقرار الربعي المثال', $return);
    $decided('filing-forms', $quarterly);
    // The next version, described and not approved yet, with a field nobody has found a source for.
    $form($returns, 'EXAMPLE-VAT-RETURN', '2027', 'Example quarterly return', 'الإقرار الربعي المثال', [
        ...array_slice($return, 0, 5),
        $field('B4', 'Goods given away or used by the business', 'بضائع أُهديت أو استخدمتها المنشأة', 'money', 'none', null, $sales),
        ...$declared,
    ]);

    $licences = $office($world->emirates, 'registrar', 'EXAMPLE-LICENCES', 'Example Licensing Office', 'مكتب التراخيص المثال');
    $renewal = $form($licences, 'EXAMPLE-LICENCE-RENEWAL', '2026', 'Example licence renewal', 'تجديد الترخيص المثال', [
        $field('A1', 'Legal name', 'الاسم القانوني', 'text', 'fact', 'entity.name', $who),
        $field('A2', 'Registration number', 'رقم التسجيل', 'text', 'fact', 'entity.registration_number', $who),
        $field('A3', 'Formed on', 'تاريخ التأسيس', 'date', 'fact', 'entity.formation_date', $who),
        ...$declared,
    ]);
    $decided('filing-forms', $renewal);

    $concept = static fn (string $name, string $type): string => '<xs:element name="'.$name.'" id="ex_'.$name.'" type="xbrli:'.$type.'" substitutionGroup="xbrli:item" xbrli:periodType="duration" nillable="true"/>';
    $taxonomy = static function (string $year, array $figures) use ($world, $post, $put, $sure, $paper, $concept, $returns): int {
        $names = 'http://taxonomy.example.gov/'.$year;
        $id = $post($world->owner, '/legal/taxonomies', [
            'authority_id' => $returns, 'code' => 'EXAMPLE-TAXONOMY', 'version' => $year, 'test_only' => true,
            'title' => 'Example returns taxonomy', 'title_ar' => 'تصنيف الإقرارات المثال',
            'published_at' => 'https://example.gov/taxonomy/'.$year, 'entry_point' => $names.'/return.xsd', 'effective_from' => $year.'-01-01',
        ])['id'];
        $world->call($sure($world->owner), 'POST', "/legal/taxonomies/{$id}/parts", ['contents' => $paper('return.xsd', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xbrli="http://www.xbrl.org/2003/instance" targetNamespace="'.$names.'" elementFormDefault="qualified">'
            .$concept('LegalName', 'stringItemType').$concept('TaxableSales', 'monetaryItemType').$concept('TaxOnSales', 'monetaryItemType').$concept('RecoverableTax', 'monetaryItemType')
            .'</xs:schema>')]);

        foreach ($figures as $from => $name) {
            $put($world->owner, "/legal/taxonomies/{$id}/mappings", [
                'figure' => $from, 'concept_namespace' => $names, 'concept_name' => $name, 'decimals' => $from === 'entity.name' ? null : '3',
                'entity_scheme' => 'http://identifiers.example.gov', 'entity_identifier' => 'registration_number',
            ]);
        }

        return $id;
    };
    $taxonomy2026 = $taxonomy('2026', ['entity.name' => 'LegalName', 'vat_return.sales' => 'TaxableSales', 'vat_return.output_tax' => 'TaxOnSales', 'vat_return.input_tax' => 'RecoverableTax']);
    $decided('taxonomies', $taxonomy2026);
    // The next version, begun and not approved yet.
    $taxonomy('2027', ['entity.name' => 'LegalName', 'vat_return.output_tax' => 'TaxOnSales']);

    // An address somebody confirmed and nobody has allowed. Nothing can be sent to it.
    $address = $post($world->owner, '/legal/filing-connections', [
        'authority_id' => $returns, 'connector' => 'example', 'url' => 'https://filings.example.gov/test', 'environment' => 'test',
    ]);
    $post($world->owner, '/legal/filing-connections/'.collect($address)->firstWhere('authority_id', $returns)['endpoint']['id'].'/verification', [
        'verified_from' => 'The page of the Example Returns Office for software makers',
    ]);

    // ── Filings ─────────────────────────────────────────────────────────────────────────────

    $trading->forceFill(['tax_identification_number' => 'EXAMPLE-TIN-3003'])->save();

    /** A filing for the duty of one stretch of days, with what only a person knows filled in. */
    $filed = static function (LegalEntity $of, string $rule, CarbonImmutable $begins, int $with, int $on, bool $answered = true) use ($world, $post, $put, $accountant): int {
        $world->scopeTo($world->owner);
        $duty = LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $of->id)
            ->where('obligation_key', 'like', '%:'.$rule)->whereDate('period_start', $begins->toDateString())->firstOrFail();
        $id = $post($accountant, '/legal/filings', ['legal_obligation_id' => $duty->id, 'authority_id' => $with, 'form_definition_id' => $on])['id'];

        if ($answered) {
            $put($accountant, "/legal/filings/{$id}/answers", ['answers' => ['C1' => 'Example Accountant', 'C2' => 'Head of accounts']]);
        }

        return $id;
    };
    $made = static fn (int $id, string $format, ?int $in = null): array => $post($accountant, "/legal/filings/{$id}/documents", array_filter(['format' => $format, 'taxonomy_id' => $in]));
    $approved = static function (int $id) use ($world, $get, $post, $accountant): void {
        foreach (['review', 'approval'] as $stage) {
            $post($accountant, "/legal/filings/{$id}/{$stage}");
            $post($world->owner, "/legal/filings/{$id}/{$stage}/decision", [
                'decision' => 'approve', 'qualification' => 'Owner', 'seen_digest' => $get($world->owner, "/legal/filings/{$id}")['waiting']['digest'],
            ]);
        }
    };
    $letter = static fn (LegalEntity $of, string $title, string $titleAr, string $says): int => $world->call($sure($world->owner), 'POST', "/legal/entities/{$of->id}/documents", [
        'classification' => 'government_correspondence', 'title' => $title, 'title_ar' => $titleAr, 'file' => $paper('letter.txt', $says),
    ])['data']['id'];
    $handedIn = static fn (int $id, CarbonImmutable $when, string $reference, ?int $receipt = null): int => $post($accountant, "/legal/filings/{$id}/submissions", array_filter([
        'submitted_at' => $when->toIso8601String(), 'submission_reference' => $reference, 'receipt_document_id' => $receipt, 'note' => "Handed in on the office's own site.",
    ]))['submissions'][0]['id'];
    /** So many days after a quarter ended. */
    $after = static fn (CarbonImmutable $begins, int $days): CarbonImmutable => $begins->endOfQuarter()->startOfDay()->addDays($days)->addHours(10);
    [$oldest, $older] = [$quarter->subQuarters(2), $quarter->subQuarter()];

    foreach ([$oldest, $older, $quarter] as $begins) {
        $at($begins->addDays(40)->addHours(9), static fn () => app(ObligationEngine::class)->evaluateEntity($trading));
    }

    // Turned down, put right and accepted.
    $first = $at($after($oldest, 18), static function () use ($closed, $medical, $oldest, $filed, $trading, $returns, $quarterly, $made): int {
        $closed($medical, $oldest);
        $id = $filed($trading, 'vat.return', $oldest, $returns, $quarterly);
        $made($id, 'pdf');

        return $id;
    });
    $handed = $at($after($oldest, 20), static function () use ($approved, $first, $handedIn, $after, $oldest): int {
        $approved($first);

        return $handedIn($first, $after($oldest, 20), 'EX-004417');
    });
    $again = $at($after($oldest, 36), static function () use ($put, $post, $made, $approved, $handedIn, $accountant, $handed, $first, $after, $oldest, $letter, $trading): int {
        $put($accountant, "/legal/filings/submissions/{$handed}/outcome", [
            'outcome' => 'rejected', 'outcome_on' => $after($oldest, 35)->toDateString(), 'source' => 'authority_evidence',
            'outcome_reason' => 'The position of the person declaring does not match the register.',
            'document_id' => $letter($trading, 'Answer to return EX-004417', 'الرد على الإقرار EX-004417', "Example Returns Office\nReturn EX-004417 was not accepted."),
        ]);
        $id = $post($accountant, "/legal/filings/{$first}/amendments", ['reason' => 'The office asked for the position as the register has it.'])['id'];
        $put($accountant, "/legal/filings/{$id}/answers", ['answers' => ['C2' => 'Authorised signatory']]);
        $made($id, 'pdf');
        $approved($id);

        return $handedIn($id, $after($oldest, 36), 'EX-004802');
    });
    $at($after($oldest, 44), static fn (): array => $put($accountant, "/legal/filings/submissions/{$again}/outcome", [
        'outcome' => 'accepted', 'outcome_on' => $after($oldest, 43)->toDateString(), 'source' => 'manual_entry',
    ]));

    // Handed in and not answered yet, with its books opened again since.
    $books = $at($after($older, 20), static function () use ($closed, $medical, $older, $filed, $trading, $returns, $quarterly, $made, $approved, $taxonomy2026, $handedIn, $after, $letter): int {
        $period = $closed($medical, $older);
        $id = $filed($trading, 'vat.return', $older, $returns, $quarterly);
        $made($id, 'xbrl', $taxonomy2026);
        $made($id, 'pdf');
        $approved($id);
        $handedIn($id, $after($older, 20), 'EX-005190', $letter($trading, 'Receipt for return EX-005190', 'إيصال الإقرار EX-005190', "Example Returns Office\nReceived: EX-005190"));

        return $period;
    });
    $at($after($older, 40), static fn (): array => $post($world->owner, "/legal/closing/periods/{$books}/reopening", ['reason' => 'A supplier bill for the quarter arrived after it was signed.']));

    // Approved, and nobody has handed it in.
    $at($after($quarter, 22), static function () use ($closed, $medical, $quarter, $filed, $trading, $returns, $quarterly, $made, $approved): void {
        $closed($medical, $quarter);
        $id = $filed($trading, 'vat.return', $quarter, $returns, $quarterly);
        $made($id, 'xlsx');
        $made($id, 'pdf');
        $approved($id);
    });

    // As the duties stand today, whatever the clock said above. Then this quarter's return, as far
    // as anybody has got with it, and the other company's licence, waiting for a review.
    app(ObligationEngine::class)->evaluateEntity($trading);
    $filed($trading, 'vat.return', $quarter->addQuarter(), $returns, $quarterly, answered: false);
    $licence = $filed($world->entities['emirates'], 'licence.renewal', $today->startOfYear(), $licences, $renewal);
    $made($licence, 'pdf');
    $post($accountant, "/legal/filings/{$licence}/review");

    // ── What the forms do not cover ─────────────────────────────────────────────────────────

    $post($world->owner, '/legal/custom-reports', [
        'name' => 'Tax by company for the chamber', 'description' => 'Asked for by the example chamber of commerce every quarter.',
        'figures' => ['tax_collected', 'tax_paid'], 'grouping' => ['company'], 'shared' => true,
        'range' => 'custom', 'start' => $quarter->toDateString(), 'end' => $quarter->endOfQuarter()->toDateString(), 'format' => 'xlsx',
    ]);
    $year = [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()];
    $post($accountant, "/legal/entities/{$trading->id}/tax-adjustments", [
        'company_id' => $medical->id, 'period_from' => $year[0], 'period_to' => $year[1], 'direction' => 'added_back',
        'name' => 'Donations', 'amount' => '1250.000', 'basis' => 'Donation receipts of the year, kept with the closing documents.',
    ]);
};
