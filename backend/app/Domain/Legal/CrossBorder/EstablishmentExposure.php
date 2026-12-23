<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether what an entity has on the ground abroad may amount to a permanent establishment there.
 *
 * It may say that an approved rule indicates exposure, or that one says there is none. It never says
 * that an establishment exists: that is a legal opinion, and it is recorded only as the conclusion
 * of a qualified person, through an approval of its own.
 */
final readonly class EstablishmentExposure
{
    public const EXPOSURE = 'exposure_indicated';

    public const NO_EXPOSURE = 'no_exposure';

    public function __construct(private AskedRules $rules) {}

    /**
     * What is recorded in each country the entity is not from.
     *
     * @return array<int, list<array{table: string, id: int, name: string|null, values: array<string, mixed>}>> keyed by jurisdiction
     */
    public function recordedAbroad(LegalEntity $entity, CarbonImmutable $on): array
    {
        $abroad = [];

        foreach (OnTheGround::recordedOn($entity, $on) as ['table' => $table, 'id' => $id, 'name' => $name, 'jurisdiction' => $where, 'values' => $values]) {
            $abroad[self::countryOf((int) $where->id)][] = ['table' => $table, 'id' => $id, 'name' => $name, 'values' => $values];
        }

        unset($abroad[self::homeOf($entity)]);
        ksort($abroad);

        return $abroad;
    }

    /**
     * @param  list<array{table: string, id: int, name: string|null, values: array<string, mixed>}>  $recorded
     * @return array<string, mixed>
     */
    public function put(LegalEntity $entity, int $jurisdictionId, array $recorded, CarbonImmutable $on): array
    {
        $case = [
            'question' => CrossBorderVocabulary::PERMANENT_ESTABLISHMENT,
            'jurisdiction_id' => $jurisdictionId,
            // The name of a site is for a reader and decides nothing, so it is not part of the case.
            'recorded' => array_map(static fn (array $row): array => [
                'table' => $row['table'], 'id' => $row['id'], 'values' => $row['values'],
            ], $recorded),
            'asked' => [], 'ambiguous' => [], 'silent' => [],
        ];

        foreach ($case['recorded'] as $index => $row) {
            $put = $this->rules->put(
                RuleOutcome::CROSS_BORDER_TREATMENT,
                static fn (LegalRuleVersion $version): bool => ($version->outcome['question'] ?? null) === CrossBorderVocabulary::PERMANENT_ESTABLISHMENT,
                [$jurisdictionId],
                $row['values'],
                $entity,
                $on,
            );

            foreach ($put['asked'] as $asked) {
                $case['asked'][] = ['about' => $index, ...$asked];
            }

            $case['ambiguous'] = $put['ambiguous'];
            $case['silent'] = $put['silent'];
        }

        return $case;
    }

    /**
     * Settled only where a rule says in so many words that there is no exposure, and says it of
     * every presence on record. Rules that merely failed to indicate one have not cleared anything.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     */
    public static function decide(array $case, Collection $versions): Decision
    {
        $where = (int) $case['jurisdiction_id'];

        if ($case['recorded'] === []) {
            return Decision::open([['key' => 'nothing_is_recorded_there']], [], $where);
        }

        if ($case['ambiguous'] !== []) {
            return Decision::forReview([[
                'key' => 'two_versions_of_a_rule_both_claim_the_date',
                'names' => array_column($case['ambiguous'], 'rule_key'),
            ]], null, $where, [], Permissions::LEGAL_APPROVE_RULES);
        }

        if ($case['asked'] === []) {
            return Decision::forReview([['key' => 'nobody_has_approved_a_rule_on_establishments_there']], null, $where);
        }

        $said = [self::EXPOSURE => [], self::NO_EXPOSURE => []];
        $needs = [];
        $cleared = [];

        foreach ($case['asked'] as $asked) {
            if ($asked['answer'] === RuleEvaluator::UNKNOWN) {
                $needs = [...$needs, ...$asked['needs']];
            }

            if ($asked['answer'] === RuleEvaluator::YES) {
                $answer = (string) ($versions->get($asked['rule_version_id'])?->outcome['answer'] ?? '');
                $said[$answer][] = ['about' => $asked['about'], 'rule_version_id' => $asked['rule_version_id']];
                $cleared[$asked['about']] = $answer === self::NO_EXPOSURE;
            }
        }

        if ($said[self::EXPOSURE] !== []) {
            return Decision::forReview(
                [['key' => 'a_rule_indicates_exposure']], self::EXPOSURE, $where, ['indicated_by' => $said[self::EXPOSURE]],
            );
        }

        if (in_array(RuleEvaluator::UNKNOWN, array_column($case['asked'], 'answer'), true)) {
            return Decision::open([$needs === []
                ? ['key' => 'a_rule_could_not_be_run']
                : ['key' => 'something_is_not_recorded', 'names' => array_values(array_unique($needs))],
            ], [], $where);
        }

        return count(array_filter($cleared)) === count($case['recorded'])
            ? Decision::settled(self::NO_EXPOSURE, $where, ['cleared_by' => $said[self::NO_EXPOSURE]])
            : Decision::forReview([['key' => 'no_rule_says_there_is_no_exposure']], null, $where);
    }

    /** The country a region belongs to, or the region where the register holds nothing above it. */
    public static function countryOf(int $jurisdictionId): int
    {
        foreach (Jurisdiction::query()->find($jurisdictionId)?->lineage() ?? [] as $node) {
            if ($node->level === 'country') {
                return (int) $node->id;
            }
        }

        return $jurisdictionId;
    }

    private static function homeOf(LegalEntity $entity): int
    {
        return self::countryOf((int) ($entity->jurisdiction_id ?? Jurisdiction::query()
            ->where('country_code', $entity->country_code)->where('level', 'country')->value('id')));
    }
}
