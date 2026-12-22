<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\Rules\RecordQuestion;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The approved rules of some countries, each asked one question about one recorded thing.
 *
 * What comes back is a case and not an answer: the rule versions asked, what each was answered
 * from, what it could not read, and which countries have no approved rule at all. It is written
 * down as it stands, so the same rules can be asked the same thing again later.
 */
final readonly class AskedRules
{
    public function __construct(private RulesInForce $rules) {}

    /**
     * @param  callable(LegalRuleVersion): bool  $speaksToIt  whether a version answers this question
     * @param  list<int>  $jurisdictionIds
     * @param  array<string, mixed>  $values  keyed by `RecordAttribute`
     * @return array{
     *     asked: list<array{jurisdiction_id: int, rule_version_id: int, held: array<string, mixed>, protected: list<string>, gaps: array<string, string>, needs: list<string>, answer: string}>,
     *     ambiguous: list<array{jurisdiction_id: int, rule_key: string, version_ids: list<int>}>,
     *     silent: list<int>
     * }
     */
    public function put(
        string $kind,
        callable $speaksToIt,
        array $jurisdictionIds,
        array $values,
        LegalEntity $entity,
        CarbonImmutable $on,
    ): array {
        $case = ['asked' => [], 'ambiguous' => [], 'silent' => []];

        foreach (array_values(array_unique($jurisdictionIds)) as $id) {
            $found = $this->rules->governingOn($id, $on->toDateString(), [$kind]);
            $spoke = false;

            foreach ($found['governing'] as [, $version]) {
                if ($speaksToIt($version)) {
                    $spoke = true;
                    $case['asked'][] = self::ask($id, $version, $values, $entity, $on);
                }
            }

            foreach ($found['ambiguous'] as $tie) {
                if (LegalRuleVersion::query()->with('rule')->whereKey($tie['version_ids'])->get()->contains($speaksToIt)) {
                    $spoke = true;
                    $case['ambiguous'][] = [
                        'jurisdiction_id' => $id,
                        'rule_key' => $tie['rule_key'],
                        'version_ids' => $tie['version_ids'],
                    ];
                }
            }

            if (! $spoke) {
                $case['silent'][] = $id;
            }
        }

        return $case;
    }

    /**
     * The same questions put again from what the case kept, with each answer replaced.
     *
     * A protected value is not in a case. It is read again from the row it came from, through
     * `$protected`, and where nobody can the answer that was given stands.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     * @param  array<string, mixed>  $protected  keyed by `RecordAttribute`
     * @return array<string, mixed>
     */
    public static function putAgain(array $case, Collection $versions, array $protected = []): array
    {
        foreach ($case['asked'] as $index => $asked) {
            $version = $versions->get($asked['rule_version_id']);
            $evidence = $asked['held'];

            foreach ($asked['protected'] as $input) {
                $evidence[$input] = $protected[(string) ($version?->inputs[$input]['record_key'] ?? '')] ?? null;
            }

            if ($version instanceof LegalRuleVersion && ! in_array(null, $evidence, true)) {
                $case['asked'][$index]['answer'] = RecordQuestion::askAgain($version, $evidence)->answer;
            }
        }

        return $case;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{jurisdiction_id: int, rule_version_id: int, held: array<string, mixed>, protected: list<string>, gaps: array<string, string>, needs: list<string>, answer: string}
     */
    private static function ask(int $jurisdictionId, LegalRuleVersion $version, array $values, LegalEntity $entity, CarbonImmutable $on): array
    {
        $answer = RecordQuestion::ask($version, $values, $entity, $on);
        $needs = [];

        foreach (array_keys($answer['gaps']) as $input) {
            $declared = $version->inputs[$input] ?? [];
            $needs[] = ($declared['source'] ?? null) === RuleInputs::FROM_RECORD
                ? (string) $declared['record_key']
                : (string) $input;
        }

        /** @var RuleVerdict $verdict */
        $verdict = $answer['verdict'];

        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_version_id' => (int) $version->id,
            'held' => $answer['held'],
            'protected' => $answer['protected'],
            'gaps' => $answer['gaps'],
            'needs' => array_values(array_unique($needs)),
            'answer' => $verdict->answer,
        ];
    }
}
