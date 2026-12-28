<?php

declare(strict_types=1);

/*
 * Products and their markets, what a business does, and what crosses a border.
 *
 * Every rule, number, company and person here is invented. The two companies of the demo mirror are
 * given each other as a contact and a few documents, because no generated mirror has a business that
 * trades with itself.
 */

use App\Domain\Legal\Obligations\ObligationEngine;
use App\Models\Company;
use App\Models\CountryPackVersion;
use App\Models\LegalEntityFact;
use App\Models\LegalRule;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

return static function (LegalDemoWorld $world): void {
    $owner = $world->owner;
    $second = $world->second();
    $trading = (int) $world->entities['trading']->id;
    $emirates = (int) $world->entities['emirates']->id;
    [$kwd, $aed] = Company::query()->withoutGlobalScopes()->orderBy('id')->get()->all();
    $kuwait = (int) $world->kuwait->id;
    $uae = (int) $world->emirates->id;

    $post = static fn (string $path, array $body = []): array => $world->call($owner, 'POST', '/legal/'.$path, $body);
    $patch = static fn (string $path, array $body = []): array => $world->call($owner, 'PATCH', '/legal/'.$path, $body);

    // An approval, decided by a second person on what they were shown.
    $decide = static function (int $id) use ($world, $second): int {
        $asked = $world->call($second, 'GET', "/legal/approvals/{$id}")['data'];
        $world->call($second, 'POST', "/legal/approvals/{$id}/approval", ['seen_digest' => $asked['payload_digest'], 'qualification' => 'Example adviser']);

        return $id;
    };

    /*
     * ── Rules ─────────────────────────────────────────────────────────────────────────────
     * One pack for each topic in each place. Two other sections write on the same two topics, so
     * these are left open for them, under the names they use.
     */
    $titles = [];
    $codes = [];
    $rules = static function ($place, string $topic, string $pack, array $list) use ($world, &$titles, &$codes): array {
        $versions = [];
        $codes[] = $code = $place->code.'.'.$pack;

        foreach ($list as [$key, $kind, $outcome, $title, $titleAr, $more]) {
            $key = strtolower((string) $place->code).'.'.$key;
            $titles[$key] = [$title, $titleAr];
            $versions[$key] = (int) Closure::bind(fn () => $this->approvedRule($place, $kind, $outcome, ...[
                'key' => $key, 'packCode' => $code, 'topic' => $topic, 'publish' => false, ...$more,
            ])->id, $world, LegalDemoWorld::class)();
        }

        return $versions;
    };

    $asked = static fn (string $subject, string $requirement, ?string $names = null, array $more = []): array => array_filter(
        ['subject' => $subject, 'requirement' => $requirement, 'names' => $names, ...$more], static fn ($value): bool => $value !== null,
    );
    $does = static fn (string ...$codes): array => [
        'expression' => ['any_in' => ['input' => 'activities', 'values' => $codes]],
        'inputs' => ['activities' => ['type' => 'string', 'source' => 'fact', 'fact_key' => 'actual_activity', 'reads' => 'set']],
    ];

    $sector = $rules($world->kuwait, 'sector_specific', 'sector', [
        ['product.registration', 'product_requirement', $asked('registration', 'required'), 'Registration before marketing (example)', 'التسجيل قبل التسويق (مثال)', []],
        ['product.certificate', 'product_requirement', $asked('site_certificate', 'required', 'EXAMPLE-GMP'), 'Certified manufacturing site (example)', 'موقع تصنيع معتمد (مثال)', []],
        ['product.importer', 'product_requirement', $asked('party', 'required', 'authorised_representative'), 'A local representative (example)', 'ممثِّل محلي (مثال)', []],
        ['product.language', 'product_requirement', $asked('label_language', 'required', 'ar'), 'Arabic on the label (example)', 'العربية على الملصق (مثال)', []],
        ['product.batch', 'product_requirement', $asked('label_element', 'required', 'batch_number'), 'Batch number on the label (example)', 'رقم التشغيلة على الملصق (مثال)', []],
        ['product.fragrance', 'product_requirement', $asked('ingredient', 'restricted', 'Example fragrance', ['limit' => '1', 'unit' => 'percent']), 'Fragrance limit (example)', 'حد العطر (مثال)', []],
        ['product.claims', 'product_requirement', $asked('claim', 'requires_substantiation', 'kills germs'), 'Claims about germs (example)', 'ادعاءات قتل الجراثيم (مثال)', []],
        ['product.sheet', 'product_requirement', $asked('safety_document', 'required', 'safety_data_sheet'), 'Safety data sheet (example)', 'بيانات السلامة (مثال)', []],
        ['product.quota', 'product_requirement', $asked('import', 'quota'), 'Import quota (example)', 'حصة استيراد (مثال)', []],
        ['trade.return', 'filing_requirement', ['form' => 'EXAMPLE-IMPORTER-RETURN', 'frequency' => 'quarter'], 'Importer’s quarterly return (example)', 'إقرار المستورد الربعي (مثال)', $does('import_export', 'wholesale')],
        ['trade.return.supplements', 'filing_requirement', ['form' => 'EXAMPLE-IMPORTER-RETURN', 'frequency' => 'quarter'], 'Importer’s return, supplements annex (example)', 'إقرار المستورد، ملحق المكمّلات (مثال)', $does('food_supplements')],
        ['supplements.records', 'record_keeping', ['years' => 5, 'from' => 'period_end', 'scope' => 'Batches of food supplements'], 'Supplement register (example)', 'سجل المكمّلات (مثال)', $does('food_supplements')],
        ['stock.declaration', 'filing_requirement', ['form' => 'EXAMPLE-STOCK', 'frequency' => 'year'], 'Yearly stock declaration (example)', 'بيان المخزون السنوي (مثال)', []],
        ['stock.declaration.exempt', 'exemption', ['scope' => 'Businesses that import what they sell', 'full' => true], 'Importers are exempt from the stock declaration (example)', 'إعفاء المستوردين من بيان المخزون (مثال)', $does('import_export')],
    ]);
    $rules($world->emirates, 'sector_specific', 'sector', [
        ['product.registration', 'product_requirement', $asked('registration', 'required'), 'Registration before marketing (example)', 'التسجيل قبل التسويق (مثال)', []],
        ['product.claims', 'product_requirement', $asked('claim', 'prohibited', 'kills germs'), 'Claims about germs (example)', 'ادعاءات قتل الجراثيم (مثال)', []],
        ['trade.return', 'filing_requirement', ['form' => 'EXAMPLE-TRADER-RETURN', 'frequency' => 'year'], 'Trader’s yearly return (example)', 'إقرار التاجر السنوي (مثال)', $does('trading', 'ecommerce')],
    ]);

    $of = static fn (string $kind): array => [
        'expression' => ['compare' => ['input' => 'kind', 'op' => '=', 'value' => $kind]],
        'inputs' => ['kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'supply_kind']],
    ];
    $people = [
        'expression' => ['compare' => ['input' => 'people', 'op' => '>=', 'value' => '3']],
        'inputs' => ['people' => ['type' => 'integer', 'source' => 'record', 'record_key' => 'personnel_count']],
    ];
    $arriving = [
        'expression' => ['all' => [
            ['compare' => ['input' => 'kind', 'op' => '=', 'value' => 'goods']],
            ['compare' => ['input' => 'to', 'op' => '=', 'value' => 'AE']],
        ]],
        'inputs' => [
            'kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'supply_kind'],
            'to' => ['type' => 'country_code', 'source' => 'record', 'record_key' => 'destination_country'],
        ],
    ];
    $treats = static fn (string $question, string $answer, ?string $names = null): array => array_filter(
        ['question' => $question, 'answer' => $answer, 'names' => $names], static fn ($value): bool => $value !== null,
    );
    $treatments = static fn (array $establishment): array => [
        ['supply.goods', 'cross_border_treatment', $treats('place_of_supply', 'dispatch_country'), 'Goods: where they leave from (example)', 'السلع: من حيث تُشحن (مثال)', $of('goods')],
        ['customs.papers', 'cross_border_treatment', $treats('customs_and_origin', 'document_required', 'EXAMPLE-ORIGIN'), 'Certificate of origin (example)', 'شهادة منشأ (مثال)', $of('goods')],
        ['pricing.file', 'cross_border_treatment', $treats('transfer_pricing', 'documentation_required'), 'A file for related-party prices (example)', 'ملف لأسعار الأطراف المرتبطة (مثال)', []],
        ...$establishment,
    ];
    $rules($world->kuwait, 'customs_and_trade', 'customs_and_trade', $treatments([
        // Said of goods alone, so what this law makes of a service sold under a number abroad stays open.
        ['sales.abroad', 'cross_border_treatment', $treats('sale_under_a_registration_abroad', 'leaves_the_home_base'), 'Goods sold under a number abroad (example)', 'السلع المبيعة تحت تسجيل في الخارج (مثال)', $of('goods')],
    ]));
    $rules($world->emirates, 'customs_and_trade', 'customs_and_trade', $treatments([
        ['presence.people', 'cross_border_treatment', $treats('permanent_establishment', 'exposure_indicated'), 'People working there (example)', 'عاملون في البلد (مثال)', $people],
        // Asked of whoever sends goods there, so a business of another country owes it too.
        ['arrivals.return', 'filing_requirement', ['form' => 'EXAMPLE-ARRIVALS', 'frequency' => 'quarter'], 'Return of goods sent there (example)', 'إقرار السلع المرسَلة إلى البلد (مثال)', $arriving],
    ]));

    foreach ($titles as $key => [$title, $titleAr]) {
        LegalRule::query()->where('key', $key)->update(['title' => $title, 'title_ar' => $titleAr]);
    }
    // One return asked for by two rules, and one that a third rule lets somebody off.
    foreach (['kw.trade.return' => ['kw.trade.return.supplements'], 'kw.stock.declaration' => ['kw.stock.declaration.exempt']] as $identity => $others) {
        LegalRule::query()->whereIn('key', [$identity, ...$others])->update(['obligation_identity' => $identity]);
    }

    $world->afterwards[] = static function () use ($world, $owner, $trading, $emirates, $kwd, $aed, $kuwait, $uae, $post, $patch, $decide, $sector, &$codes): void {
        // Whichever nobody closed is closed here, so that this section also stands by itself. One
        // that a later version has replaced was closed long ago.
        $open = CountryPackVersion::query()->with('pack.jurisdiction')->whereHas('pack', fn ($pack) => $pack->whereIn('code', $codes)
            ->whereDoesntHave('versions', fn ($version) => $version->where('status', CountryPackVersion::ACTIVE)))->get();
        foreach ($open as $version) {
            Closure::bind(fn () => $this->publishPackVersion($version), $world, LegalDemoWorld::class)();
        }

        /*
         * ── What each business does ───────────────────────────────────────────────────────────
         */
        $practice = static function (int $entity, string $kind, array $what, ?string $checked = 'An example inspection report.') use ($post): void {
            $fact = (int) $post("entities/{$entity}/activities", ['kind' => $kind, 'effective_from' => '2025-01-01', ...$what])['data']['id'];

            if ($checked !== null) {
                $post("entities/{$entity}/activities/{$fact}/confirmation", ['checked_against' => $checked]);
            }
        };
        foreach (['trading', 'import_export'] as $code) {
            $practice($trading, 'licensed_activity', ['code' => $code, 'authority' => 'Example ministry']);
            $practice($trading, 'actual_activity', ['code' => $code]);
        }
        $practice($trading, 'licensed_activity', ['code' => 'services', 'authority' => 'Example ministry']);
        $practice($trading, 'actual_activity', ['code' => 'food_supplements']);
        // Another section may have put this market on record already, and it is on record once.
        if (! LegalEntityFact::query()->withoutGlobalScopes()->where('legal_entity_id', $trading)->where('fact_key', 'market')->where('value->country', 'AE')->exists()) {
            $practice($trading, 'market', ['country' => 'AE']);
        }
        $practice($trading, 'actual_activity', ['code' => 'ecommerce'], null);
        $practice($emirates, 'licensed_activity', ['code' => 'trading', 'authority' => 'Example free zone']);
        $practice($emirates, 'actual_activity', ['code' => 'trading']);

        /*
         * ── Products ──────────────────────────────────────────────────────────────────────────
         */
        $product = static fn (string $code): int => (int) Product::query()->withoutGlobalScopes()->where('default_code', $code)->value('id');
        $authority = [];
        foreach ([$kuwait, $uae] as $place) {
            $authority[$place] = (int) $post("jurisdictions/{$place}/authorities", [
                'code' => 'EXAMPLE-HEALTH', 'kind' => 'regulator', 'name' => 'Example health authority', 'name_ar' => 'هيئة صحية (مثال)',
            ])['data']['id'];
        }
        $here = ['legal_entity_id' => $trading, 'company_id' => (int) $kwd->id];
        $file = static fn (string $code, int $market, string $role = 'importer'): int => (int) $post("products/{$product($code)}/files", [
            ...$here, 'jurisdiction_id' => $market, 'role' => $role,
        ])['data']['id'];
        $paper = static function (int $file, int $market, string $status, array $dates, string $kind = 'market_registration') use ($post, $patch, $authority): void {
            $patch("product-files/{$file}", ['research_state' => 'researched', 'notes' => 'Read in the example register.', 'notes_ar' => 'قُرئ في السجل (مثال).']);
            $post("product-files/{$file}/documents", [
                'kind' => $kind, 'status' => $status, 'number' => 'EXAMPLE-REG-'.$file, 'authority_id' => $authority[$market],
                'holder_name' => 'Example registration holder', ...$dates,
            ]);
        };
        $in = static fn (int $days): string => now()->addDays($days)->toDateString();
        $granted = static fn (int $until): array => ['submitted_on' => '2025-01-15', 'decided_on' => '2025-03-01', 'effective_from' => '2025-03-01', 'expires_on' => now()->addDays($until)->toDateString()];

        // The one with everything on its file.
        $sanitiser = $product('CRS-0134');
        foreach ([
            [[['name' => 'Ethanol', 'identifier' => '64-17-5', 'purpose' => 'Antiseptic', 'percentage' => '70'], ['name' => 'Water', 'percentage' => '27.5'], ['name' => 'Example fragrance', 'purpose' => 'Fragrance', 'percentage' => '2.5']], null],
            [[['name' => 'Ethanol', 'identifier' => '64-17-5', 'purpose' => 'Antiseptic', 'percentage' => '70'], ['name' => 'Water', 'percentage' => '29.2'], ['name' => 'Example fragrance', 'purpose' => 'Fragrance', 'percentage' => '0.8']], 'Less fragrance, to come under the limit.'],
        ] as [$ingredients, $reason]) {
            $formulation = (int) $post("products/{$sanitiser}/formulations", [...$here, 'ingredients' => $ingredients, 'reason' => $reason])['data']['id'];
        }
        $main = $file('CRS-0134', $kuwait);
        $patch("product-files/{$main}", [
            'classification_scheme' => 'EXAMPLE', 'classification_code' => 'EX-3808',
            'classification_source_version_id' => (int) DB::table('legal_source_versions')->where('status', 'accepted')->min('id'),
        ]);
        $maker = $post("entities/{$trading}/product-parties", ['company_id' => $kwd->id, 'name' => 'Example Manufacturing GmbH', 'country_code' => 'DE', 'registration_number' => 'EXAMPLE-HRB-1'])['data'];
        $agent = $post("entities/{$trading}/product-parties", ['company_id' => $kwd->id, 'name' => 'Example Representative W.L.L.', 'country_code' => 'KW'])['data'];
        $site = $post("product-parties/{$maker['id']}/sites", ['name' => 'Example plant 2', 'country_code' => 'DE'])['data']['sites'][0];
        $certificate = $post("product-sites/{$site['id']}/certificates", [
            'kind' => 'good_manufacturing_practice', 'standard_reference' => 'EXAMPLE-GMP', 'number' => 'EXAMPLE-GMP-77', 'issued_by' => 'Example certifier',
            'issued_on' => '2024-06-01', 'expires_on' => $in(58),
        ])['data'];
        $post("product-files/{$main}/parties", ['product_party_id' => $maker['id'], 'role' => 'manufacturer', 'product_site_id' => $site['id'], 'effective_from' => '2025-01-01']);
        $post("product-files/{$main}/parties", ['product_party_id' => $agent['id'], 'role' => 'authorised_representative', 'effective_from' => '2025-01-01']);
        $post("product-files/{$main}/site-certificates", ['product_site_certificate_id' => $certificate['id'], 'note' => 'The annex lists this product.']);
        $post("product-files/{$main}/labels", [
            'language' => 'en', 'elements' => ['product_name', 'ingredients', 'net_quantity', 'expiry_date', 'batch_number', 'warnings'],
            'text' => 'Crescent Hand Sanitiser. Kills germs. Keep away from flame.', 'product_formulation_id' => $formulation,
        ]);
        $paper($main, $kuwait, 'approved', [...$granted(420), 'granted_for_formulation_id' => $formulation, 'granted_for_label_version' => 1]);
        $post("product-files/{$main}/safety-documents", ['kind' => 'safety_data_sheet', 'title' => 'Safety data sheet, second edition', 'reviewed_by' => 'Example assessor', 'reviewed_on' => '2025-02-01', 'review_due_on' => $in(-20)]);
        $post("product-files/{$main}/import-restrictions", ['kind' => 'quota', 'legal_rule_version_id' => $sector['kw.product.quota'], 'summary' => 'Up to 20,000 bottles a year', 'summary_ar' => 'حتى 20,000 عبوة في السنة', 'quota_quantity' => '20000', 'quota_unit' => 'bottles', 'effective_from' => '2026-01-01']);
        $claim = (int) $post("products/{$sanitiser}/claims", [...$here, 'text' => 'Kills germs in 30 seconds', 'text_ar' => 'يقتل الجراثيم في 30 ثانية'])['data']['id'];
        $post("products/{$sanitiser}/claims", [...$here, 'text' => 'Gentle on the skin', 'text_ar' => 'لطيف على البشرة']);
        $abroad = $file('CRS-0134', $uae, 'distributor');
        $suggested = $post("product-files/{$main}/claims/{$claim}/verdicts", ['verdict' => 'requires_substantiation', 'legal_rule_version_id' => $sector['kw.product.claims'], 'reasoning' => 'The rule names these words.'])['data'];
        $verdict = (int) collect($suggested['claims'])->firstWhere('claim_id', $claim)['suggested'][0]['id'];
        $approval = $decide((int) $post("product-files/{$main}/verdicts/{$verdict}/decision-request")['data']['approval_id']);
        $post("product-files/{$main}/verdicts/{$verdict}/approve", ['approval_id' => $approval]);

        // One in each of the other states a reader may meet.
        $paper($abroad, $uae, 'submitted', ['submitted_on' => $in(-40)]);
        $soon = $file('NRD-0119', $kuwait);
        $paper($soon, $kuwait, 'approved', $granted(33));
        $patch('product-files/'.$file('NRD-0119', $uae), ['research_state' => 'no_registration_required', 'notes' => 'Listed as exempt in the example register.', 'notes_ar' => 'مُدرج معفى في السجل (مثال).']);
        $paper($file('VTL-0101', $kuwait), $kuwait, 'suspended', [...$granted(300)]);
        $paper($file('ORN-0186', $kuwait), $kuwait, 'approved', $granted(-12));
        $paper($file('MDR-0156', $kuwait), $kuwait, 'approved', $granted(700));
        $paper($file('MDR-0156', $uae), $uae, 'approved', $granted(80));
        $file('ZNT-0172', $kuwait);

        // A complaint, and what was done about it.
        // Which goods lie there by the batch follows from the day the business is invented on. Where these do not, the first that do are taken.
        $kit = $product('ORN-0178');
        $batches = DB::table('inventory_lots')->orderBy('name');
        $kit = (clone $batches)->where('product_id', $kit)->exists() ? $kit : (int) (clone $batches)->value('product_id');
        $lot = (string) $batches->where('product_id', $kit)->value('name');
        $event = (int) $post('product-adverse-events', [
            ...$here, 'product_id' => $kit, 'jurisdiction_id' => $kuwait, 'reported_on' => $in(-9), 'occurred_on' => $in(-12), 'source' => 'healthcare_professional',
            'severity' => 'serious', 'batch' => $lot, 'reporter_name' => 'Example Clinic', 'reporter_contact' => 'example@example.test',
            'patient_description' => 'An invented patient', 'narrative' => 'An invented account of what happened.',
        ])['data']['id'];
        $patch("product-adverse-events/{$event}", ['state' => 'under_assessment']);
        $post('product-adverse-events', [...$here, 'product_id' => $sanitiser, 'reported_on' => $in(-3), 'source' => 'consumer', 'severity' => 'not_serious']);
        $recall = (int) $post('product-recalls', [
            ...$here, 'product_id' => $kit, 'kind' => 'recall', 'title' => 'False negatives in one batch', 'reason' => 'An invented reason: a clinic reported results that could not be repeated.',
            'product_adverse_event_id' => $event, 'jurisdiction_ids' => [$kuwait], 'batches' => [$lot],
        ])['data']['id'];
        $patch("product-recalls/{$recall}", ['state' => 'investigating', 'note' => 'The batch is held back while it is tested.']);
        $post("product-recalls/{$recall}/tasks", ['title' => 'Hold the remaining stock of the batch', 'responsible_user_id' => $owner->id, 'target_on' => $in(2)]);
        $post("product-recalls/{$recall}/texts", ['audience' => 'customers', 'language' => 'en', 'body' => 'Please stop using batch '.$lot.' and keep it aside. (An example, not a real notice.)']);

        /*
         * ── The two companies as each other’s contact, with a few documents between them ──────
         */
        $stamps = ['synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $next = 990_000;
        $contact = static function (Company $of, string $name, string $country) use (&$next, $stamps): array {
            $id = ++$next;

            return [(int) DB::table('partners')->insertGetId([
                'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'commercial_partner_odoo_id' => $id, 'company_id' => $of->id, 'name' => $name,
                'display_name' => $name, 'is_company' => true, 'is_customer' => true, 'is_supplier' => true, 'country_code' => $country, 'active' => true, ...$stamps,
            ]), $id, $name];
        };
        $document = static function (Company $of, array $with, string $type, string $on, string $total, ?string $ref = null, string $currency = 'KWD') use (&$next, $stamps): array {
            $id = ++$next;
            $name = ($type === 'in_invoice' ? 'BILL' : 'INV').'/EX/'.$id;

            return [(int) DB::table('invoices')->insertGetId([
                'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => $name, 'move_type' => $type, 'state' => 'posted',
                'payment_state' => 'not_paid', 'partner_id' => $with[0], 'partner_odoo_id' => $with[1], 'commercial_partner_odoo_id' => $with[1], 'partner_name' => $with[2],
                'invoice_date' => $on, 'date' => $on, 'currency_code' => $currency, 'amount_untaxed' => $total, 'amount_tax' => '0', 'amount_total' => $total,
                'amount_residual' => $total, 'company_currency_code' => $of->currency_code, 'ref' => $ref, ...$stamps,
            ]), $name];
        };
        $sister = $contact($kwd, 'Cedarline Trading FZ-LLC', 'AE');
        $parent = $contact($aed, 'Cedarline Medical Supplies Trading Company W.L.L.', 'KW');
        $sold = [];
        foreach ([['2026-10-08', '4200.000'], ['2026-11-05', '3150.500'], ['2026-11-26', '1980.000'], ['2026-12-10', '2750.000']] as $index => [$on, $total]) {
            $sold[] = $document($kwd, $sister, 'out_invoice', $on, $total);
            if ($index < 3) {
                $document($aed, $parent, 'in_invoice', $on, $index === 2 ? '1890.000' : $total, $sold[$index][1]);
            }
        }
        $fee = $document($kwd, $sister, 'in_invoice', '2026-10-31', '600.000');
        foreach ([[$kwd, $sister, 'inbound', '2026-11-20'], [$aed, $parent, 'outbound', '2026-11-20']] as [$of, $with, $way, $on]) {
            $id = ++$next;
            DB::table('payments')->insert([
                'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'PAY/EX/'.$id, 'payment_type' => $way,
                'partner_type' => 'customer', 'partner_id' => $with[0], 'partner_odoo_id' => $with[1], 'partner_name' => $with[2], 'state' => 'paid', 'date' => $on,
                'amount' => '4200', 'currency_code' => 'KWD', 'company_currency_code' => $of->currency_code, ...$stamps,
            ]);
        }

        /*
         * ── Across borders ────────────────────────────────────────────────────────────────────
         */
        $abroadTo = static fn (int $company): array => DB::table('invoices')->join('partners', 'partners.id', '=', 'invoices.partner_id')
            ->where('invoices.company_id', $company)->where('invoices.move_type', 'out_invoice')->where('invoices.state', 'posted')
            ->where('invoices.invoice_date', '>=', '2026-10-01')->where('partners.country_code', 'AE')->orderBy('invoices.id')->limit(6)->pluck('invoices.id')->all();
        foreach ([...array_slice($abroadTo((int) $kwd->id), 0, 3), $sold[1][0]] as $index => $invoice) {
            if ($index < 3) {
                $post("entities/{$trading}/crossings/documents/{$invoice}/description", [
                    'supply_kind' => 'goods', 'supplier_country' => 'KW', 'customer_country' => 'AE', 'dispatch_country' => 'KW', 'destination_country' => $index === 2 ? null : 'AE', 'customer_is_a_business' => true,
                    ...($index === 0 ? ['place_of_supply_country' => 'AE'] : []),
                ]);
            }
            $post("entities/{$trading}/crossings/documents/{$invoice}/determination");
        }
        // The same customers were advised as well, and no approved rule speaks of a service.
        foreach (array_slice($abroadTo((int) $kwd->id), 3, 2) as $invoice) {
            $post("entities/{$trading}/crossings/documents/{$invoice}/description", [
                'supply_kind' => 'service', 'supplier_country' => 'KW', 'customer_country' => 'AE', 'place_of_supply_country' => 'AE', 'customer_is_a_business' => true,
            ]);
        }
        $post("entities/{$trading}/crossings/classes", [
            'record_kind' => 'data_transfer', 'transaction_class' => 'Customer records kept with a hosting provider', 'supplier_country' => 'KW', 'destination_country' => 'DE',
            'storage_country' => 'DE', 'data_category' => 'personal', 'effective_from' => '2026-01-01',
        ]);
        $post("entities/{$trading}/crossings/classifications", ['product_id' => $product('CRS-0134'), 'kind' => 'goods', 'basis' => 'A bottled product that is shipped.', 'effective_from' => '2026-01-01']);

        $presence = $post("entities/{$trading}/presences", ['jurisdiction_id' => $uae, 'kind' => 'personnel', 'description' => 'Sales team in Dubai', 'personnel_count' => 4, 'days_present' => 190, 'agent_concludes_contracts' => true, 'effective_from' => '2026-02-01'])['data'];
        $post("entities/{$trading}/presences", ['jurisdiction_id' => $uae, 'kind' => 'warehouse', 'description' => 'Rented shelf space', 'has_premises' => true, 'effective_from' => '2026-05-01']);
        $post("entities/{$trading}/presences/determination", ['jurisdiction_id' => $uae]);

        $party = static fn (int $entity, array $what): int => (int) $post("entities/{$entity}/related-parties", ['basis' => 'common_ownership', 'effective_from' => '2025-01-01', ...$what])['data']['id'];
        $fz = $party($trading, ['name' => 'Cedarline Trading FZ-LLC', 'partner_id' => $sister[0], 'counterparty_legal_entity_id' => $emirates]);
        $party($emirates, ['name' => 'Cedarline Medical Supplies Trading Company W.L.L.', 'partner_id' => $parent[0], 'counterparty_legal_entity_id' => $trading]);
        $holding = $party($trading, ['name' => 'Cedarline Holding Company K.S.C.C.', 'basis' => 'control', 'counterparty_legal_entity_id' => (int) $world->entities['holding']->id]);
        $link = $post('intercompany-links', ['legal_entity_id' => $trading, 'counterparty_legal_entity_id' => $emirates, 'purpose' => 'Agree the balances before the year end.'])['data'];
        $post("intercompany-links/{$link['id']}/approval", ['approval_id' => $decide((int) $link['approval_id'])]);
        $residency = $post("entities/{$trading}/related-parties/{$fz}/facts", ['kind' => 'tax_residency', 'country_code' => 'AE', 'effective_from' => '2026-01-01'])['data']['facts'][0]['id'];
        $post("entities/{$trading}/related-parties/{$fz}/facts/{$residency}/confirmation", ['checked_against' => 'An example certificate of residence.']);

        $agree = static fn (array $terms): int => (int) $post("entities/{$trading}/arrangements", ['currency_code' => 'KWD', 'effective_from' => '2026-01-01', ...$terms])['data']['id'];
        $loan = $agree(['kind' => 'loan', 'related_party_id' => $holding, 'our_side' => 'receiver', 'title' => 'Working capital loan', 'principal' => '120000', 'annual_rate_percent' => '4.5', 'day_count' => 'actual_365', 'drawn_on' => '2026-01-15']);
        $post("entities/{$trading}/arrangements/{$loan}/entries", ['kind' => 'repayment', 'entry_on' => '2026-07-01', 'amount' => '20000']);
        $royalty = $agree(['kind' => 'royalty', 'related_party_id' => $fz, 'our_side' => 'receiver', 'title' => 'Use of the Cedarline name', 'covers' => 'The name and the marks, in Kuwait.', 'price_basis' => 'share_of_revenue', 'price_rate_percent' => '2']);
        $post("entities/{$trading}/arrangements/{$royalty}/entries", ['kind' => 'price_base', 'entry_on' => '2026-09-30', 'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'amount' => '48500']);
        $post("entities/{$trading}/arrangements/{$royalty}/evidence", ['purpose' => 'invoice', 'side' => 'ours', 'what' => 'invoice', 'id' => $fee[0]]);
        $post("entities/{$trading}/arrangements/{$royalty}/withholding", ['paid_on' => '2026-10-31', 'gross' => '970']);
        $agree(['kind' => 'shared_expense', 'related_party_id' => $fz, 'our_side' => 'provider', 'title' => 'Shared office costs', 'allocation_basis' => 'headcount']);

        /*
         * ── An invented treaty, and why a price is fair ───────────────────────────────────────
         */
        $treaty = (int) $post('treaties', ['code' => 'EXAMPLE-KW-AE', 'title' => 'Example agreement between Kuwait and the Emirates', 'title_ar' => 'اتفاقية بين الكويت والإمارات (مثال)', 'jurisdiction_ids' => [$kuwait, $uae]])['data']['id'];
        $accepted = (int) DB::table('legal_source_versions')->where('status', 'accepted')->max('id');
        foreach ([['2020-01-01', '5', true], ['2027-01-01', '4', false]] as [$from, $rate, $inForce]) {
            $version = (int) $post("treaties/{$treaty}/versions", [
                'version_label' => 'Example '.substr($from, 0, 4), 'legal_source_version_id' => $accepted, 'effective_from' => $from, 'relief_method' => 'credit', 'relief_article' => '23',
                'rates' => [['payment_kind' => 'royalty', 'article' => '12', 'rate_percent' => $rate, 'requires_beneficial_owner' => true], ['payment_kind' => 'dividend', 'article' => '10', 'rate_percent' => '0', 'minimum_shareholding_percent' => '25', 'requires_beneficial_owner' => true]],
            ])['data']['id'];
            if ($inForce) {
                $post("treaties/{$treaty}/versions/{$version}/verification");
                $asked = (int) $post("treaties/{$treaty}/versions/{$version}/activation-request")['data']['approval_id'];
                $post("treaties/{$treaty}/versions/{$version}/activation", ['approval_id' => $decide($asked)]);
            }
        }
        $post("entities/{$trading}/transfer-pricing", [
            'related_party_id' => $fz, 'category' => 'goods', 'period_from' => '2026-10-01', 'period_to' => '2026-12-31', 'method' => 'comparable_uncontrolled_price', 'tested_party' => 'ours',
            'method_reason' => 'The same goods are sold to customers nobody is related to.', 'range_unit' => 'percent', 'range_low' => '18', 'range_high' => '26', 'tested_result' => '22',
            'conclusion' => 'The margin falls inside the range of comparable sales.', 'benchmark_source' => 'An invented study, for this example only.',
        ]);

        // What all of the above brings, which a nightly job works out in the product.
        foreach (['trading', 'emirates'] as $name) {
            app(ObligationEngine::class)->evaluateEntity($world->entities[$name]->refresh());
        }
    };
};
