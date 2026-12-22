<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Requirements\InputWords;
use App\Domain\Legal\Modules\Requirements\ModuleRules;
use App\Domain\Legal\Modules\Requirements\RuleAnswer;
use App\Domain\Support\Figures;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Whether a compliance module applies to a legal entity: applicable, not applicable, or unknown.
 *
 * Unknown is the answer until something decides it. A default of "no" would read as "this country
 * does not require it", and a default of "yes" would invent an obligation, so neither is a default
 * here. What can decide it, in the order they are believed:
 *
 * 1. **An approved rule.** One that says yes, for any verified activity in any of the entity's
 *    countries, makes the module apply. It does not apply only where every country has rules for it
 *    and every one of them said no.
 * 2. **What an authority or a person recorded.** A live customs registration is an authority saying
 *    customs applies. A recorded shareholder is somebody to verify.
 * 3. **A deregistration**, with nothing live beside it. An authority's own act, and the only thing
 *    outside a rule that says no.
 *
 * A module that rests on rules alone, anti-money-laundering above all, has no second or third line:
 * without an approved rule it stays unknown and nothing about it switches on.
 */
final readonly class ModuleApplicability
{
    public const APPLICABLE = 'applicable';

    public const NOT_APPLICABLE = 'not_applicable';

    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const STATES = [self::APPLICABLE, self::NOT_APPLICABLE, self::UNKNOWN];

    /** How many rules one sentence names. Every one of them is on the page as a requirement. */
    private const NAMED = 3;

    /**
     * Which registration kinds, held by the entity, make a module applicable.
     *
     * @var array<string, list<string>>
     */
    private const REGISTRATION_EVIDENCE = [
        ComplianceModuleRegistry::CUSTOMS => ['customs', 'excise'],
        ComplianceModuleRegistry::EMPLOYMENT_LABOUR => ['payroll', 'social_insurance'],
        ComplianceModuleRegistry::LICENCES_PERMITS => ['commercial_licence', 'chamber_of_commerce'],
        ComplianceModuleRegistry::E_INVOICING => ['vat', 'gst', 'sales_tax'],
        ComplianceModuleRegistry::PRIVACY => ['digital_services'],
        ComplianceModuleRegistry::DIGITAL_SERVICES => ['digital_services'],
    ];

    /**
     * Which conclusive facts, recorded against the entity, make a module applicable.
     *
     * @var array<string, list<string>>
     */
    private const FACT_EVIDENCE = [
        ComplianceModuleRegistry::BANKING_KYC => [
            LegalFactKey::SHAREHOLDER,
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
            LegalFactKey::DIRECTOR,
            LegalFactKey::BANK_ACCOUNT,
        ],
        ComplianceModuleRegistry::SANCTIONS_SCREENING => [
            LegalFactKey::SHAREHOLDER,
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
            LegalFactKey::DIRECTOR,
        ],
        ComplianceModuleRegistry::EMPLOYMENT_LABOUR => [LegalFactKey::EMPLOYEE_COUNT],
        ComplianceModuleRegistry::LICENCES_PERMITS => [LegalFactKey::LICENCE],
        ComplianceModuleRegistry::CUSTOMS => [
            LegalFactKey::SUPPLIER_COUNTRY,
            LegalFactKey::CUSTOMER_COUNTRY,
        ],
        ComplianceModuleRegistry::CONTRACTS => [LegalFactKey::RELATED_PARTY],
    ];

    public function __construct(private ModuleRules $rules) {}

    /**
     * Every module's applicability for one entity.
     *
     * @param  array<string, ComplianceModule>|null  $modules  The nineteen where none are named.
     * @return array<string, array{state: string, basis: string, basis_ar: string, evidence: list<string>}>
     */
    public function forEntity(LegalEntity $entity, ?CarbonImmutable $asOf = null, ?array $modules = null): array
    {
        $asOf ??= (new EntityClock)->date($entity);
        $covered = $this->jurisdictionHasCoverage($entity);
        $reach = $this->rules->reach($entity, $asOf);
        $ruled = $this->byModule($this->rules->answersFor($entity, $asOf));
        $contested = $this->contestedIn($reach, $asOf);

        $registrations = $this->liveRegistrationKinds($entity, $asOf);
        $deregistered = $this->deregisteredKinds($entity);
        $facts = $this->conclusiveFactKeys($entity, $asOf);

        $answers = [];

        foreach (array_keys($modules ?? ComplianceModuleRegistry::all()) as $key) {
            $byRule = $this->byRule($ruled[$key] ?? [], count(ModuleRules::reaching($reach, $key)), $contested[$key] ?? []);

            $answers[$key] = match (true) {
                $byRule !== null && $byRule['state'] === self::APPLICABLE => $byRule,
                ! $covered && $byRule === null => $this->unresearched($entity),
                default => $this->byRecord($key, $registrations, $deregistered, $facts) ?? $byRule ?? $this->undecided(),
            };
        }

        return $answers;
    }

    /**
     * One module, country by country and activity by activity.
     *
     * A country with no approved rule for the module is a line that says so.
     *
     * @return list<array<string, mixed>>
     */
    public function lines(LegalEntity $entity, ComplianceModule $module, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= (new EntityClock)->date($entity);
        $jurisdictions = $this->rules->jurisdictionsOf($entity, $asOf, $module->key);
        $activities = array_values(array_unique(array_merge(...array_values($this->rules->activityCodes($entity, $asOf)))));
        sort($activities);
        $called = $this->rules->activityNames($entity, $asOf);

        $answers = $this->byModule($this->rules->answersFor($entity, $asOf))[$module->key] ?? [];
        $names = Jurisdiction::query()->whereIn('id', $jurisdictions)->get(['id', 'name', 'name_ar'])->keyBy('id');
        $lines = [];

        foreach ($jurisdictions as $jurisdictionId) {
            $here = array_filter($answers, static fn (RuleAnswer $answer): bool => $answer->jurisdictionId === $jurisdictionId);
            $contested = $this->contestedIn([$jurisdictionId => null], $asOf)[$module->key] ?? [];

            foreach ($activities === [] ? [null] : $activities as $activity) {
                $about = array_values(array_filter(
                    $here,
                    static fn (RuleAnswer $answer): bool => $answer->activity === null || $answer->activity === $activity,
                ));

                $lines[] = [
                    'jurisdiction_id' => $jurisdictionId,
                    'jurisdiction' => $names[$jurisdictionId]?->name,
                    'jurisdiction_ar' => $names[$jurisdictionId]?->name_ar,
                    'activity_code' => $activity,
                    'activity' => $activity === null ? null : $called[$activity],
                    ...($this->byRule($about, 1, $contested) ?? [
                        'state' => self::UNKNOWN,
                        'basis' => 'No approved rule covers this here.',
                        'basis_ar' => 'لا توجد قاعدة معتمدة تغطي هذا الموضوع هنا.',
                        'evidence' => [],
                    ]),
                ];
            }
        }

        return $lines;
    }

    /**
     * How many modules are decided either way, as a figure a screen can print.
     *
     * Unknown is in the denominator and never in the numerator. Dropping it from both would make a
     * scope where nothing is known read as fully decided.
     *
     * @param  array<string, array{state: string, basis: string, basis_ar: string, evidence: list<string>}>  $answers
     */
    public function decidedShare(array $answers): Metric
    {
        if ($answers === []) {
            return Metric::unavailable(
                Unavailable::NO_COMPANY_IN_SCOPE,
                'No legal entity is in scope, so it cannot be said what applies.',
                [],
                'لا يوجد كيان قانوني ضمن النطاق، فلا يمكن القول ما الذي ينطبق.',
            );
        }

        $unknown = count(array_filter($answers, static fn (array $answer): bool => $answer['state'] === self::UNKNOWN));
        $decided = count($answers) - $unknown;

        $percent = BigDecimal::of($decided)
            ->multipliedBy(100)
            ->dividedBy(count($answers), 2, RoundingMode::HalfUp);

        $meta = [
            'numerator' => $decided,
            'denominator' => count($answers),
            'numerator_is' => 'modules whose applicability is decided either way',
            'denominator_is' => 'every compliance module',
            'excluded_unknown' => $unknown,
            'excluded_unknown_is' => 'modules nobody has researched for this entity, counted as '
                .'neither applicable nor not applicable',
        ];

        if ($unknown === 0) {
            return Metric::ok($percent, $meta);
        }

        return Metric::estimated(
            $percent,
            sprintf('Not known for %d of %d areas, and those are counted as neither.', $unknown, count($answers)),
            $meta,
            sprintf('غير معروف في %d من أصل %d، ولا يُحتسب ذلك في أي من الاتجاهين.', $unknown, count($answers)),
        );
    }

    /**
     * What the approved rules say, or null where there are none to say anything.
     *
     * @param  list<RuleAnswer>  $answers
     * @param  list<array{title: string, title_ar: string}>  $contested  Rules two approved versions both claim.
     * @return array{state: string, basis: string, basis_ar: string, evidence: list<string>}|null
     */
    private function byRule(array $answers, int $countries, array $contested = []): ?array
    {
        if ($answers === [] && $contested === []) {
            return null;
        }

        $yes = array_values(array_filter($answers, static fn (RuleAnswer $answer): bool => $answer->verdict->isYes()));

        if ($yes !== []) {
            $rules = $this->rulesIn($yes);

            return [
                'state' => self::APPLICABLE,
                'basis' => 'An approved rule applies: '.self::titles($rules, 'title').'.',
                'basis_ar' => 'تنطبق قاعدة معتمدة: '.self::titles($rules, 'title_ar').'.',
                'evidence' => array_map(static fn (int $id): string => 'rule_version:'.$id, array_keys($rules)),
            ];
        }

        if ($contested !== []) {
            return [
                'state' => self::UNKNOWN,
                'basis' => 'Two approved versions claim the same dates, so which of them counts is not settled: '.self::titles($contested, 'title').'.',
                'basis_ar' => 'نسختان معتمدتان تشملان التواريخ نفسها، فلم يُحسم أيُّهما يُعتدّ بها: '.self::titles($contested, 'title_ar').'.',
                'evidence' => [],
            ];
        }

        $open = array_values(array_filter($answers, static fn (RuleAnswer $answer): bool => ! $answer->verdict->isNo()));

        if ($open !== []) {
            $missing = $this->missingIn($open);

            return [
                'state' => self::UNKNOWN,
                'basis' => $missing['en'] === ''
                    ? 'An approved rule covers this and it could not be answered from what is recorded.'
                    : 'An approved rule covers this. To answer it, record and verify: '.$missing['en'].'.',
                'basis_ar' => $missing['ar'] === ''
                    ? 'توجد قاعدة معتمدة ولم تكفِ البيانات المسجلة للإجابة عنها.'
                    : 'توجد قاعدة معتمدة. للإجابة عنها يلزم تسجيل ما يلي والتحقق منه: '.$missing['ar'].'.',
                'evidence' => [],
            ];
        }

        $answeredIn = count(array_unique(array_map(static fn (RuleAnswer $answer): int => $answer->jurisdictionId, $answers)));

        if ($answeredIn < $countries) {
            return [
                'state' => self::UNKNOWN,
                'basis' => sprintf('Approved rules say no in %d of %d countries. The others have no approved rule for it.', $answeredIn, $countries),
                'basis_ar' => sprintf('تنفي القواعد المعتمدة انطباقها في %d من %d دول، ولا توجد قاعدة معتمدة لها في البقية.', $answeredIn, $countries),
                'evidence' => [],
            ];
        }

        $rules = $this->rulesIn($answers);

        return [
            'state' => self::NOT_APPLICABLE,
            'basis' => 'The approved rules were asked and do not apply: '.self::titles($rules, 'title').'.',
            'basis_ar' => 'لا تنطبق القواعد المعتمدة التي جرى تقييمها: '.self::titles($rules, 'title_ar').'.',
            'evidence' => array_map(static fn (int $id): string => 'rule_version:'.$id, array_keys($rules)),
        ];
    }

    /**
     * The first few rules by name, and how many more there are.
     *
     * Two countries often give a rule the same name, which is said once. Each name is kept whole:
     * a rule that has only an English title stands in an Arabic sentence too.
     *
     * @param  array<int, array{title: string, title_ar: string}>  $rules
     */
    private static function titles(array $rules, string $key): string
    {
        $names = array_values(array_unique(array_column($rules, $key)));
        [$between, $more] = $key === 'title' ? ['; ', '; and %d more'] : ['؛ ', '؛ و%d غيرها'];
        $rest = count($names) - self::NAMED;

        // One left over is shorter to name than to count.
        return $rest > 1
            ? implode($between, array_map(Figures::name(...), array_slice($names, 0, self::NAMED))).sprintf($more, $rest)
            : implode($between, array_map(Figures::name(...), $names));
    }

    /**
     * What a registration or a recorded fact says, or null where there is neither.
     *
     * @param  list<string>  $registrations
     * @param  list<string>  $deregistered
     * @param  list<string>  $facts
     * @return array{state: string, basis: string, basis_ar: string, evidence: list<string>}|null
     */
    private function byRecord(string $module, array $registrations, array $deregistered, array $facts): ?array
    {
        $kinds = self::REGISTRATION_EVIDENCE[$module] ?? [];
        $held = array_values(array_intersect($kinds, $registrations));

        if ($held !== []) {
            $words = InputWords::registrations($held);

            return [
                'state' => self::APPLICABLE,
                'basis' => 'The entity holds a live registration for: '.$words['en'].'.',
                'basis_ar' => 'لدى الكيان تسجيل ساري المفعول في: '.$words['ar'].'.',
                'evidence' => array_map(static fn (string $kind): string => 'registration:'.$kind, $held),
            ];
        }

        $recorded = array_values(array_intersect(self::FACT_EVIDENCE[$module] ?? [], $facts));

        if ($recorded !== []) {
            $words = InputWords::facts($recorded);

            return [
                'state' => self::APPLICABLE,
                'basis' => 'The entity\'s record includes: '.$words['en'].'.',
                'basis_ar' => 'يتضمن سجل الكيان: '.$words['ar'].'.',
                'evidence' => array_map(static fn (string $key): string => 'fact:'.$key, $recorded),
            ];
        }

        $withdrawn = array_values(array_intersect($kinds, $deregistered));

        if ($withdrawn !== []) {
            $words = InputWords::registrations($withdrawn);

            return [
                'state' => self::NOT_APPLICABLE,
                'basis' => 'The entity deregistered for: '.$words['en'].'. Nothing else on record says this applies.',
                'basis_ar' => 'ألغى الكيان تسجيله في: '.$words['ar'].'. ولا يوجد في السجل ما يدل على الانطباق غير ذلك.',
                'evidence' => array_map(static fn (string $kind): string => 'deregistration:'.$kind, $withdrawn),
            ];
        }

        return null;
    }

    /** @return array{state: string, basis: string, basis_ar: string, evidence: list<string>} */
    private function undecided(): array
    {
        return [
            'state' => self::UNKNOWN,
            'basis' => 'Nothing on record decides this yet: no approved rule, no registration and no recorded fact. '
                .'That does not mean it does not apply.',
            'basis_ar' => 'لا يوجد في السجل ما يحسم ذلك بعد: لا قاعدة معتمدة ولا تسجيل ولا واقعة مسجلة. '
                .'وهذا لا يعني أنها لا تنطبق.',
            'evidence' => [],
        ];
    }

    /** @return array{state: string, basis: string, basis_ar: string, evidence: list<string>} */
    private function unresearched(LegalEntity $entity): array
    {
        $country = $entity->jurisdiction_id === null ? null : Jurisdiction::query()->find($entity->jurisdiction_id);

        return [
            'state' => self::UNKNOWN,
            'basis' => sprintf(
                'No approved rules cover %s yet. No coverage means unknown, never compliant.',
                Figures::name($country?->name ?? (string) $entity->country_code),
            ),
            'basis_ar' => sprintf(
                'لا توجد قواعد معتمدة تغطي %s بعد. وغياب التغطية يعني أن الأمر غير معروف، لا أن الكيان ملتزم.',
                Figures::name($country?->name_ar ?? $country?->name ?? (string) $entity->country_code),
            ),
            'evidence' => [],
        ];
    }

    /**
     * @param  array<int, list<string>|null>  $reach
     * @return array<string, list<array{title: string, title_ar: string}>>
     */
    private function contestedIn(array $reach, CarbonImmutable $asOf): array
    {
        $found = [];

        foreach ($reach as $id => $only) {
            foreach ($this->rules->contested($id, $asOf) as [$rule, $module]) {
                if ($only !== null && ! in_array($module->key, $only, true)) {
                    continue;
                }

                $title = (string) $rule->title;
                $found[$module->key][] = ['title' => $title, 'title_ar' => (string) ($rule->title_ar ?: $title)];
            }
        }

        return $found;
    }

    /**
     * @param  list<RuleAnswer>  $answers
     * @return array<string, list<RuleAnswer>>
     */
    private function byModule(array $answers): array
    {
        $grouped = [];

        foreach ($answers as $answer) {
            $grouped[$answer->module->key][] = $answer;
        }

        return $grouped;
    }

    /**
     * @param  list<RuleAnswer>  $answers
     * @return array<int, array{title: string, title_ar: string}>
     */
    private function rulesIn(array $answers): array
    {
        $rules = [];

        foreach ($answers as $answer) {
            $title = (string) $answer->rule->title;
            $rules[(int) $answer->version->id] = [
                'title' => $title,
                'title_ar' => (string) ($answer->rule->title_ar ?: $title),
            ];
        }

        return $rules;
    }

    /**
     * @param  list<RuleAnswer>  $answers
     * @return array{en: string, ar: string}
     */
    private function missingIn(array $answers): array
    {
        $declared = [];
        $gaps = [];

        foreach ($answers as $answer) {
            $declared += is_array($answer->version->inputs) ? $answer->version->inputs : [];
            $gaps += $answer->gaps;
        }

        return InputWords::missing($declared, $gaps);
    }

    private function jurisdictionHasCoverage(LegalEntity $entity): bool
    {
        if ($entity->jurisdiction_id === null) {
            return false;
        }

        return Jurisdiction::query()->find($entity->jurisdiction_id)?->hasCoverage() === true;
    }

    /** @return list<string> */
    private function liveRegistrationKinds(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->active()
            ->inForceOn($asOf)
            ->distinct()
            ->pluck('kind')
            ->map(strval(...))
            ->values()
            ->all();
    }

    /**
     * Deregistered only. A suspended licence is one whose duties usually go on, and an expired one
     * is most often one nobody renewed.
     *
     * @return list<string>
     */
    private function deregisteredKinds(LegalEntity $entity): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->where('status', 'deregistered')
            ->distinct()
            ->pluck('kind')
            ->map(strval(...))
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function conclusiveFactKeys(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $keys = [];

        // One query per key: which provenance counts depends on the key.
        foreach (array_unique(array_merge(...array_values(self::FACT_EVIDENCE))) as $key) {
            $present = LegalEntityFact::query()
                ->where('legal_entity_id', $entity->id)
                ->ofKind($key)
                ->conclusive($key)
                ->standingOn($asOf)
                ->exists();

            if ($present) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
