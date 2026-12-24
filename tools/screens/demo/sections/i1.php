<?php

declare(strict_types=1);

/*
 * The tax centre: registrations, what is owed and paid, credits, provisions, results with a loss,
 * and the questions of residence, nexus and a treaty.
 *
 * Every law, number, authority and figure here is made up, and round enough to check by hand. The
 * reliefs begin with the current quarter, so that no return another section handed in moves.
 */

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\UsClassification;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

return static function (LegalDemoWorld $world): void {
    (function (): void {
        /** @var LegalDemoWorld $this */
        foreach (['api', 'exports'] as $limited) {
            RateLimiter::for($limited, static fn (): Limit => Limit::none());
        }

        $today = BusinessTime::today();
        $trading = $this->entities['trading'];
        $gulf = $this->entities['emirates'];
        $day = static fn (int $days): string => $today->addDays($days)->toDateString();

        // ── What the invented law says ──────────────────────────────────────────────────────

        /** One pack per place, in force since 2020: a loss looks back further than a rate. */
        $law = function (Jurisdiction $place, array $rules): void {
            $code = $place->code.'.tax_details';
            [$pack, $problems] = app(CountryPackRegistry::class)->createPack([
                'jurisdiction_id' => $place->id, 'topic' => 'sales_tax', 'code' => $code, 'title' => 'Tax details (example)', 'title_ar' => 'تفاصيل ضريبية (مثال)',
            ], $this->ruleCurator());
            self::assertSame([], $problems, 'pack '.$code);
            /** @var CountryPack $pack */
            [, $problems] = app(CountryPackRegistry::class)->recordVersion($pack, ['version_label' => '2026.01', 'effective_from' => '2020-01-01'], $this->ruleCurator());
            self::assertSame([], $problems, 'version '.$code);

            foreach ($rules as $at => [$key, $kind, $outcome, $title, $titleAr, $more]) {
                $rule = $this->approvedRule($place, $kind, $outcome, ...[
                    'key' => $key, 'packCode' => $code, 'topic' => 'sales_tax', 'effectiveFrom' => '2020-01-01', 'publish' => $at === array_key_last($rules), ...$more,
                ]);
                LegalRule::query()->whereKey($rule->legal_rule_id)->update(['title' => $title, 'title_ar' => $titleAr]);
            }
        };
        $treats = static fn (string $question, string $answer): array => ['question' => $question, 'answer' => $answer];
        $reads = static fn (string $input, string $op, mixed $value, array $from): array => [
            'expression' => ['compare' => ['input' => $input, 'op' => $op, 'value' => $value]], 'inputs' => [$input => $from],
        ];
        $sale = static fn (string $type, string $key): array => ['type' => $type, 'source' => 'sale', 'sale_key' => $key];
        $quarter = $today->startOfQuarter()->toDateString();

        $law($this->kuwait, [
            ['tax.late_payment', RuleOutcome::PENALTY, ['rate' => '2', 'unit' => 'percent', 'per' => 'month', 'part_period' => 'counts_in_full', 'cap' => '10', 'basis' => 'unpaid_tax', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_PAYMENT],
                'Tax on sales paid late (example)', 'التأخر في سداد ضريبة المبيعات (مثال)', []],
            ['tax.late_return', RuleOutcome::PENALTY, ['amount' => '50', 'unit' => 'currency:KWD', 'per' => 'month', 'cap' => '200', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_FILING],
                'Return of tax on sales handed in late (example)', 'التأخر في تقديم إقرار ضريبة المبيعات (مثال)', []],
            ['tax.exports', RuleOutcome::EXEMPTION, ['scope' => 'Sales to customers in another country (example)', 'full' => true, 'treatment' => 'zero_rated', 'tax' => TaxType::VAT],
                'Sales abroad are zero-rated (example)', 'المبيعات إلى الخارج بنسبة الصفر (مثال)', ['effectiveFrom' => $quarter, ...$reads('customer', '!=', 'KW', $sale('country_code', 'customer_country'))]],
            ['tax.basic_nutrition', RuleOutcome::EXEMPTION, ['scope' => 'Nutrition supplies sold at the example health counter', 'full' => true, 'treatment' => 'exempt', 'tax' => TaxType::VAT],
                'Nutrition supplies are exempt (example)', 'إعفاء مستلزمات التغذية (مثال)', ['effectiveFrom' => $quarter, 'expression' => ['all' => [
                    ['compare' => ['input' => 'goods', 'op' => '=', 'value' => 'Nutrition / Supplements']], ['compare' => ['input' => 'position', 'op' => '=', 'value' => 'Example health counter']],
                ]], 'inputs' => ['goods' => $sale('string', 'product_category'), 'position' => $sale('string', 'fiscal_position')]]],
            ['tax.losses', RuleOutcome::LOSS_RELIEF, ['tax' => TaxType::CORPORATE_INCOME, 'carry_forward' => 'years', 'carry_forward_years' => 4, 'cap' => '60', 'unit' => 'percent'],
                'Losses carried forward (example)', 'ترحيل الخسائر (مثال)', []],
            ['tax.residence', RuleOutcome::CROSS_BORDER_TREATMENT, $treats(CrossBorderVocabulary::RESIDENCE, 'residence_indicated'),
                'Companies formed in the country are resident (example)', 'الشركات المؤسسة في البلد مقيمة فيه (مثال)', []],
        ]);
        $law($this->emirates, [
            ['tax.residence', RuleOutcome::CROSS_BORDER_TREATMENT, $treats(CrossBorderVocabulary::RESIDENCE, 'no_residence_indicated'),
                'Companies managed from elsewhere are not resident (example)', 'الشركات المدارة من الخارج غير مقيمة (مثال)', []],
            ['tax.nexus', RuleOutcome::CROSS_BORDER_TREATMENT, $treats(CrossBorderVocabulary::ECONOMIC_NEXUS, 'nexus_indicated'),
                'More than three people there make a taxable presence (example)', 'وجود أكثر من ثلاثة أشخاص يُنشئ صلة ضريبية (مثال)', $reads('staff', '>', 3, ['type' => 'integer', 'source' => 'fact', 'fact_key' => 'employee_count'])],
            ['tax.late_payment', RuleOutcome::PENALTY, ['rate' => '1', 'unit' => 'percent', 'per' => 'month', 'part_period' => 'counts_in_full', 'cap' => '6', 'basis' => 'unpaid_tax', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_PAYMENT],
                'Tax on sales paid late (example)', 'التأخر في سداد ضريبة المبيعات (مثال)', []],
        ]);

        // ── Who writes, and who decides ─────────────────────────────────────────────────────

        $clerk = $this->person('Example tax accountant', 'tax.accountant@example.test', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_MANAGE_ENTITIES,
            Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::REPORTS_VIEW, Permissions::REPORTS_VIEW_COMBINED, Permissions::REPORTS_EXPORT,
            Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_MANAGE_REGISTRATIONS,
            Permissions::TAX_PREPARE_CALCULATIONS, Permissions::TAX_PREPARE_RETURNS, Permissions::TAX_EXPORT,
        ]);
        $clerk->legalEntities()->sync(array_map(static fn (LegalEntity $one): int => (int) $one->id, array_values($this->entities)));
        /** Somebody who has just typed their password. */
        $sure = static function (User $who): User {
            $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
            $token?->forceFill(['reauth_confirmed_at' => now()])->save();

            return $who->withAccessToken($token);
        };
        $as = fn (User $who) => fn (string $path, array $body = [], string $method = 'POST'): array => $this->call($sure($who), $method, '/legal/'.$path, $body)['data'] ?? [];
        [$write, $decide] = [$as($clerk), $as($this->owner)];
        $agreed = function (int $approval) use ($decide): int {
            $seen = (string) DB::table('approvals')->where('id', $approval)->value('payload_digest');
            $decide("approvals/{$approval}/approval", ['seen_digest' => $seen, 'qualification' => 'Example chartered accountant']);

            return $approval;
        };
        $paper = function (LegalEntity $entity, string $title, string $titleAr) use ($write): int {
            $path = (string) tempnam(sys_get_temp_dir(), 'i1');
            file_put_contents($path, "%PDF-1.4\n% {$title}\n%%EOF");

            return (int) $write("entities/{$entity->id}/documents", [
                'file' => new UploadedFile($path, 'example-'.md5($title).'.pdf', 'application/pdf', null, true),
                'classification' => 'government_correspondence', 'title' => $title, 'title_ar' => $titleAr,
            ])['id'];
        };

        // ── Registrations. Kuwait's own number is the profile's to record ───────────────────

        $register = static fn (LegalEntity $entity, array $said): array => $write("entities/{$entity->id}/registrations", ['status' => 'active', ...$said]);
        // One for a tax counts once a second person has agreed. Two are agreed to, and one goes on waiting.
        $counts = static function (LegalEntity $entity, array $said) use ($register, $agreed): void {
            $register($entity, $said);
            $agreed((int) DB::table('approvals')->where('operation', ApprovalOperation::TAX_REGISTRATION_CHANGE)->where('status', 'pending')->max('id'));
        };
        $counts($trading, ['kind' => 'vat', 'number' => 'EXAMPLE-AE-4410', 'jurisdiction_id' => $this->emirates->id, 'registered_on' => '2025-02-10', 'effective_from' => '2025-03-01']);
        $register($trading, ['kind' => 'corporate_tax', 'number' => 'EXAMPLE-CT-7781', 'jurisdiction_id' => $this->kuwait->id, 'registered_on' => '2024-01-15', 'effective_from' => '2024-01-01']);
        $counts($gulf, ['kind' => 'vat', 'number' => 'EXAMPLE-AE-9920', 'jurisdiction_id' => $this->emirates->id, 'registered_on' => '2019-10-20', 'effective_from' => '2019-11-01']);

        // ── The registers beside the books ──────────────────────────────────────────────────

        $entry = static fn (string $register, array $said) => (int) $write("entities/{$trading->id}/{$register}", [
            'jurisdiction_id' => $said['at'], 'tax_type' => TaxType::CORPORATE_INCOME, 'period_from' => $said['from'], 'period_to' => $said['to'], 'currency_code' => 'KWD', ...$said['with'],
        ])['id'];
        $carry = static function (string $register, int $id) use ($write, $decide, $agreed): int {
            $approval = $agreed((int) $write("{$register}/{$id}/approval")['approval_id']);
            $decide("{$register}/{$id}/approve", ['approval_id' => $approval]);

            return $id;
        };
        $kw = (int) $this->kuwait->id;
        $why = static fn (string $english, string $arabic): array => ['basis' => $english, 'basis_ar' => $arabic];
        $may = static fn (string $says, string $english, string $arabic, ?string $proof = null): array => array_filter([
            'eligibility' => $says, 'eligibility_basis' => $english, 'eligibility_basis_ar' => $arabic, 'evidence_kind' => $proof, 'evidence_reference' => $proof === null ? null : 'EXAMPLE-CERT-12',
        ]);

        $year = static fn (int $of): array => ['at' => $kw, 'from' => "{$of}-01-01", 'to' => "{$of}-12-31"];
        foreach ([2023 => '-48000', 2024 => '30000', 2025 => '60000'] as $of => $result) {
            $carry('tax-period-results', $entry('tax-period-results', [...$year($of), 'with' => [
                'result' => $result, ...$why("Taken from the example accounts of {$of}, after the adjustments listed there.", "مأخوذة من حسابات {$of} (مثال) بعد التعديلات المدرجة فيها."),
            ]]));
        }

        $carry('tax-provisions', $entry('tax-provisions', [...$year(2025), 'with' => ['amount' => '4680', ...$why('Nine per cent of the profit left after the losses of 2023 (example).', 'تسعة في المئة من الربح المتبقي بعد خسائر 2023 (مثال).')]]));
        $wrong = $carry('tax-provisions', $entry('tax-provisions', ['at' => $kw, 'from' => '2024-01-01', 'to' => '2024-06-30', 'with' => ['amount' => '1200', ...$why('Entered for half a year where the tax is for a whole one (example).', 'أُدخل عن نصف سنة والضريبة عن سنة كاملة (مثال).')]]));
        $off = $agreed((int) $write("tax-provisions/{$wrong}/release-approval", ['reason' => 'The period was entered as half a year. It should be the whole of 2024.'])['approval_id']);
        $decide("tax-provisions/{$wrong}/release", ['approval_id' => $off]);
        $entry('tax-provisions', [...$year(2024), 'with' => ['amount' => '1080', ...$why('Nine per cent of the profit of 2024 less the loss of 2023 (example).', 'تسعة في المئة من ربح 2024 بعد طرح خسارة 2023 (مثال).')]]);

        $carry('tax-credits', $entry('tax-credits', [...$year(2025), 'with' => ['amount' => '1250', ...$may('eligible', 'Tax the example customer withheld and paid over, with its certificate.', 'ضريبة استقطعها العميل (مثال) وورّدها، ومعها شهادتها.', 'withholding_certificate')]]));
        $waiting = $entry('tax-credits', [...$year(2024), 'with' => ['amount' => '640', ...$may('uncertain', 'The certificate names another company of the group. The adviser has been asked.', 'الشهادة باسم شركة أخرى في المجموعة، وسُئل المستشار عنها.')]]);
        $write("tax-credits/{$waiting}/approval");
        $entry('tax-credits', [...$year(2023), 'with' => ['amount' => '310', ...$may('uncertain', 'Found in the example ledger with no certificate beside it.', 'وُجد في الدفتر (مثال) بلا شهادة.')]]);

        // ── Paid, asked back, and in the books ──────────────────────────────────────────────

        $last = $today->startOfQuarter()->subQuarter();
        $of = static fn (int $company, int $place, $begins): array => [
            'company_id' => $company, 'jurisdiction_id' => $place, 'tax' => TaxType::VAT, 'period_from' => $begins->toDateString(), 'period_to' => $begins->endOfQuarter()->toDateString(),
        ];
        [$kwd, $aed] = DB::table('companies')->orderBy('id')->pluck('id')->map(intval(...))->all();
        $ae = (int) $this->emirates->id;
        $receipt = $paper($trading, 'Receipt of the example tax authority', 'إيصال هيئة الضرائب (مثال)');
        $write("entities/{$trading->id}/tax-payments", [...$of($kwd, $kw, $last), 'amount' => '12500', 'currency' => 'KWD', 'paid_on' => $day(-48), 'reference' => 'EXAMPLE-TT-3301', 'document_id' => $receipt]);
        $write("entities/{$trading->id}/tax-payments", [...$of($kwd, $kw, $last->subQuarter()), 'amount' => '9800', 'currency' => 'KWD', 'paid_on' => $last->addDays(24)->toDateString(), 'reference' => 'EXAMPLE-TT-2107']);
        $write("entities/{$gulf->id}/tax-payments", [...$of($aed, $ae, $last), 'amount' => '64000', 'currency' => 'AED', 'paid_on' => $day(-50), 'reference' => 'EXAMPLE-TT-5512']);

        $claim = (int) $write("entities/{$trading->id}/tax-refund-claims", [...$of($kwd, $kw, $last->subQuarter()), 'amount' => '900', 'currency' => 'KWD', 'basis' => 'The tax on two cancelled orders was declared twice (example).'])['id'];
        $write("tax-refund-claims/{$claim}/steps", ['state' => 'claimed', 'happened_on' => $day(-40), 'reference' => 'EXAMPLE-REF-81']);
        $write("tax-refund-claims/{$claim}/steps", ['state' => 'agreed', 'happened_on' => $day(-12), 'amount' => '750', 'note' => 'One of the two orders was accepted.']);

        // ── Where the companies stand ───────────────────────────────────────────────────────

        $ask = static fn (LegalEntity $entity, array $about): array => $write("entities/{$entity->id}/tax-standing", $about);
        $ask($trading, ['question' => CrossBorderVocabulary::RESIDENCE, 'jurisdiction_id' => $kw]);
        $abroad = $ask($trading, ['question' => CrossBorderVocabulary::RESIDENCE, 'jurisdiction_id' => $ae]);
        $ask($trading, ['question' => CrossBorderVocabulary::ECONOMIC_NEXUS, 'jurisdiction_id' => $ae]);
        $about = collect($abroad)->first(static fn (array $one): bool => $one['question'] === CrossBorderVocabulary::RESIDENCE && $one['about']['id'] === $ae);
        $said = ['conclusion' => CrossBorderVocabulary::NOT_ESTABLISHED, 'why' => 'The board meets in Kuwait and every decision is taken there (example).'];
        $decide("entities/{$trading->id}/tax-standing/{$about['id']}/conclusion-request", $said);

        // ── A company in a country that classifies by election ─────────────────────────────

        $states = $this->place('US', 'country', 'US', 'United States', 'الولايات المتحدة');
        $delaware = $this->place('US-DE', 'state', 'US', 'Delaware', 'ديلاوير', $states);
        $this->entities['americas'] = $americas = $this->entity([
            'name' => 'Cedarline Americas LLC', 'name_ar' => 'خط الأرز الأمريكتين ذ.م.م', 'country_code' => 'US', 'jurisdiction_id' => $delaware->id, 'entity_form' => 'LLC',
            'registration_number' => 'EXAMPLE-DE-310', 'formation_date' => '2024-05-02', 'functional_currency' => 'USD',
        ]);
        foreach ([$this->reader, $this->second(), $clerk] as $person) {
            $person->legalEntities()->syncWithoutDetaching([(int) $americas->id]);
        }
        $law($states, [
            ['tax.yearly_form', RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-FORM-A', 'frequency' => 'year', 'tax' => TaxType::CORPORATE_INCOME], 'Yearly statement of a company owned from abroad (example)', 'البيان السنوي لشركة مملوكة من الخارج (مثال)',
                $reads('classification', '=', UsClassification::FOREIGN_OWNED_DISREGARDED, ['type' => 'string', 'source' => 'fact', 'fact_key' => LegalFactKey::TAX_CLASSIFICATION])],
        ]);
    })->call($world);
};
