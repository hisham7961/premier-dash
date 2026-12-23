<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleResearchProposal;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The next version of a pack, started from one that is on record.
 *
 * A version that does not carry a rule has dropped it, so a pack is never amended by writing down
 * only what changed: every rule comes along, as a draft, with its sources and its cases, and the one
 * that changed is then corrected.
 *
 * Going back to an earlier version is the same act. What was replaced is not brought back into force,
 * because it already says what the law was on its own days: its wording is written down again as a new
 * version, from the day it applies again, and goes the whole way like any other.
 */
final readonly class NextVersion
{
    public function __construct(
        private CountryPackRegistry $packs,
        private LegalRuleRegistry $rules,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  its name, its dates and what it says about itself
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    public function from(CountryPackVersion $source, array $attributes, User $by): array
    {
        DB::beginTransaction();

        try {
            [$next, $problems] = $this->written($source, $attributes, $by);
            // All of them or none: a next version with a rule missing would drop that rule.
            $problems === [] ? DB::commit() : DB::rollBack();
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        return $problems === [] ? [$next?->fresh(), []] : [null, $problems];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    private function written(CountryPackVersion $source, array $attributes, User $by): array
    {
        $pack = $source->pack()->firstOrFail();
        [$next, $problems] = $this->packs->recordVersion($pack, [
            ...$attributes,
            'supersedes_id' => $pack->activeVersion()?->id,
        ], $by);

        if ($next !== null) {
            foreach (PackComparison::rulesOf($source) as $version) {
                array_push($problems, ...$this->carry($version, $next, $by));
            }
        }

        return [$next, array_values(array_unique($problems))];
    }

    /** @return list<string> */
    private function carry(LegalRuleVersion $version, CountryPackVersion $next, User $by): array
    {
        $rule = $version->rule()->firstOrFail();
        $said = [
            'version_label' => LegalRuleRegistry::freeLabel($rule, (string) $next->version_label),
            'expression' => $version->expression,
            'inputs' => $version->inputs ?? [],
            'outcome' => $version->outcome ?? [],
            'cases' => $version->cases ?? [],
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'supersedes_id' => $rule->activeVersion()?->id,
        ];

        // A model's draft nobody answered for is still that.
        [$carried, $problems] = $version->isProposal()
            ? $this->rules->propose($rule, $next, $said, $by, $version->confidence === null ? null : (string) $version->confidence)
            : $this->rules->recordVersion($rule, $next, $said, $by);

        if ($carried === null) {
            return $problems;
        }

        foreach ($version->citations as $citation) {
            [$cited, $problems] = $this->rules->cite($carried, (int) $citation->legal_source_version_id, $citation->article());

            if ($cited === null) {
                return $problems;
            }
        }

        // The words a model's draft stands on go where the draft goes, as long as it still cites the text.
        $stood = LegalRuleResearchProposal::query()->where('legal_rule_version_id', $version->id)
            ->whereIn('legal_source_version_id', $version->citations->pluck('legal_source_version_id'))->first();
        $stood?->replicate()->fill(['legal_rule_version_id' => $carried->id, 'carried_from_id' => $stood->id])->save();

        return [];
    }
}
