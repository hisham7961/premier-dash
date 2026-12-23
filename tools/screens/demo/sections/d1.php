<?php

declare(strict_types=1);

/*
 * The compliance modules with something in them: registers on two entities, requirements of every
 * kind of source, a breach with its clock and its draft, a sanctions list nobody published, a
 * failed control, a workflow half way through and what the law has cost.
 *
 * Every name, number, rule and list here is invented. See `legal.php`.
 */

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

return static function (LegalDemoWorld $world): void {
    (function (): void {
        /** @var LegalDemoWorld $this */
        $day = static fn (int $days): string => now('Asia/Kuwait')->addDays($days)->toDateString();
        $at = static fn (int $days, string $time = '09:30'): string => now('Asia/Kuwait')->addDays($days)->format('Y-m-d').'T'.$time.':00+03:00';

        // ── Invented rules, each named by the module it belongs to ──────────────────────────
        $activity = ['activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::ACTUAL_ACTIVITY]];
        $only = static fn (string $code): array => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => $code]];

        $packs = [
            'data_and_privacy' => ['privacy', [
                ['privacy.breach_notice', 'Tell the regulator about a breach (example)', 'إبلاغ الجهة الرقابية عن خرق (مثال)', RuleOutcome::DUE_DATE, ['anchor' => 'notice_date', 'offset_days' => 3], null],
                ['privacy.data_subject_request', 'Answer a person who asks about their data (example)', 'الرد على مَن يسأل عن بياناته (مثال)', RuleOutcome::DUE_DATE, ['anchor' => 'notice_date', 'offset_days' => 30], null],
                ['privacy.notice', 'Publish a privacy notice in Arabic (example)', 'نشر إشعار الخصوصية بالعربية (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['privacy.records', 'Keep a register of processing (example)', 'الاحتفاظ بسجل المعالجة (مثال)', RuleOutcome::APPLICABILITY, [], null],
            ]],
            'sector_specific' => ['sector', [
                ['permit.trade_licence', 'Hold a trade licence (example)', 'حيازة رخصة تجارية (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['permit.fire_safety', 'Hold a fire safety certificate for the warehouse (example)', 'حيازة شهادة سلامة من الحريق للمستودع (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['permit.health_permit', 'Hold a permit to store medical supplies (example)', 'حيازة تصريح تخزين المستلزمات الطبية (مثال)', RuleOutcome::APPLICABILITY, [], 'pharmaceuticals'],
                ['insurance.property', 'Insure the warehouse (example)', 'التأمين على المستودع (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['insurance.employer_liability', 'Insure employees at work (example)', 'التأمين على العاملين أثناء العمل (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['aml.risk_assessment', 'Assess the risk of money laundering (example)', 'تقييم مخاطر غسل الأموال (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['consumer.returns_policy', 'Publish how a purchase can be returned (example)', 'نشر طريقة إرجاع المشتريات (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['consumer.price_display', 'Show the full price before a purchase (example)', 'إظهار السعر الكامل قبل الشراء (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['consumer.renewal_notice', 'Tell a subscriber before a subscription renews (example)', 'إبلاغ المشترك قبل تجديد اشتراكه (مثال)', RuleOutcome::APPLICABILITY, [], null],
            ]],
            'governance_and_filings' => ['governance', [
                ['kyc.document.identity', 'Hold an identity document for each owner (example)', 'الاحتفاظ بمستند هوية لكل مالك (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['kyc.document.ownership_chart', 'Hold a chart of who owns the business (example)', 'الاحتفاظ بمخطط ملكية المنشأة (مثال)', RuleOutcome::APPLICABILITY, [], null],
            ]],
            'accounting_and_audit' => ['einvoice', [
                ['e_invoicing.mandate', 'Issue invoices in an electronic format (example)', 'إصدار الفواتير بصيغة إلكترونية (مثال)', RuleOutcome::APPLICABILITY, [], null],
                ['e_invoicing.field.buyer_tax_number', 'Show the buyer\'s tax number on an invoice (example)', 'إظهار الرقم الضريبي للمشتري في الفاتورة (مثال)', RuleOutcome::APPLICABILITY, [], null],
            ]],
            'employment' => ['employment', [
                ['labour.work_permit', 'Keep every work permit valid (example)', 'إبقاء كل تصاريح العمل سارية (مثال)', RuleOutcome::APPLICABILITY, [], null],
            ]],
        ];

        foreach ([[$this->kuwait, 'KW'], [$this->emirates, 'AE']] as [$place, $code]) {
            foreach ($packs as $topic => [$pack, $rules]) {
                foreach ($rules as $i => [$key, $title, $titleAr, $kind, $outcome, $for]) {
                    $version = $this->approvedRule(
                        $place, $kind, $outcome, key: $key, packCode: $code.'.'.$pack, topic: $topic,
                        expression: $for === null ? ['always' => true] : $only($for),
                        inputs: $for === null ? [] : $activity,
                        publish: $i === count($rules) - 1,
                    );
                    LegalRule::query()->whereKey($version->legal_rule_id)->update(['title' => $title, 'title_ar' => $titleAr]);
                }
            }
        }

        // ── How a person writes, and how a second one agrees ────────────────────────────────
        $on = fn (LegalEntity $entity) => fn (string $path, array $body = [], string $method = 'POST'): array => $this->call(
            $this->owner, $method, "/legal/entities/{$entity->id}/{$path}", $body,
        )['data'] ?? [];

        $file = function (string $path, array $fields, string $name, string $content): array {
            app()->forgetScopedInstances();
            foreach (Route::getRoutes()->getRoutes() as $route) {
                $route->flushController();
            }
            $temporary = tempnam(sys_get_temp_dir(), 'demo');
            file_put_contents($temporary, $content);
            Auth::forgetGuards();
            Auth::guard('sanctum')->setUser($this->owner);
            $request = Request::create('/api/v1'.$path.'?companies=all', 'POST', $fields, files: ['file' => new UploadedFile($temporary, $name, null, null, true)], server: ['HTTP_ACCEPT' => 'application/json']);
            $request->setUserResolver(fn () => $this->owner);
            $response = app()->handle($request);

            if ($response->getStatusCode() >= 400) {
                throw new RuntimeException("{$path} answered {$response->getStatusCode()}: ".$response->getContent());
            }

            return json_decode((string) $response->getContent(), true)['data'];
        };

        $agree = function (int $approval): void {
            $this->scopeTo($this->second());
            [, $problems] = app(ApprovalGate::class)->approve(
                $approval, $this->second(), (string) Approval::query()->findOrFail($approval)->payload_digest, null, 'Example reviewer',
            );
            self::assertSame([], $problems, 'approve');
        };

        $trading = $this->entities['trading'];
        $gulf = $this->entities['emirates'];

        // Only a confirmed activity reaches the rules written for it.
        $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/facts", [
            'fact_key' => LegalFactKey::ACTUAL_ACTIVITY, 'value' => ['label' => 'Medical supplies', 'code' => 'pharmaceuticals'],
            'provenance' => LegalFactKey::VERIFIED, 'effective_from' => '2024-01-01',
        ]);
        // Two markets somebody confirmed, one with rules and one nobody has looked into, and one only typed in.
        foreach ([['AE', LegalFactKey::VERIFIED], ['DE', LegalFactKey::VERIFIED], ['OM', LegalFactKey::ASSERTED]] as [$market, $known]) {
            $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/facts", [
                'fact_key' => LegalFactKey::MARKET, 'value' => ['country' => $market], 'provenance' => $known, 'effective_from' => '2025-01-01',
            ]);
        }
        $this->fact($trading, LegalFactKey::DIRECTOR, ['name' => 'Example Director One']);
        $this->fact($trading, LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, ['name' => 'Example Shareholder One', 'percentage' => 60]);

        foreach ([$trading, $gulf] as $entity) {
            $on($entity)('compliance-requirements/derivation');
        }

        $write = $on($trading);
        $paper = fn (string $title, string $titleAr, string $class, array $more = []): int => (int) $file(
            "/legal/entities/{$trading->id}/documents",
            ['title' => $title, 'title_ar' => $titleAr, 'classification' => $class, ...$more],
            'example.txt', "Example document. Nothing in it is real.\n{$title}\n",
        )['id'];
        $record = fn (string $kind, ?string $label, ?string $labelAr, array $fields, array $more = []): int => (int) $write('compliance-records', [
            'kind' => $kind, ...($label === null ? [] : ['label' => $label, 'label_ar' => $labelAr]), 'fields' => $fields, 'owner_user_id' => $this->owner->id, ...$more,
        ])['id'];

        $licence = $paper('Trade licence 2026', 'الرخصة التجارية 2026', 'commercial_licence', ['expires_on' => $day(41), 'expiry_provenance' => 'asserted']);
        $policy = $paper('Warehouse all-risks policy', 'وثيقة تأمين المستودع ضد جميع الأخطار', 'contract');
        $agreement = $paper('Hosting agreement', 'اتفاقية الاستضافة', 'contract');
        $payments = $paper('Merchant services agreement', 'اتفاقية خدمات التجار', 'contract');
        $mandate = $paper('Bank mandate, March 2026', 'تفويض البنك، مارس 2026', 'bank_document');

        // ── Permits, cover, people at work, marks ───────────────────────────────────────────
        $record('permit', 'Trade licence', 'الرخصة التجارية', ['permit_type' => 'trade_licence', 'permit_number' => 'EXAMPLE-TL-1001', 'covers' => 'General trading and contracting', 'starts_on' => $day(-324), 'ends_on' => $day(41), 'due_on' => $day(11)], ['jurisdiction_id' => $this->kuwait->id, 'legal_document_id' => $licence]);
        $record('permit', 'Fire safety certificate for the Shuwaikh warehouse and its two annexes', 'شهادة السلامة من الحريق لمستودع الشويخ وملحقيه', ['permit_type' => 'fire_safety', 'permit_number' => 'EXAMPLE-FS-77', 'covers' => 'Warehouse and two annexes', 'starts_on' => $day(-380), 'ends_on' => $day(-15)], ['jurisdiction_id' => $this->kuwait->id]);
        $record('insurance_policy', 'Warehouse, all risks', 'المستودع، جميع الأخطار', ['cover_type' => 'property', 'insurer' => 'Example Gulf Insurance Company', 'policy_number' => 'EXAMPLE-P-2026-0098', 'insured_sum' => ['amount' => '1250000.000', 'currency' => 'KWD'], 'premium' => ['amount' => '4187.500', 'currency' => 'KWD'], 'exclusions' => 'Flood below ground level. Stock held for others.', 'starts_on' => $day(-300), 'ends_on' => $day(65)], ['jurisdiction_id' => $this->kuwait->id, 'legal_document_id' => $policy]);
        foreach ([['work_permit', 'Example Employee One', 'EXAMPLE-WP-1', 25], ['work_permit', 'Example Employee Two', 'EXAMPLE-WP-2', -6], ['residence', 'Example Employee One', 'EXAMPLE-RS-1', 210]] as [$type, $name, $number, $ends]) {
            $record('workforce_document', null, null, ['document_type' => $type, 'person_name' => $name, 'document_number' => $number, 'starts_on' => $day($ends - 365), 'ends_on' => $day($ends)], ['retain_until' => $day($ends + 1825)]);
        }
        $record('ip_asset', 'Cedarline word mark', 'العلامة اللفظية لخط الأرز', ['asset_type' => 'trademark', 'registration_number' => 'EXAMPLE-TM-5561', 'registration_state' => 'registered', 'classes' => ['5', '10', '35'], 'held_as' => 'owner', 'starts_on' => $day(-3300), 'ends_on' => $day(350), 'due_on' => $day(170)], ['jurisdiction_id' => $this->kuwait->id]);
        $record('ip_asset', 'cedarline.example', 'cedarline.example', ['asset_type' => 'domain', 'registration_state' => 'registered', 'held_as' => 'owner', 'starts_on' => $day(-700), 'ends_on' => $day(30)]);
        $record('customs_declaration', 'Syringes, October shipment', 'محاقن، شحنة أكتوبر', ['direction' => 'import', 'declaration_number' => 'EXAMPLE-CD-3321', 'classification_code' => '9018.31', 'goods' => 'Disposable syringes', 'origin' => 'DE', 'customs_value' => ['amount' => '18250.750', 'currency' => 'KWD'], 'duty' => ['amount' => '912.538', 'currency' => 'KWD'], 'duty_status' => 'owed', 'due_on' => $day(12), 'starts_on' => $day(-60)], ['jurisdiction_id' => $this->kuwait->id]);

        // ── People the bank asks about, and what money laundering rules ask for ─────────────
        $party = $record('kyc_party', null, null, ['party_role' => 'beneficial_owner', 'party_kind' => 'person', 'party_name' => 'Example Shareholder One', 'identity_number' => 'EXAMPLE-ID-1', 'documents_held' => ['identity', 'address'], 'ends_on' => $day(120), 'review_on' => $day(45)], ['retain_until' => $day(2200)]);
        $agree((int) $write("compliance-records/{$party}/decision-request", ['note' => 'Identity checked against the original.'])['decided']['approval_id']);
        $record('aml_risk_assessment', 'Risk assessment 2026', 'تقييم المخاطر 2026', ['scope' => 'Wholesale of medical supplies to clinics and pharmacies.', 'overall' => 'medium', 'measures' => 'Cash is not accepted above 500 KWD. New customers are identified before the first delivery.', 'starts_on' => $day(-200), 'review_on' => $day(165)]);

        // ── Contracts ───────────────────────────────────────────────────────────────────────
        $lease = $record('contract', 'Shuwaikh warehouse lease', 'عقد إيجار مستودع الشويخ', ['contract_type' => 'lease', 'parties' => ['Example Real Estate Company'], 'value' => ['amount' => '3200.000', 'currency' => 'KWD'], 'value_basis' => 'monthly', 'governing_law' => 'Kuwait', 'starts_on' => $day(-660), 'ends_on' => $day(70), 'renewal' => 'by_agreement', 'due_on' => $day(-5), 'premises' => 'Shuwaikh Industrial, block 1'], ['jurisdiction_id' => $this->kuwait->id, 'retain_until' => $day(1900)]);
        $record('contract_obligation', 'Tell the landlord whether we stay', 'إخطار المؤجر بالبقاء أو المغادرة', ['obligation_type' => 'notice', 'owed_by' => 'us', 'wording' => 'The tenant gives notice in writing no later than seventy-five days before the term ends.', 'due_on' => $day(-5)], ['parent_record_id' => $lease]);
        $record('contract_obligation', 'Rent goes up with a new term', 'زيادة الإيجار مع مدة جديدة', ['obligation_type' => 'payment', 'owed_by' => 'us', 'wording' => 'On renewal the rent rises by five per cent.', 'due_on' => $day(70)], ['parent_record_id' => $lease, 'provenance' => 'extracted', 'citation' => 'Clause 7', 'confidence' => 0.61]);
        $record('contract', 'Merchant services', 'خدمات التجار', ['contract_type' => 'service', 'parties' => ['Example Payments Company'], 'value' => ['amount' => '960.000', 'currency' => 'KWD'], 'value_basis' => 'yearly', 'starts_on' => $day(-400), 'open_ended' => true, 'renewal' => 'automatic'], ['legal_document_id' => $payments, 'retain_until' => $day(1900)]);

        // ── Privacy ─────────────────────────────────────────────────────────────────────────
        $residency = $record('residency_record', 'Customer orders stay in the Gulf', 'طلبات العملاء تبقى في الخليج', ['required_places' => ['GCC'], 'actual_place' => 'DE', 'asked_by' => 'contract', 'asked_by_reference' => 'Clinic framework agreement, clause 14', 'starts_on' => $day(-300)]);
        $dpa = $record('processing_agreement', 'Processing agreement with the hosting company', 'اتفاقية معالجة البيانات مع شركة الاستضافة', ['counterparty' => 'Example Cloud GmbH', 'role' => 'processor', 'signed_version' => '3.1', 'starts_on' => $day(-400), 'ends_on' => $day(-35), 'subprocessors' => ['Example Backup Ltd'], 'audit_right' => true, 'assistance_duty' => true], ['legal_document_id' => $agreement, 'retain_until' => $day(1900)]);
        $hosting = $record('service_dependency', 'Cloud hosting for the online shop', 'الاستضافة السحابية للمتجر الإلكتروني', ['provider' => 'Example Cloud GmbH', 'service_kind' => 'hosting', 'role' => 'processor', 'data_categories' => ['identity', 'contact', 'purchases'], 'hosting_region' => 'DE', 'agreement' => [$dpa], 'residency' => [$residency]]);
        $record('service_dependency', 'Payment gateway', 'بوابة الدفع', ['provider' => 'Example Payments Company', 'service_kind' => 'payment', 'role' => 'controller', 'data_categories' => ['financial', 'identity'], 'hosting_region' => 'KW']);
        $record('data_transfer', 'Support desk abroad', 'مكتب دعم في الخارج', ['destination' => 'IN', 'importer' => [$hosting], 'data_categories' => ['contact', 'purchases'], 'mechanism' => 'unknown', 'starts_on' => $day(-90)]);
        $record('processing_activity', 'Selling to customers', 'البيع للعملاء', ['purpose' => 'Take an order, deliver it and settle it.', 'lawful_basis' => 'contract', 'data_categories' => ['identity', 'contact', 'purchases', 'financial'], 'subject_categories' => ['customers'], 'sensitivity' => 'confidential', 'kept_for' => 'Ten years after the last order', 'recipients' => ['Example Couriers'], 'services' => [$hosting], 'starts_on' => $day(-800)]);
        $record('processing_activity', 'Newsletter', 'النشرة البريدية', ['purpose' => 'Tell subscribers about offers.', 'data_categories' => ['contact'], 'subject_categories' => ['customers', 'visitors'], 'sensitivity' => 'internal', 'starts_on' => $day(-500)]);
        $record('data_subject_request', null, null, ['request_type' => 'access', 'received_at' => $at(-24), 'channel' => 'email', 'person_name' => 'Example Customer', 'person_contact' => 'customer@example.test', 'request_text' => 'Please send me everything you hold about me.', 'jurisdictions' => [$this->kuwait->id]], ['retain_until' => $day(700)]);
        $breach = $record('breach', 'Lost laptop', 'فقدان حاسوب محمول', ['detected_at' => $at(-3, '17:10'), 'aware_at' => $at(-2, '08:05'), 'data_categories' => ['contact', 'purchases'], 'severity' => 'medium', 'effect' => ['confidentiality'], 'containment' => 'Remote access withdrawn. The disk is encrypted.', 'jurisdictions' => [$this->kuwait->id]], ['retain_until' => $day(900)]);
        $write("compliance-records/{$breach}/notices", ['purpose' => 'authority_notice', 'language' => 'ar', 'recipient' => 'الجهة الرقابية (مثال)', 'body' => "إلى الجهة المختصة:\n\nفُقد حاسوب محمول يخص أحد موظفينا. القرص مشفَّر، وقد أُوقف الوصول عن بُعد. لم يُحصَ بعد عدد الأشخاص المعنيين.\n\nسنوافيكم بالعدد فور معرفته."]);

        // ── What the platforms, contracts and the business itself ask for ───────────────────
        $by = fn (string $module, string $class, string $title, string $titleAr, array $more): int => (int) $write('compliance-requirements', [
            'module_key' => $module, 'source_class' => $class, 'title' => $title, 'title_ar' => $titleAr, 'owner_user_id' => $this->owner->id, ...$more,
        ])['id'];
        $by('privacy', 'contract', 'Tell the clinic group within one day of an incident', 'إبلاغ مجموعة العيادات خلال يوم من أي حادث', ['counterparty' => 'Example Clinic Group', 'agreement_document_id' => $payments, 'clause' => '9.3', 'due_on' => $day(4)]);
        $house = $by('privacy', 'internal_policy', 'Review who can open customer files every quarter', 'مراجعة مَن يمكنه فتح ملفات العملاء كل ربع سنة', ['approved_by_name' => 'Example Director One', 'approved_on' => $day(-250), 'next_review_on' => $day(20)]);
        $by('privacy', 'guidance', 'Test the breach plan once a year', 'تجربة خطة الخرق مرة في السنة', ['issuer' => 'Example standards body']);
        $write("compliance-requirements/{$house}/assessments", ['outcome' => 'met', 'assessed_on' => $day(-10), 'note' => 'Access list of the first quarter compared with the staff list.', 'document_ids' => [$mandate]]);

        // ── The technology registers ────────────────────────────────────────────────────────
        $record('security_certification', 'Information security certificate of the hosting company', 'شهادة أمن المعلومات لشركة الاستضافة', ['standard' => 'Example standard 27001', 'certificate_number' => 'EXAMPLE-C-9', 'issuer' => 'Example Certification Body', 'scope' => 'Data centre and support', 'starts_on' => $day(-1100), 'ends_on' => $day(-4)]);
        $record('security_assessment', 'Penetration test of the shop', 'اختبار اختراق المتجر', ['assessment_kind' => 'penetration_test', 'assessed_by' => 'Example Security Lab', 'starts_on' => $day(-140), 'review_on' => $day(225), 'open_findings' => 2, 'outcome' => 'Two findings of medium severity are still open.']);
        $record('ai_system', 'Answers drafted for customer questions', 'مسودات ردود على أسئلة العملاء', ['purpose' => 'Draft an answer that a person reads and sends.', 'provider' => 'Example Model Company', 'our_role' => 'uses', 'autonomy' => 'suggests', 'data_categories' => ['contact', 'purchases'], 'sensitivity' => 'confidential', 'oversight' => 'Customer service lead', 'people_told' => false, 'review_on' => $day(60)]);
        $record('software_licence', 'Accounting seats', 'مقاعد المحاسبة', ['licensor' => 'Example Software House', 'product' => 'Example Ledger', 'licence_type' => 'subscription', 'metric' => 'seats', 'entitled' => 10, 'deployed' => 13, 'counted_on' => $day(-20), 'annual_cost' => ['amount' => '1450.000', 'currency' => 'KWD'], 'starts_on' => $day(-345), 'ends_on' => $day(20)]);
        $record('software_component', 'Label printing library', 'مكتبة طباعة الملصقات', ['component' => 'example-labels', 'component_version' => '4.2.0', 'spdx_id' => 'GPL-3.0-only', 'distribution' => 'proprietary_distributed']);
        foreach ([['ar', '4', 'Privacy policy in Arabic', 'سياسة الخصوصية بالعربية'], ['en', '3', 'Privacy policy in English', 'سياسة الخصوصية بالإنجليزية']] as [$locale, $number, $name, $arabic]) {
            $record('published_policy', $name, $arabic, ['policy_type' => 'privacy', 'locale' => $locale, 'version_label' => $number, 'location' => "https://shop.example.test/{$locale}/privacy", 'approved_by' => 'Example Director One', 'jurisdictions' => [$this->kuwait->id], 'starts_on' => $day(-120), 'review_on' => $day(245)]);
        }
        $account = $record('platform_account', 'Developer account', 'حساب المطورين', ['platform' => 'apple', 'account_type' => 'organisation', 'agreement_version' => '2026-05', 'starts_on' => $day(-320), 'ends_on' => $day(45)]);
        $app = $record('platform_app', 'Cedarline Shop', 'متجر خط الأرز', ['bundle_id' => 'test.example.cedarline.shop', 'live_state' => 'live', 'checked_on' => $day(-9), 'uses_ai' => false, 'for_children' => false, 'review_on' => $day(80)], ['parent_record_id' => $account]);
        $record('platform_permission', 'Precise location', 'الموقع الدقيق', ['scope' => 'Precise location while the app is open', 'obligation' => 'Say why before asking, and work without it.', 'document' => 'Example review guideline 5.1', 'retrieved_on' => $day(-30), 'review_on' => $day(60)], ['parent_record_id' => $app]);
        $by('platform_rules', 'platform_rule', 'Keep the app\'s privacy label the same as the policy', 'مطابقة ملصق خصوصية التطبيق للسياسة', ['platform' => 'apple', 'document_reference' => 'Example guideline 5.1.1', 'document_title' => 'Example review guidelines', 'document_version' => '2026-10', 'document_retrieved_on' => $day(-30), 'compliance_record_id' => $app, 'due_on' => $day(30)]);
        $record('digital_service', 'Online shop in Kuwait', 'المتجر الإلكتروني في الكويت', ['service_type' => 'online_shop', 'starts_on' => $day(-800)], ['jurisdiction_id' => $this->kuwait->id]);
        $record('digital_agreement', 'Checkout', 'إتمام الشراء', ['acceptance' => 'click', 'proof_kept' => ['text_version', 'time', 'account'], 'review_on' => $day(200)]);

        // ── Names beside a list nobody published ────────────────────────────────────────────
        $file('/legal/sanctions-lists', ['list_key' => 'example.list', 'publisher' => 'Example Council', 'publisher_ar' => 'مجلس تجريبي', 'published_on' => $day(-6)], 'list.csv',
            "reference,name,aliases,type\nEX-1,Example Sharholder Won,,person\nEX-2,Atlantis Shipping House,Atlantis House;بيت أطلانتس للشحن,organisation\nEX-3,Somebody Else,,person\n");
        $write('sanctions-runs', ['everybody_on_file' => true]);
        $write('sanctions-runs', ['subject_kind' => 'counterparty', 'subject_label' => 'Atlantis Shiping House Co.']);

        // ── Controls ────────────────────────────────────────────────────────────────────────
        $pay = (int) $write('internal-controls', ['control_key' => 'PAY-1', 'title' => 'Two people release a payment', 'title_ar' => 'شخصان لإطلاق كل دفعة', 'objective' => 'No payment leaves on one signature.', 'required_evidence' => ['Bank mandate', 'Payment log of the period'], 'test_frequency' => 'quarterly', 'owner_user_id' => $this->owner->id])['id'];
        $write("internal-controls/{$pay}/tests", ['result' => 'effective', 'period_start' => $day(-190), 'period_end' => $day(-100), 'examined' => ['Payment log of the period'], 'document_ids' => [$mandate]]);
        $failed = $write("internal-controls/{$pay}/tests", ['result' => 'ineffective', 'period_start' => $day(-99), 'period_end' => $day(-10), 'examined' => ['Payment log of the period'], 'severity' => 'high', 'notes' => 'Three payments in November carry one name twice.']);
        $write('internal-controls/exceptions/'.$failed['exceptions'][0]['id'], ['remediation_plan' => 'Remove the second token from the accountant and issue it to the finance manager.', 'target_date' => $day(12)], 'PATCH');
        $write('internal-controls', ['control_key' => 'STK-1', 'title' => 'Count high-value stock every month', 'title_ar' => 'جرد البضاعة عالية القيمة كل شهر', 'test_frequency' => 'monthly']);
        $record('interest_declaration', null, null, ['interest_type' => 'supplier_link', 'person_name' => 'Example Employee Three', 'details' => 'A relative owns a quarter of a courier we use.', 'measures' => 'Takes no part in choosing couriers.', 'starts_on' => $day(-80), 'review_on' => $day(285)], ['retain_until' => $day(1900)]);
        $record('gift_entry', null, null, ['direction' => 'refused', 'person_name' => 'Example Employee Two', 'other_party' => 'Example Couriers', 'public_official' => false, 'what' => 'Weekend stay', 'worth' => ['amount' => '180.000', 'currency' => 'KWD'], 'starts_on' => $day(-40)], ['retain_until' => $day(1900)]);

        // ── A workflow half way through ─────────────────────────────────────────────────────
        $flow = (int) $write('compliance-workflows', ['title' => 'Quarter end, before the return is prepared', 'title_ar' => 'نهاية الربع، قبل إعداد الإقرار', 'module_key' => 'compliance_workflows', 'steps' => [
            ['title' => 'Reconcile the tax accounts', 'title_ar' => 'مطابقة الحسابات الضريبية', 'due_offset_days' => 3, 'evidence_wanted' => 'The reconciled ledger'],
            ['title' => 'Agree the figures', 'title_ar' => 'إقرار الأرقام', 'due_offset_days' => 6, 'needs_approval' => true],
            ['title' => 'Hand the file to the accountant', 'title_ar' => 'تسليم الملف إلى المحاسب', 'due_offset_days' => 9],
        ]])['id'];
        $return = LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $trading->id)->where('obligation_key', 'like', '%:vat.return')->value('id');
        $run = $write("compliance-workflows/{$flow}/runs", ['legal_obligation_id' => $return]);
        $write('compliance-workflows/run-steps/'.$run['steps'][0]['id'].'/evidence', ['legal_document_id' => $mandate]);
        $write('compliance-workflows/run-steps/'.$run['steps'][0]['id'].'/completion', ['note' => 'Reconciled to the fils.']);

        // ── What it has cost ────────────────────────────────────────────────────────────────
        foreach (['advisor_fee' => [[-310, '650.000'], [-250, '650.000'], [-190, '700.000'], [-128, '650.000'], [-70, '725.500'], [-12, '700.000']], 'renewal_fee' => [[-324, '320.000'], [-60, '45.250']]] as $category => $spent) {
            foreach ($spent as [$when, $amount]) {
                $write('legal-cost-entries', ['category' => $category, 'state' => 'incurred', 'amount' => $amount, 'currency' => 'KWD', 'on_date' => $day($when)]);
            }
        }
        $write('legal-cost-entries', ['category' => 'renewal_fee', 'state' => 'committed', 'amount' => '320.000', 'currency' => 'KWD', 'on_date' => $day(41), 'description' => 'Renewal of the trade licence', 'description_ar' => 'تجديد الرخصة التجارية']);

        // The first entity's record has gaps in it, so nothing can be said about the months ahead.
        // The second has a cost in every one of ten months, so something can.
        foreach (['2100.00', '2100.00', '2250.00', '2100.00', '2400.00', '2400.00', '2350.00', '2500.00', '2450.00', '2600.00'] as $i => $amount) {
            $on($gulf)('legal-cost-entries', ['category' => 'advisor_fee', 'state' => 'incurred', 'amount' => $amount, 'currency' => 'AED', 'on_date' => now('Asia/Kuwait')->startOfMonth()->subMonths(10 - $i)->addDays(8)->toDateString()]);
        }

        // The second entity keeps a little, so that changing entity changes the page.
        $on($gulf)('compliance-records', ['kind' => 'permit', 'label' => 'Free zone licence', 'label_ar' => 'رخصة المنطقة الحرة', 'jurisdiction_id' => $this->emirates->id, 'fields' => ['permit_type' => 'trade_licence', 'permit_number' => 'EXAMPLE-FZ-9', 'covers' => 'Wholesale of medical supplies', 'starts_on' => $day(-200), 'ends_on' => $day(165)]]);

        // One question about both, kept on the first one's page.
        $write('compliance-reports/saved', ['name' => 'What both companies have to renew', 'dataset' => 'dates', 'columns' => ['due_on', 'event', 'title', 'days_left'], 'entities' => [$trading->id, $gulf->id]]);
    })->call($world);
};
