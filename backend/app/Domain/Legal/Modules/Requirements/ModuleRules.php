<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\HeldSet;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\SetCompleteness;
use App\Models\ComplianceRecord;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The approved rules of the compliance modules, asked about one entity.
 *
 * Nothing is evaluated here. Which rules govern is {@see RulesInForce}'s answer, the facts are
 * {@see FactEvidence}'s and the verdict is the rule version's own. What this adds is who the
 * question is about: each verified activity in turn, because "hosting" and "retail" owe different
 * things, and each classed service where a rule asks how a service is classed.
 */
final readonly class ModuleRules
{
    /** The kinds of rule that put a duty on somebody. A rate or a penalty does not. */
    public const DUTY_KINDS = [
        RuleOutcome::APPLICABILITY,
        RuleOutcome::FILING_REQUIREMENT,
        RuleOutcome::RECORD_KEEPING,
        RuleOutcome::REGISTRATION_THRESHOLD,
    ];

    private const ACTIVITY_KEYS = [LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::LICENSED_ACTIVITY];

    /** The gap {@see FactEvidence} names when an entity has several and the rule reads one. */
    private const SEVERAL = 'the_entity_has_several_and_the_rule_reads_one';

    public function __construct(
        private RulesInForce $rules,
    ) {}

    /**
     * Every country whose rules are put to this entity, each with the modules it is asked about.
     *
     * Null is all of them: the countries the obligation engine finds it set up in. A country that
     * reaches it from abroad is asked about what reaches that far and nothing else. The bloc whose
     * regulation somebody determined applies is asked about privacy, and a market it sells in about
     * what a seller owes there.
     *
     * @return array<int, list<string>|null>
     */
    public function reach(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $reach = array_fill_keys(EntityJurisdictions::idsOn($entity, $asOf->toDateString()), null);
        $abroad = [ComplianceModuleRegistry::PRIVACY => array_filter([PrivacyRegime::blocFor($entity, $asOf)])];
        $markets = Markets::of($entity, $asOf);

        foreach (ComplianceModuleRegistry::every() as $module) {
            if ($module->followsTheMarket) {
                $abroad[$module->key] = Markets::reaching($entity, $module, $markets);
            }
        }

        foreach ($abroad as $module => $countries) {
            foreach ($countries as $id) {
                if (! array_key_exists($id, $reach) || $reach[$id] !== null) {
                    $reach[$id][] = $module;
                }
            }
        }

        return $reach;
    }

    /**
     * The countries whose rules reach this entity in one module, or in every module where none is named.
     *
     * @return list<int>
     */
    public function jurisdictionsOf(LegalEntity $entity, CarbonImmutable $asOf, ?string $module = null): array
    {
        return self::reaching($this->reach($entity, $asOf), $module);
    }

    /**
     * @param  array<int, list<string>|null>  $reach
     * @return list<int>
     */
    public static function reaching(array $reach, ?string $module): array
    {
        return array_keys(array_filter($reach, static fn (?array $only): bool => $only === null || in_array($module, $only, true)));
    }

    /**
     * Every duty rule of every module in force for this entity, answered.
     *
     * @return list<RuleAnswer>
     */
    public function answersFor(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $activities = $this->activities($entity, $asOf);
        $cycles = new FilingCycles($entity);
        $answers = [];

        foreach ($this->reach($entity, $asOf) as $jurisdictionId => $only) {
            foreach ($this->governing($jurisdictionId, $asOf) as [$rule, $version, $topic, $module]) {
                if ($only !== null && ! in_array($module->key, $only, true)) {
                    continue;
                }

                $declared = is_array($version->inputs) ? $version->inputs : [];
                $subjects = $this->subjectsOf($entity, $module->kinds(), $declared, $jurisdictionId);
                $here = [];

                // Of what the entity does, what it does where this rule is. The rest is not asked about.
                foreach ($activities as $key => $facts) {
                    $here[$key] = FactEvidence::holdingAt($version, $key, RuleInputs::STRING, $facts);
                }

                $held = self::codesOf($here);
                $begins = FirstPeriod::of($rule, $version);
                $place = $begins === null ? null : Jurisdiction::query()->find($jurisdictionId);

                foreach ($subjects ?? [[null, []]] as [$recordId, $supplied]) {
                    [$evidence, $gaps] = FactEvidence::gather($entity, $declared, $asOf, $supplied, place: $version);

                    foreach ($this->askedAbout($declared, $evidence, $gaps, $held) as [$activity, $asked, $missing]) {
                        $verdict = $this->verdictOf($version, $asked);
                        $begun = $place === null ? null : $begins?->besideOn($verdict, $entity, $place, $asOf, $cycles);

                        $answers[] = new RuleAnswer(
                            module: $module,
                            jurisdictionId: $jurisdictionId,
                            topic: $topic,
                            rule: $rule,
                            version: $version,
                            verdict: $begun['verdict'] ?? $verdict,
                            gaps: $missing + ($begun['gaps'] ?? []),
                            activity: $activity,
                            recordId: $recordId,
                        );
                    }
                }
            }
        }

        return $answers;
    }

    /**
     * The duty rules that govern in one country on a day, each with the module it belongs to.
     *
     * `$owned: false` keeps the rules no module claims, whose module is then null.
     *
     * @return list<array{0: LegalRule, 1: LegalRuleVersion, 2: string, 3: ComplianceModule|null}>
     */
    public function governing(int $jurisdictionId, CarbonImmutable $asOf, bool $owned = true): array
    {
        $found = [];
        $topics = CountryPack::query()->where('jurisdiction_id', $jurisdictionId)->pluck('topic', 'id');

        foreach ($this->rules->governingOn($jurisdictionId, $asOf->toDateString(), self::DUTY_KINDS)['governing'] as [$rule, $version]) {
            $topic = (string) ($topics[$rule->country_pack_id] ?? '');
            $module = ComplianceModuleRegistry::forRule($rule, $topic);

            if ($module !== null || ! $owned) {
                $found[] = [$rule, $version, $topic, $module];
            }
        }

        return $found;
    }

    /**
     * The duty rules two approved versions both claim on a day, with the module each belongs to.
     *
     * Nothing is concluded from one of these, and leaving one out in silence would read as a duty
     * that is not there.
     *
     * @return list<array{0: LegalRule, 1: ComplianceModule}>
     */
    public function contested(int $jurisdictionId, CarbonImmutable $asOf): array
    {
        $ambiguous = $this->rules->governingOn($jurisdictionId, $asOf->toDateString(), self::DUTY_KINDS)['ambiguous'];

        if ($ambiguous === []) {
            return [];
        }

        $topics = CountryPack::query()->where('jurisdiction_id', $jurisdictionId)->pluck('topic', 'id');
        $found = [];

        foreach (LegalRule::query()->whereKey(array_column($ambiguous, 'rule_id'))->orderBy('id')->get() as $rule) {
            $module = ComplianceModuleRegistry::forRule($rule, (string) ($topics[$rule->country_pack_id] ?? ''));

            if ($module !== null) {
                $found[] = [$rule, $module];
            }
        }

        return $found;
    }

    /**
     * The codes of the activities somebody has verified, by the fact they are recorded under.
     *
     * One unverified activity leaves the whole list unknown to a rule. That is
     * {@see FactEvidence}'s standard and not this class's: this list says which question to ask,
     * and the evidence decides whether it can be answered.
     *
     * @return array<string, list<string>>
     */
    public function activityCodes(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        return self::codesOf($this->activities($entity, $asOf));
    }

    /**
     * What the entity's file calls each of those activities, by its code.
     *
     * @return array<string, string>
     */
    public function activityNames(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        return array_replace(...array_values(self::named($this->activities($entity, $asOf))));
    }

    /** @return array<string, list<LegalEntityFact>> by the fact they are recorded under */
    private function activities(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $found = [];

        foreach (self::ACTIVITY_KEYS as $key) {
            $found[$key] = LegalEntityFact::query()
                ->where('legal_entity_id', $entity->id)
                ->ofKind($key)
                ->conclusive($key)
                ->standingOn($asOf)
                ->get()
                ->all();
        }

        return $found;
    }

    /**
     * @param  array<string, list<LegalEntityFact>>  $activities
     * @return array<string, array<string, string>> by fact key, then the name recorded for each code
     */
    private static function named(array $activities): array
    {
        return array_map(static function (array $facts): array {
            $named = [];

            foreach ($facts as $fact) {
                $code = is_array($fact->value) ? ($fact->value['code'] ?? null) : null;

                if (is_string($code) && $code !== '') {
                    $named[$code] = is_string($fact->value['label'] ?? null) ? $fact->value['label'] : $code;
                }
            }

            return $named;
        }, $activities);
    }

    /**
     * @param  array<string, list<LegalEntityFact>>  $activities
     * @return array<string, list<string>>
     */
    private static function codesOf(array $activities): array
    {
        return array_map(static function (array $named): array {
            $codes = array_map(strval(...), array_keys($named));
            sort($codes);

            return $codes;
        }, self::named($activities));
    }

    /**
     * The same question once per activity, where the entity carries on several.
     *
     * A rule reading "the activity" has no answer for an entity with two, so it would be undecided
     * for exactly the businesses that owe the most. Asked about each in turn it is not, and what
     * is learnt is which of the two the duty belongs to. Every other input keeps its one answer.
     *
     * @param  array<string, mixed>  $declared
     * @param  array<string, mixed>  $evidence
     * @param  array<string, string>  $gaps
     * @param  array<string, list<string>>  $held
     * @return list<array{0: string|null, 1: array<string, mixed>, 2: array<string, string>}>
     */
    private function askedAbout(array $declared, array $evidence, array $gaps, array $held): array
    {
        $open = [];
        $answered = [];

        foreach ($declared as $name => $input) {
            if (! is_array($input) || ! in_array($input['fact_key'] ?? null, self::ACTIVITY_KEYS, true)) {
                continue;
            }

            $isSet = ($input['reads'] ?? RuleInputs::READS_ONE) === RuleInputs::READS_SET;

            if ($isSet && isset($evidence[$name])) {
                $open[(string) $name] = [(string) $input['fact_key'], true];
            } elseif (($gaps[$name] ?? null) === self::SEVERAL) {
                $open[(string) $name] = [(string) $input['fact_key'], false];
            } elseif (is_string($evidence[$name] ?? null)) {
                $answered[$evidence[$name]] = true;
            }
        }

        if ($open === []) {
            return [[count($answered) === 1 ? (string) array_key_first($answered) : null, $evidence, $gaps]];
        }

        $codes = array_values(array_unique(array_merge(
            ...array_map(static fn (array $input): array => $held[$input[0]] ?? [], array_values($open)),
        )));
        sort($codes);

        $asked = [];

        foreach ($codes as $code) {
            $one = $evidence;
            $missing = $gaps;

            foreach ($open as $name => [$key, $isSet]) {
                if (! in_array($code, $held[$key] ?? [], true)) {
                    continue;
                }

                $one[$name] = $isSet
                    ? (new HeldSet([$code], SetCompleteness::THE_RECORD_IS_OPEN))->toEvidence()
                    : $code;
                unset($missing[$name]);
            }

            $asked[] = [$code, $one, $missing];
        }

        return $asked === [] ? [[null, $evidence, $gaps]] : $asked;
    }

    /**
     * The records a rule is asked about, or null where it is about the entity itself.
     *
     * An empty list is a real answer: the rule is about classed services and none is classed, so it
     * is asked about nothing. The record that has no class says so on its own line.
     *
     * @param  array<string, RecordKind>  $kinds
     * @param  array<string, mixed>  $declared
     * @return list<array{0: int, 1: array<string, mixed>}>|null
     */
    private function subjectsOf(LegalEntity $entity, array $kinds, array $declared, int $jurisdictionId): ?array
    {
        $wanted = array_keys(array_filter(
            $declared,
            static fn (mixed $input): bool => is_array($input) && ($input['source'] ?? null) === RuleInputs::FROM_SUPPLIED,
        ));

        foreach ($kinds as $kind) {
            $served = array_intersect_key($kind->supplies, array_flip($wanted));

            if ($served === []) {
                continue;
            }

            $subjects = [];

            $records = ComplianceRecord::query()
                ->where('legal_entity_id', $entity->id)
                ->ofKind($kind->key)
                ->live()
                ->where(fn ($q) => $q->whereNull('jurisdiction_id')->orWhere('jurisdiction_id', $jurisdictionId))
                ->orderBy('id')
                ->get();

            foreach ($records as $record) {
                $supplied = [];

                foreach ($served as $input => $field) {
                    $value = $record->fieldValue($field);

                    if (is_string($value) && $value !== '') {
                        $supplied[$input] = $value;
                    }
                }

                if (count($supplied) === count($served)) {
                    $subjects[] = [(int) $record->id, $supplied];
                }
            }

            return $subjects;
        }

        return null;
    }

    /** @param  array<string, mixed>  $evidence */
    private function verdictOf(LegalRuleVersion $version, array $evidence): RuleVerdict
    {
        try {
            return $version->evaluate($evidence);
        } catch (Throwable $corrupted) {
            Log::warning('A stored rule could not be evaluated for a compliance module.', [
                'legal_rule_version_id' => (int) $version->id,
                // The class, never the message: a message that quoted a value would put it in a log.
                'exception' => $corrupted::class,
            ]);

            return RuleVerdict::couldNotBeEvaluated();
        }
    }
}
