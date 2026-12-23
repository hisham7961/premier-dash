<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\ShareOf;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Legal\Tax\TaxType;
use App\Models\CountryPack;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the approved rules of a place say about its taxes, its reliefs and its penalties, and what
 * they leave unsaid.
 *
 * The advisor has no list of rates of its own. Everything here is read from the versions that govern
 * the day, through the same walk the tax centre uses, so the two cannot quote different law for one
 * place on one day.
 *
 * ## A rule with a condition is published as one
 *
 * A study is about a company nobody has formed, so no rule can be evaluated for it. The rate is
 * stated together with the questions it turns on, and never as the rate this company would pay.
 *
 * ## Silence is one of the answers
 *
 * Each tax this platform knows is listed whether or not a rule states it. A tax left out of the list
 * would be read as a tax that is not charged there.
 */
final class PlaceTaxRules
{
    public const STATED = 'stated';

    public const SILENT = 'silent';

    /** Two versions claim the day and nothing recorded says which replaced the other. */
    public const NOT_SETTLED = 'not_settled';

    private const RELIEF_KINDS = [RuleOutcome::EXEMPTION, RuleOutcome::LOSS_RELIEF, RuleOutcome::DOUBLE_TAX_RELIEF];

    public function __construct(private readonly LawOfAPlace $rules = new LawOfAPlace) {}

    /**
     * @return array{
     *     as_of: string,
     *     has_rules: bool,
     *     topics: list<array<string, mixed>>,
     *     taxes: list<array<string, mixed>>,
     *     reliefs: list<array<string, mixed>>,
     *     penalties: list<array<string, mixed>>,
     * }
     */
    public function for(int $jurisdictionId, string $on): array
    {
        $settled = $this->rules->governingOn($jurisdictionId, $on, RuleOutcome::KINDS);
        $governing = $settled['governing'];

        (new Collection(array_column($governing, 1)))->loadMissing(['packVersion.pack', 'sourceVersions']);

        $contested = $this->contested($settled['ambiguous']);

        return [
            'as_of' => $on,
            'has_rules' => $governing !== [] || $contested !== [],
            'topics' => self::topics($governing),
            'taxes' => $this->byTax([RuleOutcome::RATE], TaxType::ALL, $governing, $contested, $jurisdictionId),

            // No silent row per tax here. That a place states no relief is one sentence, and five
            // rows of it would read as five separate findings.
            'reliefs' => $this->byTax(self::RELIEF_KINDS, [], $governing, $contested, $jurisdictionId),
            'penalties' => self::penalties($governing, $jurisdictionId),
        ];
    }

    /**
     * The penalty rules somebody may name beside a risk they have read about: those in force today.
     * By name alone. What one charges is said beside the risk, to whoever may see it.
     *
     * @return list<array{rule_id: int, title: string, title_ar: string}>
     */
    public function penaltyRulesOf(int $jurisdictionId): array
    {
        $settled = $this->rules->governingOn($jurisdictionId, BusinessTime::today()->toDateString(), [RuleOutcome::PENALTY]);

        return array_map(static fn (array $line): array => [
            'rule_id' => (int) $line[0]->id, 'title' => (string) $line[0]->title, 'title_ar' => (string) $line[0]->title_ar,
        ], $settled['governing']);
    }

    /**
     * What each penalty rule charges, as it states it. Nothing here has been imposed on anybody.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<array<string, mixed>>
     */
    private static function penalties(array $governing, int $jurisdictionId): array
    {
        $lines = [];

        foreach ($governing as [$rule, $version]) {
            if ((string) $rule->kind === RuleOutcome::PENALTY) {
                [$schedule] = PenaltySchedule::read(is_array($version->outcome) ? $version->outcome : []);
                $lines[] = [...RuleCitation::of($rule, $version, $jurisdictionId), 'depends_on' => self::dependsOn($version), 'terms' => $schedule?->terms()];
            }
        }

        return $lines;
    }

    /**
     * The versions some published lines came from, with the texts each one cites.
     *
     * @param  list<int>  $ruleVersionIds
     * @param  list<string>  $with  what else a caller names of them
     * @return array<int, LegalRuleVersion>
     */
    public static function versions(array $ruleVersionIds, array $with = []): array
    {
        return LegalRuleVersion::query()->with(['sourceVersions', ...$with])->whereIn('id', array_unique($ruleVersionIds))->get()->keyBy('id')->all();
    }

    /**
     * Each subject the law has here, with how many approved rules speak on it.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<array<string, mixed>>
     */
    private static function topics(array $governing): array
    {
        $count = [];
        $packs = [];

        foreach ($governing as [, $version]) {
            $pack = $version->packVersion?->pack;
            $topic = (string) $pack?->topic;
            $count[$topic] = ($count[$topic] ?? 0) + 1;
            $packs[$topic][(string) $pack?->code] = [
                'code' => (string) $pack?->code,
                'version' => (string) $version->packVersion?->version_label,
            ];
        }

        $labels = RuleCitation::topics();

        return array_map(static fn (string $topic): array => [
            'topic' => $topic,
            'label' => $labels[$topic]['en'],
            'label_ar' => $labels[$topic]['ar'],
            'state' => isset($count[$topic]) ? self::STATED : self::SILENT,
            'rules' => $count[$topic] ?? 0,
            'packs' => array_values($packs[$topic] ?? []),
        ], CountryPack::TOPICS);
    }

    /**
     * The rules of these kinds, under the tax each is about.
     *
     * @param  list<string>  $kinds
     * @param  list<string>  $always  taxes listed even where nothing is stated
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @param  list<array{rule: LegalRule, tax: string, version_ids: list<int>}>  $contested
     * @return list<array<string, mixed>>
     */
    private function byTax(array $kinds, array $always, array $governing, array $contested, int $jurisdictionId): array
    {
        $lines = [];
        $clashes = [];

        foreach ($governing as [$rule, $version]) {
            if (in_array((string) $rule->kind, $kinds, true)) {
                $lines[self::taxOf($rule, $version)][] = $this->line($rule, $version, $jurisdictionId);
            }
        }

        foreach ($contested as $clash) {
            if (in_array((string) $clash['rule']->kind, $kinds, true)) {
                $clashes[$clash['tax']][] = [
                    'rule_key' => (string) $clash['rule']->key,
                    'title' => (string) $clash['rule']->title,
                    'title_ar' => (string) $clash['rule']->title_ar,
                    'rule_version_ids' => $clash['version_ids'],
                ];
            }
        }

        $labels = RuleCitation::taxes();
        $groups = [];

        foreach (array_keys($labels) as $tax) {
            $stated = $lines[$tax] ?? [];
            $open = $clashes[$tax] ?? [];

            if ($stated === [] && $open === [] && ! in_array($tax, $always, true)) {
                continue;
            }

            // What holds for everybody first, then what turns on something.
            usort($stated, static fn (array $a, array $b): int => [count($a['depends_on']), $a['rule_key']]
                <=> [count($b['depends_on']), $b['rule_key']]);

            $groups[] = [
                'tax' => $tax,
                'label' => $labels[$tax]['en'],
                'label_ar' => $labels[$tax]['ar'],
                'state' => match (true) {
                    $stated !== [] => self::STATED,
                    $open !== [] => self::NOT_SETTLED,
                    default => self::SILENT,
                },
                'lines' => $stated,
                'not_settled' => $open,
            ];
        }

        return $groups;
    }

    /**
     * One rule, with what it states and what it turns on.
     *
     * @return array<string, mixed>
     */
    private function line(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $outcome = is_array($version->outcome) ? $version->outcome : [];

        return [
            ...RuleCitation::of($rule, $version, $jurisdictionId),
            'kind' => (string) $rule->kind,
            ...match ((string) $rule->kind) {
                RuleOutcome::RATE => [
                    'rate' => self::text($outcome['rate'] ?? null),
                    'unit' => $outcome['unit'] ?? null,
                    'applies_per' => $outcome['applies_per'] ?? null,
                    'charged_on' => self::chargedOn($outcome),
                ],
                RuleOutcome::EXEMPTION => [
                    'scope' => $outcome['scope'] ?? null,
                    'full' => $outcome['full'] ?? null,
                    'rate' => self::text($outcome['rate'] ?? null),
                    'unit' => $outcome['unit'] ?? null,
                ],
                default => [
                    'carry_forward' => $outcome['carry_forward'] ?? null,
                    'carry_forward_years' => $outcome['carry_forward_years'] ?? null,
                    'carry_back_years' => $outcome['carry_back_years'] ?? null,
                    'cap' => self::text($outcome['cap'] ?? null),
                    'unit' => $outcome['unit'] ?? null,
                ],
            },
            'depends_on' => self::dependsOn($version),
        ];
    }

    /**
     * The questions a rule asks before it applies, by name and never with an answer.
     *
     * @return list<array{input: string, label: string, label_ar: string}>
     */
    private static function dependsOn(LegalRuleVersion $version): array
    {
        $declared = is_array($version->inputs) ? $version->inputs : [];

        return array_map(static function (string $name) use ($declared): array {
            $spec = $declared[$name] ?? null;
            [$label, $labelAr] = SuppositionName::called($name, is_array($spec) ? $spec : []);

            return ['input' => $name, 'label' => $label, 'label_ar' => $labelAr];
        }, RuleExpression::inputsRead($version->expression));
    }

    private static function taxOf(LegalRule $rule, LegalRuleVersion $version): string
    {
        return TaxType::of(is_array($version->outcome) ? $version->outcome : [], (string) $rule->key);
    }

    /**
     * The rules nothing settles, with enough read back to say which tax each is about.
     *
     * @param  list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>  $ambiguous
     * @return list<array{rule: LegalRule, tax: string, version_ids: list<int>}>
     */
    private function contested(array $ambiguous): array
    {
        if ($ambiguous === []) {
            return [];
        }

        $versions = LegalRuleVersion::query()
            ->whereIn('id', array_map(static fn (array $clash): int => $clash['version_ids'][0], $ambiguous))
            ->with('rule')
            ->get()
            ->keyBy('id');

        $found = [];

        foreach ($ambiguous as $clash) {
            $version = $versions->get($clash['version_ids'][0]);

            if ($version?->rule instanceof LegalRule) {
                $found[] = [
                    'rule' => $version->rule,
                    'tax' => self::taxOf($version->rule, $version),
                    'version_ids' => $clash['version_ids'],
                ];
            }
        }

        return $found;
    }

    /**
     * What a rate is charged on, in words. Null where its rule does not say.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{basis: string, label: string, label_ar: string}|null
     */
    private static function chargedOn(array $outcome): ?array
    {
        $said = ShareOf::said($outcome);

        return $said === null ? null : ['basis' => (string) ($outcome['basis'] ?? $outcome['taxable_base']), 'label' => $said['en'], 'label_ar' => $said['ar']];
    }

    /** A decimal as the rule wrote it. */
    private static function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }
}
