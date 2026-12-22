<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * The approved rules governing a date, read once per jurisdiction and kept for the run.
 *
 * A scenario asks the same place many questions: its registrations, its rates, its penalties, and
 * each again for every point of a sensitivity range. Reading the packs once is quicker, and it is
 * also what makes one answer rest on one state of the law.
 */
final class GoverningRules implements RuleSource
{
    /** @var array<string, array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}> */
    private array $settled = [];

    public function __construct(private readonly LawOfAPlace $rules = new LawOfAPlace) {}

    public function governingOn(int $jurisdictionId, string $date, array $kinds): array
    {
        $all = $this->settled[$jurisdictionId.'@'.$date] ??= $this->read($jurisdictionId, $date);

        return [
            'governing' => array_values(array_filter(
                $all['governing'],
                static fn (array $pair): bool => in_array((string) $pair[0]->kind, $kinds, true),
            )),
            'ambiguous' => $all['ambiguous'],
        ];
    }

    /**
     * What was read, in a form a run can keep.
     *
     * @return array{served: array<string, array{ids: list<int>, contested: list<array<string, mixed>>}>, versions: list<array<string, mixed>>}
     */
    public function kept(): array
    {
        $served = [];
        $versions = [];

        foreach ($this->settled as $asked => $all) {
            $served[$asked] = [
                'ids' => array_map(static fn (array $pair): int => (int) $pair[1]->id, $all['governing']),
                'contested' => $all['ambiguous'],
            ];

            foreach ($all['governing'] as [$rule, $version]) {
                $versions[(int) $version->id] = [
                    'id' => (int) $version->id,
                    'rule_key' => (string) $rule->key,
                    'title' => (string) $rule->title,
                    'title_ar' => (string) $rule->title_ar,
                    'version_label' => (string) $version->version_label,
                    'status' => (string) $version->status,
                    'pack' => $version->packVersion?->pack?->code,
                    'pack_version' => $version->packVersion?->version_label,
                    'digest' => self::digestOf($version),
                ];
            }
        }

        ksort($served);
        ksort($versions);

        return ['served' => $served, 'versions' => array_values($versions)];
    }

    /**
     * Everything a version says: when it applies, what it reads and what it concludes.
     *
     * Wider than the digest a reviewer signs, which covers the condition alone. A rate changed under
     * an unchanged condition changes a figure, and a reproduction has to notice.
     */
    public static function digestOf(LegalRuleVersion $version): string
    {
        return RuleExpression::digest([
            'expression' => $version->expression,
            'inputs' => $version->inputs,
            'outcome' => $version->outcome,
        ]);
    }

    /**
     * @return array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}
     */
    private function read(int $jurisdictionId, string $date): array
    {
        $settled = $this->rules->governingOn($jurisdictionId, $date, RuleOutcome::KINDS);

        // What every line cites, in one read rather than one per line.
        (new Collection(array_column($settled['governing'], 1)))->loadMissing(['packVersion.pack', 'sourceVersions.source.authority']);

        return $settled;
    }
}
