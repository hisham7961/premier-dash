<?php

declare(strict_types=1);

/*
 * The companies of `legal.php` with a record worth reading: owners, officers, places, licences,
 * decisions and what an authority answered; a company being formed, one being closed, one with books
 * of its own and one that somebody stopped entering half way.
 *
 * Every name, number and paper here is made up.
 */

use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalLifecycleStage;
use Illuminate\Http\UploadedFile;

return static function (LegalDemoWorld $world): void {
    $day = static fn (int $days): string => now('Asia/Kuwait')->addDays($days)->toDateString();
    $owner = $world->owner;
    $second = $world->second();
    ['trading' => $trading, 'holding' => $holding, 'planned' => $planned] = $world->entities;

    $post = static fn (LegalEntity $entity, string $path, array $body = [], string $method = 'POST'): array => $world->call($owner, $method, "/legal/entities/{$entity->id}/{$path}", $body)['data'] ?? [];
    $say = static fn (LegalEntity $entity, string $key, array $value, string $from, array $more = []): int => (int) $post($entity, 'facts', ['fact_key' => $key, 'value' => $value, 'effective_from' => $from] + $more)['id'];
    $check = static function (LegalEntity $entity, int $fact) use ($world, $second): void {
        $world->call($second, 'POST', "/legal/entities/{$entity->id}/facts/{$fact}/verify", ['source_note' => 'Compared with the original paper']);
    };
    $agree = static function (int $approval) use ($world, $second): void {
        $asked = $world->call($second, 'GET', "/legal/approvals/{$approval}")['data'];
        $world->call($second, 'POST', "/legal/approvals/{$approval}/approval", [
            'seen_digest' => $asked['payload_digest'], 'qualification' => 'Company secretary (example)',
        ]);
    };
    $authority = static fn (Jurisdiction $place, string $code, string $name, string $nameAr, string $kind): int => (int) LegalAuthority::query()->firstOrCreate(
        ['jurisdiction_id' => $place->id, 'code' => $code], ['name' => $name, 'name_ar' => $nameAr, 'kind' => $kind],
    )->id;

    /** A paper in the entity's own archive. */
    $paper = static function (LegalEntity $entity, string $classification, string $title, string $titleAr) use ($world, $owner): int {
        $text = "BT /F1 12 Tf 40 780 Td ({$title}, an example) Tj ET";
        $parts = [
            '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $at = [];
        foreach ($parts as $n => $part) {
            $at[] = strlen($pdf);
            $pdf .= ($n + 1)." 0 obj\n{$part}\nendobj\n";
        }
        $table = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n".implode('', array_map(static fn (int $offset): string => sprintf("%010d 00000 n \n", $offset), $at));
        $path = tempnam(sys_get_temp_dir(), 'paper').'.pdf';
        file_put_contents($path, $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$table}\n%%EOF\n");

        return (int) $world->call($owner, 'POST', "/legal/entities/{$entity->id}/documents", [
            'file' => new UploadedFile($path, str_replace(' ', '-', strtolower($title)).'.pdf', 'application/pdf', null, true),
            'classification' => $classification, 'title' => $title, 'title_ar' => $titleAr,
        ])['data']['id'];
    };

    /** Written, agreed to by a second person, and on record. */
    $decide = static function (LegalEntity $entity, string $kind, string $title, string $titleAr, array $particulars, string $on, array $more = [], string $until = 'recorded') use ($post, $agree): int {
        static $n = 0;
        $act = (int) $post($entity, 'governance-acts', $more + [
            'kind' => $kind, 'title' => $title, 'title_ar' => $titleAr, 'particulars' => $particulars,
            'decided_by_body' => 'board', 'decision_mode' => 'meeting', 'decided_on' => $on, 'minute_reference' => 'EXAMPLE-MIN-'.(++$n),
        ])['id'];
        if ($until === 'draft') {
            return $act;
        }
        $approval = (int) $post($entity, "governance-acts/{$act}/recording")['approval_id'];
        if ($until === 'asked') {
            return $act;
        }
        $agree($approval);
        if ($until === 'agreed') {
            return $act;
        }
        $post($entity, "governance-acts/{$act}/record", ['approval_id' => $approval]);

        return $act;
    };
    /** What an authority answered, agreed to by the second person. */
    $proof = static function (LegalEntity $entity, int $act, array $said) use ($post, $agree): void {
        $approval = (int) $post($entity, "governance-acts/{$act}/registrations/attestation", $said)['approval_id'];
        $agree($approval);
        $post($entity, "governance-acts/{$act}/registrations/attest", $said + ['approval_id' => $approval]);
    };

    $ministry = $authority($world->kuwait, 'COMMERCE', 'Example Commercial Registry', 'سجل تجاري (مثال)', 'registrar');
    $tax = $authority($world->kuwait, 'TAX', 'Example Tax Authority', 'هيئة ضرائب (مثال)', 'tax');

    // ── The trading company ─────────────────────────────────────────────────────────────────
    $say($trading, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, ['name' => 'Example Shareholder One', 'percentage' => '60', 'nationality' => 'KW', 'control' => 'ownership'], '2024-01-01');
    $board = $say($trading, LegalFactKey::DIRECTOR, ['name' => 'Example Director One', 'role' => 'Chair'], '2024-01-01');
    $check($trading, $board);
    $say($trading, LegalFactKey::DIRECTOR, ['name' => 'Example Director Two', 'role' => 'Managing director'], '2024-01-01');
    $say($trading, LegalFactKey::ASSIGNED_ADVISOR, ['name' => 'Example Auditors & Partners', 'role' => 'auditor', 'firm' => 'Example Auditors', 'discipline' => 'Audit', 'engaged_on' => '2025-02-01'], '2025-02-01');
    $say($trading, LegalFactKey::SHARE_CAPITAL, ['amount' => '100000', 'currency' => 'KWD', 'shares' => '1000', 'nominal_value' => '100'], '2015-03-01');
    $say($trading, LegalFactKey::BANK_ACCOUNT, ['bank_name' => 'Example Bank', 'account_label' => 'Main account', 'country' => 'KW', 'currency' => 'KWD', 'iban_last4' => '0101'], '2020-05-01');
    $say($trading, LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1, 'grain' => 'quarter'], '2015-03-01');
    $say($trading, LegalFactKey::ACCOUNTING_SOURCE, ['label' => 'Odoo', 'kind' => 'erp'], '2015-03-01');
    $licensed = $paper($trading, 'commercial_licence', 'Trade licence', 'الرخصة التجارية');
    $licence = $say($trading, LegalFactKey::LICENCE, ['label' => 'General trading licence', 'number' => 'EXAMPLE-LIC-77', 'authority' => 'Example Commercial Registry', 'jurisdiction_code' => 'KW', 'issued_on' => '2025-01-20', 'expires_on' => $day(26)], '2025-01-20', ['evidence_document_id' => $licensed, 'source_note' => 'Read off the licence']);
    $check($trading, $licence);
    $say($trading, LegalFactKey::LICENCE, ['label' => 'Medical devices import permit', 'number' => 'EXAMPLE-LIC-81', 'authority' => 'Example Health Authority', 'jurisdiction_code' => 'KW', 'issued_on' => '2024-06-01', 'expires_on' => $day(410)], '2024-06-01');
    $check($trading, $say($trading, LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Import of medical devices', 'classification' => 'EX-4669'], '2024-06-01'));
    $say($trading, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Import of medical devices', 'classification' => 'EX-4669'], '2024-06-01');
    $say($trading, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Repair of laboratory equipment', 'classification' => 'EX-3313'], '2025-04-01');
    $say($trading, LegalFactKey::MARKET, ['country' => 'KW', 'channel' => 'Hospitals and clinics'], '2015-03-01');

    $head = (int) $post($trading, 'establishments', ['kind' => 'office', 'name' => 'Head office', 'name_ar' => 'المركز الرئيسي', 'jurisdiction_id' => $world->kuwait->id, 'address' => 'Example Street 1, Kuwait City', 'opened_on' => '2015-03-01', 'effective_on' => '2015-03-01', 'source_note' => 'Lease on file'])['id'];
    $world->call($second, 'POST', "/legal/entities/{$trading->id}/establishments/{$head}/verify", ['source_note' => 'Seen on the lease']);
    $post($trading, 'establishments', ['kind' => 'warehouse', 'name' => 'Shuwaikh warehouse', 'name_ar' => 'مستودع الشويخ', 'jurisdiction_id' => $world->kuwait->id, 'licence_number' => 'EXAMPLE-WH-3', 'opened_on' => '2019-02-01', 'effective_on' => '2019-02-01']);

    $register = (int) $post($trading, 'registrations', ['kind' => 'commercial_licence', 'number' => 'EXAMPLE-1001', 'status' => 'active', 'jurisdiction_id' => $world->kuwait->id, 'authority_id' => $ministry, 'registered_on' => '2015-03-01', 'effective_from' => '2015-03-01', 'effective_on' => '2015-03-01'])['id'];
    $world->call($second, 'POST', "/legal/entities/{$trading->id}/registrations/{$register}/verify", ['source_note' => 'Register extract of this year']);
    $post($trading, 'registrations', ['kind' => 'vat', 'number' => 'EXAMPLE-VAT-9', 'status' => 'active', 'jurisdiction_id' => $world->kuwait->id, 'authority_id' => $tax, 'registered_on' => '2023-01-01', 'effective_from' => '2023-01-01', 'effective_on' => '2023-01-01']);

    $signing = $decide($trading, 'signatory_authority', 'Who signs for the company', 'المفوضون بالتوقيع عن الشركة', ['scope' => 'Contracts and bank instructions', 'signatory' => 'Example Director Two', 'role' => 'Managing director', 'signs' => 'alone', 'limit_amount' => '50000', 'limit_currency' => 'KWD'], '2024-01-15', ['operative_from' => '2024-01-15']);
    $decide($trading, 'delegation_of_authority', 'Customs clearance by the logistics manager', 'تفويض مدير الخدمات اللوجستية بالتخليص الجمركي', ['scope' => 'Signing customs declarations', 'delegate' => 'Example Logistics Manager', 'delegator' => 'Example Director Two', 'limit_amount' => '5000', 'limit_currency' => 'KWD'], '2025-03-10', ['operative_from' => '2025-03-10', 'operative_to' => $day(80), 'authorising_act_id' => $signing]);
    $holdings = LegalEntityFact::query()->withoutLegalEntityScope()->where('legal_entity_id', $trading->id)->where('fact_key', LegalFactKey::SHAREHOLDER)->orderBy('id')->pluck('id')->all();
    $decide($trading, 'shareholder_meeting', 'Annual general meeting', 'الجمعية العامة السنوية', [
        'business' => 'Accounts of the year, the auditor and the dividend', 'notice_on' => '2026-04-05',
        'agenda' => ['Approve the accounts', 'Appoint the auditor', 'Decide the dividend'],
        'attendance' => [['holding_id' => (int) $holdings[0]], ['holding_id' => (int) $holdings[1], 'represented_by' => 'Example Attorney']],
    ], '2026-04-26', ['decided_by_body' => 'shareholders_ordinary']);
    $decide($trading, 'dividend_declaration', 'Dividend for 2025', 'أرباح عام 2025', ['currency' => 'KWD', 'total_amount' => '20000', 'record_date' => '2026-05-01', 'payment_date' => '2026-05-20'], '2026-04-26', ['decided_by_body' => 'shareholders_ordinary']);
    $amended = $decide($trading, 'constitutional_amendment', 'Move the registered address', 'تغيير العنوان المسجَّل', ['what_changed' => 'The registered address', 'changes' => [['field' => 'registered_address', 'to' => 'Example Street 9, Kuwait City']]], '2026-06-01', ['decided_by_body' => 'shareholders_extraordinary']);
    $proof($trading, $amended, ['outcome' => 'registered', 'requirement' => 'required', 'external_party' => 'Example Commercial Registry', 'filed_on' => '2026-06-10', 'registered_on' => '2026-06-22', 'authority_reference' => 'EXAMPLE-REG-55', 'instrument_kind' => 'certificate']);
    $capital = $decide($trading, 'capital_change', 'Raise the capital', 'زيادة رأس المال', ['direction' => 'increase', 'currency' => 'KWD', 'previous_amount' => '100000', 'new_amount' => '150000', 'method' => 'Cash from the present owners'], '2026-11-20', ['decided_by_body' => 'shareholders_extraordinary']);
    $proof($trading, $capital, ['outcome' => 'filed', 'requirement' => 'required', 'external_party' => 'Example Commercial Registry', 'filed_on' => '2026-12-01']);
    $decide($trading, 'officer_change', 'Appoint a finance director', 'تعيين مدير مالي', ['what_changed' => 'Example Director Three joins the board', 'role' => 'Finance director'], '2026-12-14', until: 'asked');
    $decide($trading, 'expansion_decision', 'Open a branch in Dubai', 'افتتاح فرع في دبي', ['target_jurisdiction' => (string) $world->dubai->code, 'vehicle' => 'establishment', 'rationale' => 'Closer to the regional distributors'], '2026-12-20', until: 'draft');

    // ── The company with no Odoo at all ─────────────────────────────────────────────────────
    $say($holding, LegalFactKey::SHAREHOLDER, ['name' => 'Example Founder', 'percentage' => '100'], '2012-01-10');
    $say($holding, LegalFactKey::SHARE_CAPITAL, ['amount' => '1000000', 'currency' => 'KWD'], '2012-01-10');
    $say($holding, LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1, 'grain' => 'year'], '2012-01-10');
    $say($holding, LegalFactKey::ACCOUNTING_SOURCE, ['label' => 'Example Accountant', 'kind' => 'accountant'], '2012-01-10');
    $file = tempnam(sys_get_temp_dir(), 'books');
    file_put_contents($file, implode("\n", [
        'date,account,account_type,description,debit,credit,currency',
        '2026-01-31,4100,income,Management fees,,12500.000,KWD', '2026-01-31,1000,asset,Bank,12500.000,,KWD',
        '2026-02-28,5100,expense,Office rent,1800.000,,KWD', '2026-02-28,1000,asset,Bank,,1800.000,KWD',
        '2026-03-31,5200,expense,Audit fee,2400.000,,KWD', '2026-03-31,1000,asset,Bank,,2400.000,KWD',
    ]));
    $books = (int) $post($holding, 'books', ['file' => new UploadedFile($file, 'holding-2026-q1.csv', 'text/csv', null, true), 'source_note' => 'Sent by the accountant'])['id'];
    $post($holding, "books/{$books}/accept");
    file_put_contents($file, "date,account,account_type,description,debit,credit,currency\n2026-04-30,4100,income,Management fees,,12500.000,KWD\n30/04/2026,1000,asset,Bank,12500.000,,KWD\n");
    $post($holding, 'books', ['file' => new UploadedFile($file, 'holding-2026-q2.csv', 'text/csv', null, true)]);

    // ── The company being formed ────────────────────────────────────────────────────────────
    $case = $post($planned, 'lifecycle/cases', ['kind' => 'incorporation', 'opened_on' => $day(-40), 'note' => 'The founders agreed on the vehicle']);
    $stages = LegalLifecycleStage::query()->withoutLegalEntityScope()->where('legal_lifecycle_case_id', $case['id'])->orderBy('position')->pluck('id')->all();
    $post($planned, "lifecycle/stages/{$stages[0]}", ['owner_id' => $second->id, 'target_on' => $day(-10)], 'PATCH');
    $post($planned, "lifecycle/stages/{$stages[0]}/outcome", ['outcome' => 'done', 'settled_on' => $day(-20), 'note' => 'Reserved for 90 days', 'evidence_document_id' => $paper($planned, 'government_correspondence', 'Name reservation letter', 'خطاب حجز الاسم')]);
    $post($planned, "lifecycle/stages/{$stages[1]}", ['owner_id' => $owner->id, 'target_on' => $day(-3)], 'PATCH');
    $post($planned, "lifecycle/stages/{$stages[2]}", ['owner_id' => $second->id, 'target_on' => $day(20)], 'PATCH');
    $opening = $post($planned, 'bank-openings', ['bank_name' => 'Example Bank', 'jurisdiction_id' => $world->emirates->id, 'currency' => 'AED', 'purpose' => 'Paying in the capital', 'requested_on' => $day(-12), 'checklist' => [['what' => 'Copy of the memorandum', 'sent_on' => $day(-12)], ['what' => 'Passports of the founders'], ['what' => 'Proof of address']]]);
    $post($planned, "bank-openings/{$opening['id']}/answer", ['status' => 'in_review', 'on' => $day(-8)]);

    // ── One that closes, and one somebody stopped entering ──────────────────────────────────
    $closing = $world->call($owner, 'POST', '/legal/entities', ['name' => 'Cedarline Retail Company W.L.L.', 'name_ar' => 'شركة خط الأرز للتجزئة ذ.م.م', 'country_code' => 'KW', 'jurisdiction_id' => $world->kuwait->id, 'entity_form' => 'WLL', 'registration_number' => 'EXAMPLE-3003', 'formation_date' => '2017-05-01', 'functional_currency' => 'KWD', 'tax_residency_country' => 'KW'])['data'];
    $retail = LegalEntity::query()->withoutLegalEntityScope()->findOrFail($closing['id']);
    foreach ([$world->reader, $second] as $person) {
        $person->legalEntities()->syncWithoutDetaching([(int) $retail->id]);
    }
    $post($retail, 'registrations', ['kind' => 'commercial_licence', 'number' => 'EXAMPLE-3003', 'status' => 'active', 'jurisdiction_id' => $world->kuwait->id, 'authority_id' => $ministry, 'effective_from' => '2017-05-01', 'effective_on' => '2017-05-01']);
    $wound = $decide($retail, 'liquidation_commencement', 'Wind the company up', 'تصفية الشركة', ['basis' => 'The shops were sold'], $day(-60), ['decided_by_body' => 'shareholders_extraordinary']);
    $close = $post($retail, 'lifecycle/cases', ['kind' => 'dissolution', 'opened_on' => $day(-60), 'note' => 'The shops were sold']);
    $first = LegalLifecycleStage::query()->withoutLegalEntityScope()->where('legal_lifecycle_case_id', $close['id'])->orderBy('position')->value('id');
    $post($retail, "lifecycle/stages/{$first}/outcome", ['outcome' => 'done', 'settled_on' => $day(-60), 'legal_governance_act_id' => $wound]);

    $begun = $world->call($owner, 'POST', '/legal/onboarding', ['way_in' => 'without_odoo', 'name' => 'Cedarline Logistics Company W.L.L.', 'name_ar' => 'شركة خط الأرز للخدمات اللوجستية ذ.م.م', 'country_code' => 'KW', 'jurisdiction_id' => $world->kuwait->id])['data'];
    $logistics = LegalEntity::query()->withoutLegalEntityScope()->findOrFail($begun['entity']['id']);
    $say($logistics, LegalFactKey::SHAREHOLDER, ['name' => 'Example Founder', 'percentage' => '70'], '2021-04-01');
    $post($logistics, 'onboarding', ['step' => 'identity', 'state' => 'done'], 'PATCH');
    $post($logistics, 'onboarding', ['step' => 'ownership', 'state' => 'later', 'note' => 'Waiting for the other partner\'s papers'], 'PATCH');
};
