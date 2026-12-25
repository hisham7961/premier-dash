<?php

declare(strict_types=1);

/*
 * Risks with their penalties, cases that contest one another, expansion studies and planning
 * scenarios, on the same invented companies as `legal.php`.
 *
 * Every rule, penalty, cost, authority and name here is made up. The figures are round so that a
 * reader can check a screen by hand.
 */

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\Support\SupersedesAnApprovedRule;

return static function (LegalDemoWorld $world): void {
    (function (): void {
        /** @var LegalDemoWorld $this */

        // One process writes in seconds what a person writes in weeks. This holds for this script alone.
        foreach (['api', 'analytics'] as $limiter) {
            RateLimiter::for($limiter, static fn (): Limit => Limit::none());
        }

        $day = static fn (int $days): string => now('Asia/Kuwait')->addDays($days)->toDateString();
        $month = static fn (int $ago, int $on = 12): string => now('Asia/Kuwait')->startOfMonth()->subMonths($ago)->addDays($on - 1)->toDateString();

        $oman = $this->place('OM', 'country', 'OM', 'Oman', 'عُمان');
        $iraq = $this->place('IQ', 'country', 'IQ', 'Iraq', 'العراق');

        /*
         * One pack per subject and place is all the schema allows, and another section may have
         * written one first. Its rules are then what the screens show.
         */
        $packs = function (Jurisdiction $place, string $topic, array $rules): array {
            if (CountryPack::query()->where('jurisdiction_id', $place->id)->where('topic', $topic)->whereRelation('versions', 'status', 'active')->exists()) {
                return [];
            }

            $made = [];
            $last = array_key_last($rules);

            foreach ($rules as $key => [$title, $titleAr, $kind, $outcome, $when, $reads]) {
                $made[$key] = $this->approvedRule(
                    $place, $kind, $outcome, key: $key, packCode: $place->code.'.'.$topic, topic: $topic,
                    expression: $when ?? ['always' => true], inputs: $reads ?? [], publish: $key === $last,
                );
                LegalRule::query()->whereKey($made[$key]->legal_rule_id)->update(['title' => $title, 'title_ar' => $titleAr]);
            }

            return $made;
        };

        $is = static fn (string $input, mixed $value): array => ['compare' => ['input' => $input, 'op' => '=', 'value' => $value]];
        $told = static fn (string $input, string $type, array $more = []): array => [$input => ['type' => $type, 'source' => 'supplied', ...$more]];

        // ── What the invented law says ──────────────────────────────────────────────────────
        // The shared rules are numbered as fixtures. A screen is judged with titles a person would read.
        foreach ([
            'vat.standard' => ['Tax on sales (example)', 'ضريبة المبيعات (مثال)'],
            'vat.return.due' => ['Day the sales tax return is due (example)', 'موعد إقرار ضريبة المبيعات (مثال)'],
            'vat.return' => ['Return of tax on sales (example)', 'إقرار ضريبة المبيعات (مثال)'],
            'vat.registration' => ['Register for tax on sales (example)', 'التسجيل في ضريبة المبيعات (مثال)'],
            'withholding.services' => ['Tax withheld from payments abroad (example)', 'الضريبة المستقطعة من المدفوعات إلى الخارج (مثال)'],
            'licence.renewal' => ['Renew the trade licence (example)', 'تجديد الرخصة التجارية (مثال)'],
        ] as $key => [$title, $titleAr]) {
            LegalRule::query()->where('key', $key)->where('title', 'like', 'Fixture rule%')->update(['title' => $title, 'title_ar' => $titleAr]);
        }

        $penalties = $packs($this->kuwait, 'penalties', [
            'penalty.late_return' => ['Late return (example)', 'التأخر في تقديم الإقرار (مثال)', RuleOutcome::PENALTY, ['amount' => '100', 'unit' => 'currency:KWD', 'per' => 'month', 'cap' => '1200'], null, null],
            'penalty.unpaid_tax' => ['Tax paid late (example)', 'سداد الضريبة متأخرةً (مثال)', RuleOutcome::PENALTY, ['rate' => '2', 'unit' => 'percent', 'per' => 'month', 'basis' => 'unpaid_tax', 'part_period' => 'counts_in_full'], null, null],
        ]);

        $customs = [];

        foreach ([[$this->emirates, 'AED'], [$this->kuwait, 'KWD']] as [$place, $currency]) {
            $packs($place, 'corporate_tax', [
                'corporate_tax.small_business' => ['Relief for a small company (example)', 'إعفاء الشركة الصغيرة (مثال)', RuleOutcome::EXEMPTION, ['scope' => 'Profits of a company with fewer than ten employees (example)', 'full' => true], ['compare' => ['input' => 'headcount', 'op' => '<', 'value' => 10]], $told('headcount', 'integer')],
                'corporate_tax.standard' => ['Tax on company profit (example)', 'ضريبة أرباح الشركات (مثال)', RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'tax' => 'corporate_income', 'basis' => 'taxable_profit'], null, null],
                'corporate_tax.permanent_establishment.branch' => ['A branch is a taxable presence (example)', 'الفرع منشأة خاضعة للضريبة (مثال)', RuleOutcome::APPLICABILITY, [], $is('establishment_kind', 'branch'), $told('establishment_kind', 'string')],
            ]);
            $packs($place, 'company_formation', [
                'formation.register' => ['Enter the company in the commercial register (example)', 'قيد الشركة في السجل التجاري (مثال)', RuleOutcome::APPLICABILITY, [], $is('establishment_kind', 'subsidiary'), $told('establishment_kind', 'string')],
                'formation.register_branch' => ['Register the branch and name its manager (example)', 'قيد الفرع وتسمية مديره (مثال)', RuleOutcome::APPLICABILITY, [], $is('establishment_kind', 'branch'), $told('establishment_kind', 'string')],
                'formation.auditor' => ['Appoint an auditor within 60 days (example)', 'تعيين مدقق حسابات خلال 60 يوماً (مثال)', RuleOutcome::APPLICABILITY, [], $is('entity_form', 'WLL'), $told('entity_form', 'string')],
                'formation.records' => ['Keep the books for five years (example)', 'الاحتفاظ بالدفاتر خمس سنوات (مثال)', RuleOutcome::RECORD_KEEPING, ['years' => 5], null, null],
            ]);
            $packs($place, 'payroll_and_social', [
                'payroll.employer' => ['Employer\'s social contribution (example)', 'اشتراك صاحب العمل في التأمينات (مثال)', RuleOutcome::RATE, ['rate' => '11.5', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employer_salary'], null, null],
                'payroll.employee' => ['Employee\'s social contribution (example)', 'اشتراك الموظف في التأمينات (مثال)', RuleOutcome::RATE, ['rate' => '8', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employee_salary'], null, null],
                'payroll.register' => ['Register as an employer (example)', 'التسجيل بصفة صاحب عمل (مثال)', RuleOutcome::APPLICABILITY, [], ['compare' => ['input' => 'headcount', 'op' => '>=', 'value' => 1]], $told('headcount', 'integer')],
            ]);
            $customs[$place->code] = $packs($place, 'customs_and_trade', [
                'customs.duty.supplies' => ['Duty on medical supplies (example)', 'رسم جمركي على المستلزمات الطبية (مثال)', RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'], $is('classification_code', '3005.90'), $told('classification_code', 'string')],
                'customs.import_tax' => ['Tax charged on import (example)', 'ضريبة تُحصَّل عند الاستيراد (مثال)', RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'customs_value_plus_duty'], null, null],
            ]);
        }

        // Whose text each of them was read from: the fixture records its sources without an authority.
        foreach ([
            'company_formation' => ['registrar', 'Example Commercial Register', 'السجل التجاري (مثال)'],
            'corporate_tax' => ['tax', 'Example Tax Office', 'مكتب الضرائب (مثال)'],
            'value_added_tax' => ['tax', 'Example Tax Office', 'مكتب الضرائب (مثال)'],
            'withholding_tax' => ['tax', 'Example Tax Office', 'مكتب الضرائب (مثال)'],
            'payroll_and_social' => ['labor', 'Example Social Insurance Office', 'مكتب التأمينات (مثال)'],
            'customs_and_trade' => ['customs', 'Example Customs Office', 'مكتب الجمارك (مثال)'],
            'licensing' => ['regulator', 'Example Licensing Office', 'مكتب الترخيص (مثال)'],
        ] as $topic => [$kind, $name, $nameAr]) {
            foreach ([$this->kuwait, $this->emirates, $this->dubai] as $place) {
                $texts = LegalRuleVersion::query()
                    ->whereHas('packVersion.pack', static fn (Builder $pack): Builder => $pack->where('topic', $topic)->where('jurisdiction_id', $place->id))
                    ->with('sourceVersions')->get()
                    ->flatMap(static fn (LegalRuleVersion $version): array => $version->sourceVersions->pluck('legal_source_id')->all())->unique();

                if ($texts->isNotEmpty()) {
                    $office = LegalAuthority::query()->firstOrCreate(
                        ['jurisdiction_id' => $place->id, 'code' => 'EXAMPLE-'.strtoupper($kind)], ['kind' => $kind, 'name' => $name, 'name_ar' => $nameAr],
                    );
                    LegalSource::query()->whereNull('authority_id')->whereKey($texts)->update(['authority_id' => $office->id]);
                }
            }
        }

        // ── How a person writes, and how a second one agrees ────────────────────────────────
        $on = fn (LegalEntity $entity) => fn (string $path, array $body = [], string $method = 'POST'): array => $this->call(
            $this->owner, $method, "/legal/entities/{$entity->id}/{$path}", $body,
        )['data'] ?? [];

        $agree = function (int $approval): void {
            $this->scopeTo($this->second());
            [, $problems] = app(ApprovalGate::class)->approve(
                $approval, $this->second(), (string) Approval::query()->findOrFail($approval)->payload_digest, null, 'Example reviewer',
            );
            self::assertSame([], $problems, 'approve');
        };

        $trading = $this->entities['trading'];
        $gulf = $this->entities['emirates'];
        $write = $on($trading);

        $risk = static function (array $more) use ($day): array {
            return [
                'severity' => 'medium', 'likelihood' => 'possible', 'provenance' => 'observed', 'detected_on' => $day(-20),
                'description' => 'Example record. Nothing in it is real.', 'description_ar' => 'سجل تجريبي لا يمتّ إلى الواقع بصلة.', ...$more,
            ];
        };
        $evidence = static fn (string $kind, string $reference, string $about): array => ['kind' => $kind, 'reference' => $reference, 'description' => $about, 'provenance' => 'observed'];
        $establish = static function (int $id, string $document, bool $determined = false) use ($write): void {
            $write("risks/{$id}/promotion", ['determination' => 'established']);

            if ($determined) {
                $write("risks/{$id}/promotion", ['determination' => 'determined', 'determining_document' => $document]);
            }
        };

        // ── Risks ───────────────────────────────────────────────────────────────────────────
        $late = (int) $write('risks', $risk([
            'title' => 'The second-quarter sales tax return was filed after its legal date',
            'title_ar' => 'قُدِّم إقرار ضريبة المبيعات للربع الثاني بعد موعده القانوني',
            'description' => 'The return for April to June was due on the last day of July and went in on 26 August.',
            'description_ar' => 'كان إقرار الفترة من أبريل إلى يونيو مستحقاً في آخر يوم من يوليو، وقُدِّم في 26 أغسطس.',
            'severity' => 'critical', 'likelihood' => 'almost_certain', 'confidence' => '0.95', 'jurisdiction_id' => $this->kuwait->id,
            'detected_on' => $day(-68), 'statutory_deadline' => $day(-12),
            'penalty_amount' => '4500', 'penalty_currency' => 'KWD', 'penalty_basis' => 'actual',
            'responsible_user_id' => $this->owner->id, 'remediation_plan' => 'Pay or contest the penalty, and set the filing date in the calendar with a two-week warning.',
            'required_closure_documents' => ['filing_receipt', 'correspondence'],
        ]))['id'];
        $write("risks/{$late}/evidence", $evidence('filing_receipt', 'EXAMPLE-RECEIPT-0826', 'The authority\'s receipt, stamped 26 August.'));
        $write("risks/{$late}/evidence", $evidence('correspondence', 'EXAMPLE-NOTICE-114', 'The penalty notice.'));
        $establish($late, 'EXAMPLE-NOTICE-114', determined: true);
        $write("risks/{$late}/actions", ['title' => 'Answer the penalty notice before the appeal window closes', 'responsible_user_id' => $this->owner->id, 'target_on' => $day(6)]);
        $task = (int) $write("risks/{$late}/actions", ['title' => 'Put every filing date in the calendar with a two-week warning', 'responsible_user_id' => $this->second()->id, 'target_on' => $day(20)])['id'];
        $write("risks/{$late}/actions/{$task}", ['state' => 'in_progress', 'percent' => 40]);
        $write("risks/{$late}/remediation", ['remediation_state' => 'in_hand']);

        $unpaid = (int) $write('risks', $risk([
            'title' => 'Tax for the third quarter was paid short', 'title_ar' => 'سُدِّدت ضريبة الربع الثالث ناقصة',
            'severity' => 'high', 'likelihood' => 'likely', 'confidence' => '0.8', 'jurisdiction_id' => $this->kuwait->id,
            'detected_on' => $day(-31), 'statutory_deadline' => $day(24), 'responsible_user_id' => $this->second()->id,
        ]))['id'];
        $write("risks/{$unpaid}/evidence", $evidence('calculation', 'EXAMPLE-WORKING-Q3', 'The return against the ledger, line by line.'));
        $establish($unpaid, '');

        if ($penalties !== []) {
            $write("risks/{$unpaid}/penalty-estimates", [
                'legal_rule_version_id' => $penalties['penalty.unpaid_tax']->id, 'late_from' => $day(-53), 'late_until' => $day(0),
                'base_amount' => '18400', 'base_currency' => 'KWD',
            ]);
        }

        $band = (int) $write('risks', $risk([
            'title' => 'Two contracts may need registering with the ministry', 'title_ar' => 'قد يلزم تسجيل عقدين لدى الوزارة',
            'severity' => 'high', 'likelihood' => 'possible', 'jurisdiction_id' => $this->kuwait->id, 'detected_on' => $day(-44), 'statutory_deadline' => $day(75),
            'penalty_low' => '500', 'penalty_high' => '2000', 'penalty_currency' => 'KWD', 'penalty_basis' => 'expected',
        ]))['id'];
        $write("risks/{$band}/evidence", $evidence('document', 'EXAMPLE-CONTRACT-17', 'The signed agency contract.'));

        // Two readings of one lateness: the law allows one or the other, and never both.
        foreach ([['Charged as a fixed amount for each month', 'تُحتسب مبلغاً ثابتاً عن كل شهر', '300'], ['Charged as a share of the unpaid tax', 'تُحتسب نسبة من الضريبة غير المسددة', '736']] as [$title, $titleAr, $amount]) {
            $write('risks', $risk([
                'title' => 'Late payment of withholding. '.$title, 'title_ar' => 'التأخر في سداد ضريبة الاستقطاع. '.$titleAr,
                'severity' => 'medium', 'likelihood' => 'likely', 'jurisdiction_id' => $this->kuwait->id, 'detected_on' => $day(-15),
                'penalty_amount' => $amount, 'penalty_currency' => 'KWD', 'penalty_basis' => 'expected', 'penalty_exclusivity_group' => 'withholding-lateness',
            ]));
        }

        $write('risks', $risk([
            'title' => 'The warehouse fire certificate runs out before the renewal visit', 'title_ar' => 'تنتهي شهادة سلامة المستودع قبل زيارة التجديد',
            'severity' => 'medium', 'likelihood' => 'possible', 'jurisdiction_id' => $this->kuwait->id, 'detected_on' => $day(-9), 'statutory_deadline' => $day(33),
            'amount_unavailable_reason' => 'no_rate_rule_in_force',
        ]));
        $write('risks', $risk([
            'title' => 'An imported batch may carry the wrong classification code', 'title_ar' => 'قد تحمل دفعة مستوردة رمز تصنيف غير صحيح',
            'severity' => 'low', 'likelihood' => 'unlikely', 'provenance' => 'ai_proposed', 'detected_on' => $day(-4),
            'legal_rule_version_id' => LegalRuleVersion::query()->where('status', LegalRuleVersion::ACTIVE)->orderByDesc('id')->value('id'), 'source_locator' => 'Example schedule, line 12',
        ]));

        $waiting = (int) $write('risks', $risk([
            'title' => 'The register of owners was not updated after the March transfer', 'title_ar' => 'لم يُحدَّث سجل الملاك بعد تنازل مارس',
            'severity' => 'high', 'likelihood' => 'likely', 'jurisdiction_id' => $this->kuwait->id, 'detected_on' => $day(-96),
            'required_closure_documents' => ['document'],
        ]))['id'];
        $write("risks/{$waiting}/evidence", $evidence('document', 'EXAMPLE-REGISTER-2026', 'The register, brought up to date.'));

        foreach (['in_hand', 'awaiting_review'] as $state) {
            $write("risks/{$waiting}/remediation", ['remediation_state' => $state]);
        }
        $write("risks/{$waiting}/closure-approval", ['close_as' => 'resolved', 'note' => 'The register now shows the transfer, and the authority has its copy.']);

        // A year of small ones, most of them closed, so that there is something to project from.
        foreach (range(13, 1) as $i => $ago) {
            $id = (int) $write('risks', $risk([
                'title' => 'Late municipal renewal '.($i + 1), 'title_ar' => 'تأخر تجديد بلدي رقم '.($i + 1),
                'severity' => $i % 3 === 0 ? 'low' : 'medium', 'likelihood' => $i % 2 === 0 ? 'likely' : 'possible', 'jurisdiction_id' => $this->kuwait->id, 'detected_on' => $month($ago),
                'penalty_amount' => (string) (120 + ($i * 35) + ($i % 4 * 60)), 'penalty_currency' => 'KWD', 'penalty_basis' => 'expected',
            ]))['id'];

            if ($i < 4) {
                $write("risks/{$id}/evidence", $evidence('document', 'EXAMPLE-RENEWAL-'.$i, 'The renewed licence.'));
                foreach (['in_hand', 'awaiting_review'] as $state) {
                    $write("risks/{$id}/remediation", ['remediation_state' => $state]);
                }
                $asked = $write("risks/{$id}/closure-approval", ['close_as' => 'resolved', 'note' => 'Renewed, and the fee paid.']);
                $agree((int) $asked['approval_id']);
                $write("risks/{$id}/closure", ['approval_id' => (int) $asked['approval_id']]);
            }
        }

        // Another company's worst one, which a reader of the first is told of and not shown.
        $gulfWrite = $on($gulf);
        $elsewhere = (int) $gulfWrite('risks', $risk([
            'title' => 'Trading went on for a month under an expired licence', 'title_ar' => 'استمر النشاط شهراً برخصة منتهية',
            'severity' => 'critical', 'likelihood' => 'almost_certain', 'jurisdiction_id' => $this->emirates->id, 'detected_on' => $day(-28), 'statutory_deadline' => $day(9),
            'penalty_low' => '10000', 'penalty_high' => '50000', 'penalty_currency' => 'AED', 'penalty_basis' => 'expected',
        ]))['id'];
        $gulfWrite("risks/{$elsewhere}/evidence", $evidence('document', 'EXAMPLE-LICENCE-2025', 'The licence that ran out.'));
        $gulfWrite("risks/{$elsewhere}/promotion", ['determination' => 'established']);

        // ── Cases, one contesting the next ──────────────────────────────────────────────────
        $case = static fn (array $more): array => [
            'type' => 'violation', 'forum' => 'authority', 'posture' => 'brought_against_us', 'forum_name' => 'Example Tax Authority',
            'description' => 'Example case. Nothing in it is real.', 'description_ar' => 'قضية تجريبية لا تمتّ إلى الواقع بصلة.', ...$more,
        ];
        $stage = static function (int $id, array ...$moves) use ($write): void {
            foreach ($moves as $move) {
                $write("cases/{$id}/stage", $move);
            }
        };

        $violation = (int) $write('cases', $case([
            'title' => 'Penalty notice for the late second-quarter return', 'title_ar' => 'إشعار غرامة التأخر في إقرار الربع الثاني',
            'counterparty' => 'Example Tax Authority', 'reference' => 'EXAMPLE-114', 'jurisdiction_id' => $this->kuwait->id, 'responsible_user_id' => $this->owner->id,
        ]))['id'];
        $write("cases/{$violation}/risks", ['legal_risk_id' => $late, 'link' => 'arose_from', 'note' => 'The notice names the late return.']);
        $stage($violation,
            ['stage' => 'under_review'],
            ['stage' => 'decided', 'decision_on' => $day(-60), 'decision_summary' => 'A penalty of 4,500 dinars was imposed.', 'decision_summary_ar' => 'فُرضت غرامة قدرها 4,500 دينار.', 'decision_document' => 'EXAMPLE-NOTICE-114'],
        );

        $objection = (int) $write('cases', $case([
            'type' => 'objection', 'posture' => 'brought_by_us', 'title' => 'Objection to the amount of the penalty', 'title_ar' => 'اعتراض على مقدار الغرامة',
            'counterparty' => 'Example Tax Authority', 'jurisdiction_id' => $this->kuwait->id, 'contests_case_id' => $violation, 'contests_risk_id' => $late, 'responsible_user_id' => $this->owner->id,
        ]))['id'];
        $stage($objection,
            ['stage' => 'lodged', 'filed_on' => $day(-48), 'reference' => 'EXAMPLE-OBJ-31'],
            ['stage' => 'under_review'],
            ['stage' => 'decided', 'decision_on' => $day(-18), 'decision_summary' => 'The objection was refused in full.', 'decision_summary_ar' => 'رُفض الاعتراض كاملاً.', 'decision_document' => 'EXAMPLE-DECISION-31'],
        );

        $appeal = (int) $write('cases', $case([
            'type' => 'appeal', 'forum' => 'court', 'forum_name' => 'Example Court of First Instance', 'posture' => 'brought_by_us',
            'title' => 'Appeal against the refusal of the objection', 'title_ar' => 'استئناف قرار رفض الاعتراض',
            'counterparty' => 'Example Tax Authority', 'jurisdiction_id' => $this->kuwait->id, 'contests_case_id' => $objection, 'contests_risk_id' => $late,
            'action_deadline' => $day(12), 'responsible_user_id' => $this->owner->id,
        ]))['id'];
        $stage($appeal, ['stage' => 'lodged', 'filed_on' => $day(-5), 'reference' => 'EXAMPLE-APP-8']);

        $claim = (int) $write('cases', $case([
            'type' => 'claim', 'forum' => 'court', 'forum_name' => 'Example Commercial Court', 'title' => 'Claim by a contractor for unpaid fit-out work', 'title_ar' => 'مطالبة مقاول بمستحقات أعمال تجهيز',
            'counterparty' => 'Example Contracting and Interior Finishing Company W.L.L.', 'jurisdiction_id' => $this->kuwait->id, 'action_deadline' => $day(-3),
        ]))['id'];
        $write('cases', $case([
            'type' => 'dispute', 'forum' => 'between_the_parties', 'forum_name' => null, 'title' => 'Rent increase on the Shuwaikh warehouse', 'title_ar' => 'زيادة إيجار مستودع الشويخ',
            'counterparty' => 'Example Real Estate Company', 'jurisdiction_id' => $this->kuwait->id, 'action_deadline' => $day(40),
        ]));

        // A paper written for the claim, kept from everybody without the key for it.
        app()->forgetScopedInstances();
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
        $temporary = (string) tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($temporary, "Example advice. Nothing in it is real.\n");
        Auth::forgetGuards();
        Auth::guard('sanctum')->setUser($this->owner);
        $upload = Request::create("/api/v1/legal/entities/{$trading->id}/documents?companies=all", 'POST', [
            'title' => 'Counsel\'s advice on the fit-out claim', 'title_ar' => 'رأي المستشار في مطالبة أعمال التجهيز', 'classification' => 'legal_opinion',
        ], files: ['file' => new UploadedFile($temporary, 'advice.txt', null, null, true)], server: ['HTTP_ACCEPT' => 'application/json']);
        $upload->setUserResolver(fn () => $this->owner);
        $stored = json_decode((string) app()->handle($upload)->getContent(), true);

        if (isset($stored['data']['id'])) {
            $write("documents/{$stored['data']['id']}/privilege", ['reason' => 'Written by counsel for this claim.', 'legal_case_id' => $claim]);
        } else {
            throw new RuntimeException('documents: '.json_encode($stored, JSON_UNESCAPED_UNICODE));
        }

        // ── What was found out about four places, each with its day and where it was read ───
        $packs($this->dubai, 'company_formation', [
            'formation.free_zone' => ['Rent a desk in the zone before the licence (example)', 'استئجار مكتب في المنطقة قبل الرخصة (مثال)', RuleOutcome::APPLICABILITY, [], null, null],
        ]);

        $learned = function (Jurisdiction $place, string $subject, string $said, string $saidAr, array $more = [], int $ago = 120) use ($day): void {
            $this->call($this->owner, 'PUT', "/legal/jurisdictions/{$place->id}/research/{$subject}", [
                'statement' => $said, 'statement_ar' => $saidAr, 'as_of' => $day(-$ago), 'provenance' => 'observed', 'needs_expert_verification' => false,
                'source_locator' => 'Example fee schedule, page '.strlen($subject), ...$more,
            ]);
        };
        $doubtful = ['provenance' => 'asserted', 'needs_expert_verification' => true, 'source_locator' => 'Said by an example agent on the phone'];
        $supplies = ['activities' => ['medical_supplies_wholesale']];
        $needs = static fn (string $said, string $saidAr, string ...$markets): array => ['statement' => $said, 'statement_ar' => $saidAr, 'markets' => $markets];

        $learned($this->kuwait, 'formation_cost', 'A commercial licence, registration and a notary (example).', 'رخصة تجارية وقيد وتوثيق (مثال).', ['zone' => 'mainland', 'items' => [
            ['label' => 'Commercial licence', 'label_ar' => 'الرخصة التجارية', 'amount' => '900', 'currency' => 'KWD', 'as_of' => $day(-120)],
            ['label' => 'Registration and notary', 'label_ar' => 'القيد والتوثيق', 'amount' => '550', 'currency' => 'KWD', 'as_of' => $day(-210)],
        ]]);
        $learned($this->kuwait, 'operating_and_renewal_costs', 'Yearly renewal of the licence and the chamber fee (example).', 'التجديد السنوي للرخصة ورسم الغرفة (مثال).', ['amount_low' => '600', 'amount_high' => '950', 'currency' => 'KWD']);
        $learned($this->kuwait, 'foreign_ownership', 'A foreign owner may hold up to 49% without a licence for more (example).', 'للمالك الأجنبي أن يملك حتى 49% دون ترخيص بما يزيد (مثال).', ['outcome' => 'capped', 'cap_percent' => '49']);
        $learned($this->kuwait, 'permitted_activities', 'Wholesale of medical supplies is open to a trading company (example).', 'تجارة المستلزمات الطبية بالجملة متاحة لشركة تجارية (مثال).', ['outcome' => 'permitted', ...$supplies]);
        $learned($this->kuwait, 'audit_requirements', 'Every company files audited accounts (example).', 'تقدّم كل شركة حسابات مدققة (مثال).', ['outcome' => 'permitted', 'turnover_threshold' => '1000000', 'currency' => 'KWD']);
        $learned($this->kuwait, 'residence', 'A partner may apply for residence through the company (example).', 'للشريك أن يطلب الإقامة عن طريق الشركة (مثال).', ['outcome' => 'permitted']);
        $learned($this->kuwait, 'import_export', 'An importer is registered with customs before the first shipment (example).', 'يُقيَّد المستورد لدى الجمارك قبل أول شحنة (مثال).', ['requirements' => [
            $needs('An importer\'s card, renewed every year.', 'بطاقة مستورد تُجدَّد كل سنة.'), $needs('A certificate of origin on every shipment.', 'شهادة منشأ مع كل شحنة.', 'IQ'),
            $needs('A label in the language of the market.', 'ملصق بلغة السوق.', 'TR', 'IR'),
        ]]);

        $learned($this->dubai, 'formation_cost', 'A free-zone package with one visa (example).', 'باقة منطقة حرة بتأشيرة واحدة (مثال).', ['zone' => 'free_zone', 'amount_low' => '14000', 'amount_high' => '22000', 'currency' => 'AED'], 40);
        $learned($this->dubai, 'operating_and_renewal_costs', 'Licence renewal and a flexible desk (example).', 'تجديد الرخصة ومكتب مرن (مثال).', ['amount' => '15500', 'currency' => 'AED'], 40);
        $learned($this->dubai, 'foreign_ownership', 'A foreign owner may hold all of a free-zone company (example).', 'للمالك الأجنبي أن يملك شركة المنطقة الحرة كاملة (مثال).', ['outcome' => 'permitted'], 40);
        $learned($this->dubai, 'permitted_activities', 'Medical supplies need the health authority\'s consent first (example).', 'تحتاج المستلزمات الطبية إلى موافقة الجهة الصحية أولاً (مثال).', ['outcome' => 'unknown', ...$supplies, ...$doubtful], 40);
        $learned($this->dubai, 'audit_requirements', 'An audit is owed from a turnover of 3 million dirhams (example).', 'يجب التدقيق ابتداءً من إيراد 3 ملايين درهم (مثال).', ['outcome' => 'permitted', 'turnover_threshold' => '3000000', 'currency' => 'AED'], 40);
        $learned($this->dubai, 'banking', 'Opening an account took two to three months for similar companies (example).', 'استغرق فتح الحساب شهرين إلى ثلاثة لشركات مماثلة (مثال).', $doubtful, 40);

        $learned($oman, 'formation_cost', 'Registration, a licence and a chamber fee (example).', 'قيد ورخصة ورسم غرفة (مثال).', ['amount' => '780', 'currency' => 'KWD', ...$doubtful]);
        // The agent quotes in a currency no rate is on file for, so one cost cannot be converted.
        Currency::query()->firstOrCreate(['code' => 'GBP'], ['name' => 'GBP', 'symbol' => 'GBP', 'decimal_places' => 2, 'is_active' => true]);
        cache()->forget('currency_codes');
        $learned($this->place('BH', 'country', 'BH', 'Bahrain', 'البحرين'), 'permitted_activities', 'Food supplements are sold by licensed pharmacies alone (example).', 'لا يبيع المكملات الغذائية إلا صيدلية مرخَّصة (مثال).', ['outcome' => 'not_permitted', 'activities' => ['medical_supplies_wholesale']]);
        $learned($this->kuwait, 'dissolution', 'The partners decide, a liquidator closes the books and the register strikes the company off (example).', 'يقرر الشركاء، ويقفل المصفي الدفاتر، ثم يُشطب قيد الشركة (مثال).', ['days_low' => 90, 'days_high' => 150, 'items' => [
            ['label' => 'Appoint a liquidator', 'label_ar' => 'تعيين مصفٍّ', 'days' => 10, 'amount' => '350', 'currency' => 'KWD'],
            ['label' => 'Notice to the creditors', 'label_ar' => 'إخطار الدائنين', 'days' => 60],
            ['label' => 'Strike the company off the register', 'label_ar' => 'شطب الشركة من السجل', 'days' => 20, 'amount' => '75', 'currency' => 'KWD', 'as_of' => $day(-210)],
        ]]);
        $learned($this->dubai, 'dissolution', 'Closing the company through an agent, about two months (example).', 'إغلاق الشركة عن طريق وكيل، نحو شهرين (مثال).', ['amount' => '1900', 'currency' => 'GBP', ...$doubtful], 40);

        // What could go wrong there. One of them names the rule that sets its penalty.
        $risk = static fn (string $about, string $severity, string $said, string $saidAr, array $more = []): array => [
            'category' => $about, 'severity' => $severity, 'statement' => $said, 'statement_ar' => $saidAr, 'source_locator' => 'Example compliance guide, page '.strlen($said), ...$more,
        ];
        $late = ($penalties['penalty.late_return'] ?? null)?->legal_rule_id;
        $learned($this->kuwait, 'risks', 'Three things a new trading company tends to get wrong (example).', 'ثلاثة أمور تخطئ فيها الشركة التجارية الجديدة عادةً (مثال).', ['risks' => [
            $risk('corporate_tax', 'high', 'The first return falls due before the first set of accounts is closed.', 'يحلّ موعد أول إقرار قبل إقفال أول حسابات.', $late === null ? [] : ['legal_rule_id' => $late]),
            $risk('licensing', 'critical', 'Selling before the health permit is issued.', 'البيع قبل صدور التصريح الصحي.'),
            $risk('payroll_and_social', 'medium', 'Staff on the site who are not on the company\'s file.', 'عاملون في الموقع غير مقيّدين على ملف الشركة.'),
        ]]);
        $learned($this->dubai, 'risks', 'What an agent warned of (example).', 'ما حذّر منه أحد الوكلاء (مثال).', [...$doubtful, 'risks' => [
            $risk('company_formation', 'low', 'The desk rented for the licence is not renewed with it.', 'لا يُجدَّد المكتب المستأجر للرخصة معها.'),
        ]], 40);

        $question = [
            'title' => 'Where to open the second medical supplies company', 'title_ar' => 'أين تُفتح الشركة الثانية للمستلزمات الطبية',
            'reporting_currency' => 'KWD', 'jurisdiction_ids' => [$this->kuwait->id, $this->dubai->id, $oman->id],
            'profile' => [
                'activities' => ['medical_supplies_wholesale'], 'owner_nationalities' => ['LB'], 'intended_ownership_percent' => '60',
                'target_markets' => ['KW', 'AE', 'IQ'], 'headcount' => 6, 'residence_needed' => true, 'premises_needed' => true, 'warehousing_needed' => true,
                'turnover_band' => ['low' => '120000', 'high' => '300000'],
            ],
        ];
        $study = (int) $this->call($this->owner, 'POST', '/legal/expansion-studies', $question)['data']['id'];
        $this->call($this->owner, 'POST', '/legal/expansion-studies', [
            ...$question, 'revises_id' => $study, 'jurisdiction_ids' => [...$question['jurisdiction_ids'], $iraq->id],
            'profile' => [...$question['profile'], 'intended_ownership_percent' => '100', 'headcount' => 9],
        ]);
        $this->call($this->owner, 'POST', '/legal/expansion-studies', [
            ...$question, 'title' => 'A distribution company for the Levant', 'title_ar' => 'شركة توزيع لبلاد الشام',
            'legal_entity_id' => $this->entities['planned']->id, 'jurisdiction_ids' => [$oman->id, $iraq->id],
        ]);
        $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/facts", ['fact_key' => 'employee_count', 'value' => ['count' => 14], 'provenance' => 'observed', 'effective_from' => $day(-200)]);
        $this->call($this->owner, 'POST', '/legal/expansion-studies', [
            ...$question, 'title' => 'Moving the trading company\'s warehouse to Dubai', 'title_ar' => 'نقل مستودع شركة التجارة إلى دبي',
            'legal_entity_id' => $trading->id, 'jurisdiction_ids' => [$this->kuwait->id, $this->dubai->id],
        ]);

        // ── Planning scenarios ──────────────────────────────────────────────────────────────
        $plan = fn (string $name, string $type, array $legal, array $more = []): int => (int) $this->call($this->owner, 'POST', '/legal/simulations', [
            'name' => $name, 'scenario_type' => $type, 'legal_definition' => ['as_of' => $day(0), ...$legal], ...$more,
        ])['data']['id'];
        $run = fn (int $id): array => $this->call($this->owner, 'GET', "/legal/simulations/{$id}/outcome");
        $here = ['legal_entity_id' => $trading->id];
        $told = ['shared' => true];

        $hire = $plan('Six people in Dubai from March', 'hiring', [
            'jurisdiction_ids' => [$this->dubai->id], 'currency' => 'AED', 'expected_on' => $day(80),
            'salary_bands' => [['headcount' => 4, 'annual_salary' => '96000'], ['headcount' => 2, 'annual_salary' => '180000']],
        ]);
        $market = $plan('Sell to the Emirates and Oman from Kuwait', 'new_market', [
            'jurisdiction_ids' => [$this->emirates->id, $oman->id], 'currency' => 'AED', 'product_kind' => 'goods',
            'sales_by_jurisdiction' => [$this->emirates->id => '420000', $oman->id => '160000'],
        ], $told);
        $import = $plan('A container of dressings through Jebel Ali', 'import', [
            'jurisdiction_ids' => [$this->emirates->id], 'customs_value' => '185000', 'currency' => 'AED', 'classification_code' => '3005.90', 'expected_on' => $day(45),
        ], $told);
        $company = $plan('A limited company in Dubai', 'new_entity', ['jurisdiction_ids' => [$this->dubai->id], 'entity_form' => 'WLL', 'supposed_turnover' => '140000', 'currency' => 'AED', 'headcount' => 4]);
        $runs = [
            $hire, $market, $company,
            $plan('A branch in Dubai instead of a company', 'new_branch', ['jurisdiction_ids' => [$this->dubai->id]]),
            $plan('Passing the registration limit in the Emirates', 'threshold_crossing', ['jurisdiction_ids' => [$this->emirates->id], 'supposed_turnover' => '400000', 'supposed_monthly_turnover' => '33000', 'currency' => 'AED']),
            $plan('Paying the shareholders 50,000', 'dividends', ['jurisdiction_ids' => [$this->kuwait->id], 'distribution_amount' => '50000', 'currency' => 'KWD', 'recipient_country' => 'AE', 'recipient_is_a_business' => true, 'recipient_share_percent' => '30'], $here),
            $plan('From a limited company to a holding', 'structure_change', ['jurisdiction_ids' => [$this->kuwait->id], 'from_form' => 'WLL', 'to_form' => 'HOLDING', 'joins_a_tax_group' => true, 'answers' => ['headcount' => 14]], $here),
            $plan('Adding food supplements', 'new_activity', ['jurisdiction_ids' => [$this->kuwait->id], 'activity_codes' => ['food_supplements']]),
            $plan('Selling the app abroad', 'cross_border_saas', [
                'jurisdiction_ids' => [$this->emirates->id, $oman->id], 'currency' => 'AED', 'customers_are_businesses' => false,
                'sales_by_jurisdiction' => [$this->emirates->id => '500000', $oman->id => '90000'],
            ]),
            $plan('Ten per cent more sales next year', 'sales_growth', ['jurisdiction_ids' => [$this->kuwait->id]], [
                ...$here, ...$told, 'range' => 'last_quarter', 'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']],
            ]),
            $plan('Moving a third of sales to the Emirates company', 'relocation', [
                'jurisdiction_ids' => [$this->kuwait->id, $this->emirates->id], 'from_legal_entity_id' => $trading->id,
                'to_legal_entity_id' => $this->entities['emirates']->id, 'moved_share_percent' => '30',
            ]),
        ];

        // One worked out before a rule it rested on was replaced: it can no longer be read as it was.
        $earlier = $plan('A container of dressings through Shuwaikh', 'import', [
            'jurisdiction_ids' => [$this->kuwait->id], 'customs_value' => '15000', 'currency' => 'KWD', 'classification_code' => '3005.90', 'expected_on' => $day(30),
        ]);

        foreach ([...$runs, $import, $import, $earlier] as $id) {
            $run($id);
        }

        if (isset($customs[$this->kuwait->code]['customs.duty.supplies'])) {
            (new class($this->ruleCurator(), $this->ruleApprover())
            {
                use SupersedesAnApprovedRule {
                    supersedeApprovedRule as public;
                }

                public function __construct(private readonly User $curator, private readonly User $approver) {}

                private function ruleCurator(): User
                {
                    return $this->curator;
                }

                private function ruleApprover(): User
                {
                    return $this->approver;
                }

                public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
                {
                    if ($expected !== $actual) {
                        throw new RuntimeException($message);
                    }
                }
            })->supersedeApprovedRule(
                $customs[$this->kuwait->code]['customs.duty.supplies'],
                ['rate' => '6', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'],
                effectiveFrom: $day(0),
            );
        }

        // One decided on by a second person, and one still waiting for them.
        $asked = $this->call($this->owner, 'POST', "/legal/simulations/{$import}/approval")['data'];
        $agree((int) $asked['approval_id']);
        $this->call($this->owner, 'POST', "/legal/simulations/{$import}/adoption", ['approval_id' => (int) $asked['approval_id']]);
        $this->call($this->owner, 'POST', "/legal/simulations/{$hire}/approval");
    })->call($world);
};
