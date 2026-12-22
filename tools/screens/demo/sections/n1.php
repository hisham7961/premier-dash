<?php

declare(strict_types=1);

/*
 * The country builder: the first places, one invented state with a subject in force, the version that
 * follows it in preparation, a rule a model proposed, and a pack that exists only to try things on.
 *
 * Every rule, rate, date, form and gazette here is made up, and says so in its own name.
 */

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;

return static function (LegalDemoWorld $world): void {
    $owner = $world->owner;
    $second = $world->second();
    $body = static fn (array $answer): array => $answer['data'];

    $agree = static function (int $approval) use ($world, $second, $body): int {
        $asked = $body($world->call($second, 'GET', "/legal/approvals/{$approval}"));
        $world->call($second, 'POST', "/legal/approvals/{$approval}/approval", ['seen_digest' => $asked['payload_digest'], 'qualification' => 'Example adviser']);

        return $approval;
    };

    $world->call($owner, 'POST', '/legal/jurisdictions/first-places');
    $state = Jurisdiction::query()->where('code', 'US-WY')->firstOrFail();

    $text = static function (Jurisdiction $place, string $name, string $arabic) use ($owner): LegalSourceVersion {
        $source = LegalSource::query()->create([
            'country_code' => $place->country_code, 'jurisdiction_id' => $place->id, 'kind' => 'tax_authority', 'name' => $name, 'name_ar' => $arabic,
            'url' => 'https://gazette.example.gov/'.strtolower($place->code), 'original_language' => 'en', 'trust_tier' => 'official', 'created_by' => $owner->id,
        ]);
        $says = 'Example text for a picture. It is not the law of any place.';

        return LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id, 'version_label' => 'Example edition 4', 'status' => LegalSourceVersion::ACCEPTED,
            'content_digest' => hash('sha256', $says), 'normalised_digest' => hash('sha256', $says), 'original_text' => $says, 'original_language' => 'en',
            'effective_from' => '2025-01-01', 'verification_state' => 'human_verified', 'reviewed_by' => $owner->id, 'reviewed_at' => now()->subDays(40),
            'recorded_by' => $owner->id, 'recorded_at' => now()->subDays(41),
        ]);
    };

    /** The rules of one version, written, cited, reviewed and approved through the pages' own addresses. */
    $fill = static function (CountryPack $pack, string $label, string $from, array $rules, LegalSourceVersion $cites, string $article) use ($world, $owner, $second, $agree, $body): int {
        $version = (int) $body($world->call($owner, 'POST', "/legal/packs/{$pack->id}/versions", ['version_label' => $label, 'effective_from' => $from]))['id'];

        foreach ($rules as $key => $one) {
            $rule = (int) $body($world->call($owner, 'POST', "/legal/packs/{$pack->id}/rules", ['key' => $key, 'kind' => $one['kind'], 'title' => $one['title'][0], 'title_ar' => $one['title'][1]]))['id'];
            $path = "/legal/packs/{$pack->id}/rules/{$rule}/versions";
            $written = (int) $body($world->call($owner, 'POST', $path, [
                'country_pack_version_id' => $version, 'version_label' => $label, 'effective_from' => $from,
                'expression' => $one['when'] ?? ['always' => true], 'inputs' => $one['reads'] ?? [], 'outcome' => $one['says'],
                'cases' => $one['cases'] ?? [['name' => 'Any company', 'name_ar' => 'أي شركة', 'expects' => 'yes']],
            ]))['id'];
            $world->call($owner, 'POST', "{$path}/{$written}/citations", ['legal_source_version_id' => $cites->id, 'article_note' => $article]);
            $world->call($owner, 'POST', "{$path}/{$written}/status", ['status' => LegalRuleVersion::REVIEWED]);
            $asked = $agree((int) $body($world->call($owner, 'POST', "{$path}/{$written}/activation"))['approval_id']);
            $world->call($second, 'POST', "{$path}/{$written}/activate", ['approval_id' => $asked]);
        }

        $path = "/legal/packs/{$pack->id}/versions/{$version}";
        $world->call($owner, 'POST', "{$path}/dry-run");
        $world->call($owner, 'POST', "{$path}/status", ['status' => CountryPackVersion::REVIEWED]);
        $asked = $agree((int) $body($world->call($owner, 'POST', "{$path}/publication"))['approval_id']);
        $world->call($second, 'POST', "{$path}/publish", ['approval_id' => $asked]);

        return $version;
    };

    // ── A subject in force, with a condition, a date, a rate and cases that hold it ──────────
    $gazette = $text($state, 'Example State Gazette', 'جريدة الولاية التجريبية');
    $sales = CountryPack::query()->where('jurisdiction_id', $state->id)->where('topic', 'sales_tax')->firstOrFail();
    $people = ['employees' => ['type' => 'integer', 'source' => 'fact', 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'label' => 'People employed', 'label_ar' => 'عدد العاملين']];
    $atLeast = static fn (int $count): array => ['compare' => ['input' => 'employees', 'op' => '>=', 'value' => $count]];
    $ruled = [
        'sales.return.date' => [
            'kind' => RuleOutcome::DUE_DATE, 'title' => ['When the sales return is due (example)', 'موعد إقرار المبيعات (مثال)'],
            'says' => ['anchor' => 'period_end', 'offset_days' => 28, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY],
            'cases' => [['name' => 'The first quarter', 'name_ar' => 'الربع الأول', 'expects' => 'yes', 'gives' => ['from' => '2026-03-31', 'date' => '2026-04-28']]],
        ],
        'sales.return' => [
            'kind' => RuleOutcome::FILING_REQUIREMENT, 'title' => ['Quarterly sales return (example)', 'إقرار المبيعات ربع السنوي (مثال)'],
            'says' => ['form' => 'EXAMPLE-41', 'frequency' => 'quarter', 'dated_by' => 'sales.return.date'],
            'when' => $atLeast(5), 'reads' => $people,
            'cases' => [
                ['name' => 'A shop with six people', 'name_ar' => 'متجر فيه ستة عاملين', 'evidence' => ['employees' => 6], 'expects' => 'yes'],
                ['name' => 'A shop with two people', 'name_ar' => 'متجر فيه عاملان', 'evidence' => ['employees' => 2], 'expects' => 'no'],
                ['name' => 'Nobody wrote down how many', 'name_ar' => 'لم يدوّن أحد العدد', 'evidence' => [], 'expects' => 'unknown'],
            ],
        ],
        'sales.rate' => [
            'kind' => RuleOutcome::RATE, 'title' => ['Rate on goods sold (example)', 'النسبة على البضائع المبيعة (مثال)'],
            'says' => ['tax' => 'sales_tax', 'rate' => '3.5', 'unit' => 'percent'],
        ],
    ];
    $current = $fill($sales, '2026', '2026-01-01', $ruled, $gazette, 'Example article 12');

    // ── What a form of company asks, a duty that begins with an event, and a renewal ─────────
    $forming = CountryPack::query()->where('jurisdiction_id', $state->id)->where('topic', 'company_formation')->firstOrFail();
    $fill($forming, '2026', '2026-01-01', [
        'form.example' => [
            'kind' => RuleOutcome::ENTITY_FORM, 'title' => ['Example limited company', 'شركة محدودة (مثال)'],
            'says' => [
                'form' => 'example_llc', 'called' => 'Example limited company', 'called_ar' => 'شركة محدودة (مثال)', 'least_capital' => '10000', 'unit' => 'currency:USD',
                'most_held_from_abroad' => '60', 'needs_a_local_partner' => false, 'needs_a_resident_manager' => true, 'least_owners' => 1, 'most_owners' => 35,
            ],
        ],
        'form.example.branch' => [
            'kind' => RuleOutcome::ENTITY_FORM, 'title' => ['Example branch of a foreign company', 'فرع شركة أجنبية (مثال)'],
            'says' => ['form' => 'example_branch', 'called' => 'Example branch of a foreign company', 'called_ar' => 'فرع شركة أجنبية (مثال)', 'needs_a_resident_manager' => true],
        ],
        'notice.date' => [
            'kind' => RuleOutcome::DUE_DATE, 'title' => ['Time to give notice (example)', 'مهلة الإخطار (مثال)'], 'says' => ['anchor' => 'event_date', 'offset_days' => 30],
            'cases' => [['name' => 'Shares passed on 1 March', 'name_ar' => 'انتقلت الحصص في 1 مارس', 'expects' => 'yes', 'gives' => ['from' => '2026-03-01', 'date' => '2026-03-31']]],
        ],
        'notice.of.transfer' => [
            'kind' => RuleOutcome::EVENT_DUTY, 'title' => ['Notice that shares changed hands (example)', 'الإخطار بانتقال الحصص (مثال)'],
            'says' => ['form' => 'EXAMPLE-7', 'on_event' => 'share_transfer', 'dated_by' => 'notice.date'],
        ],
        'licence.renewal' => [
            'kind' => RuleOutcome::RENEWAL_CYCLE, 'title' => ['Yearly renewal of a trade licence (example)', 'التجديد السنوي للرخصة التجارية (مثال)'],
            'says' => ['renews' => 'licence', 'every_months' => 12, 'notice_days' => 60, 'days_before_end' => 30],
        ],
    ], $gazette, 'Example article 3');

    // ── The version that follows: a rate that differs, a case nobody corrected, and a proposal ─
    $next = (int) $body($world->call($owner, 'POST', "/legal/packs/{$sales->id}/versions/{$current}/next", ['version_label' => '2027', 'effective_from' => '2027-01-01']))['id'];
    $of = static fn (string $key): LegalRuleVersion => LegalRuleVersion::query()->where('country_pack_version_id', $next)
        ->whereHas('rule', static fn ($rule) => $rule->where('key', $key))->firstOrFail();
    $says = static fn (LegalRuleVersion $one, array $outcome): array => $world->call($owner, 'PUT', "/legal/packs/{$sales->id}/rules/{$one->legal_rule_id}/versions/{$one->id}", [
        'version_label' => $one->version_label, 'effective_from' => '2027-01-01', 'expression' => $one->expression, 'inputs' => $one->inputs ?? [], 'outcome' => $outcome,
    ]);
    $says($of('sales.rate'), ['tax' => 'sales_tax', 'rate' => '4', 'unit' => 'percent']);
    $says($of('sales.return.date'), ['anchor' => 'period_end', 'offset_days' => 20, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY]);
    $keeping = (int) $body($world->call($owner, 'POST', "/legal/packs/{$sales->id}/rules", [
        'key' => 'sales.records', 'kind' => RuleOutcome::RECORD_KEEPING, 'title' => 'How long sales records are kept (example)', 'title_ar' => 'مدة حفظ سجلات المبيعات (مثال)',
    ]))['id'];
    $world->call($owner, 'POST', "/legal/packs/{$sales->id}/rules/{$keeping}/versions/propose", [
        'country_pack_version_id' => $next, 'version_label' => '2027', 'effective_from' => '2027-01-01', 'expression' => $atLeast(5), 'inputs' => $people,
        'outcome' => ['years' => 6], 'confidence' => '0.62', 'cases' => [['name' => 'A shop with six people', 'name_ar' => 'متجر فيه ستة عاملين', 'evidence' => ['employees' => 6], 'expects' => 'yes']],
    ]);
    $world->call($owner, 'POST', "/legal/packs/{$sales->id}/versions/{$next}/dry-run");

    // ── A pack that is there to try things on, and counts for nothing ────────────────────────
    $trial = (int) $body($world->call($owner, 'POST', '/legal/packs', [
        'jurisdiction_id' => $world->emirates->id, 'topic' => 'corporate_tax', 'code' => 'AE.trial', 'title' => 'Invented pack for trying a rule', 'title_ar' => 'حزمة مختلقة لتجربة قاعدة', 'test_only' => true,
    ]))['id'];
    $drafted = (int) $body($world->call($owner, 'POST', "/legal/packs/{$trial}/versions", ['version_label' => 'Trial 1', 'effective_from' => '2026-01-01']))['id'];
    $rule = (int) $body($world->call($owner, 'POST', "/legal/packs/{$trial}/rules", ['key' => 'trial.threshold', 'kind' => RuleOutcome::REGISTRATION_THRESHOLD, 'title' => 'Invented threshold', 'title_ar' => 'حد مختلق']))['id'];
    $world->call($owner, 'POST', "/legal/packs/{$trial}/rules/{$rule}/versions", [
        'country_pack_version_id' => $drafted, 'version_label' => 'Trial 1', 'effective_from' => '2026-01-01', 'expression' => ['always' => true], 'inputs' => [],
        'outcome' => ['amount' => '1000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months'],
    ]);

    // ── Every invented pack and rule is called something of its own, whichever section wrote it ─
    $world->afterwards[] = static function (): void {
        foreach (CountryPack::query()->where('title', 'Fixture pack')->with('jurisdiction')->get() as $pack) {
            $subject = RuleCitation::topics()[$pack->topic];
            $pack->update([
                'title' => $subject['en'].', '.$pack->jurisdiction?->name.' (example)',
                'title_ar' => $subject['ar'].' في '.($pack->jurisdiction?->name_ar ?? $pack->jurisdiction?->name).' (مثال)',
            ]);
        }

        foreach (LegalRule::query()->where('title', 'like', 'Fixture rule%')->orderBy('id')->get() as $rule) {
            $kind = static fn (string $locale): string => (string) __('legal_rules.kinds.'.$rule->kind, locale: $locale);
            $rule->update(['title' => $kind('en').' (example '.$rule->id.')', 'title_ar' => $kind('ar').' (مثال '.$rule->id.')']);
        }
    };
};
