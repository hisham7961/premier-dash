<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Packs\PackComparison;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Support\Reading\TextComparison;
use App\Models\CountryPack;
use App\Models\LegalRule;
use App\Models\LegalRuleResearchProposal;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the drafts of one reading say beside what is approved for the same place today.
 *
 * Each draft is set beside the rule in force on the same matter: what they say in fields, and the passage each
 * was written from, article by article. It is a reading aid. It approves nothing and changes nothing. Where several
 * approved rules speak of the matter, or one that begins on a later day, they are named and none is picked. That
 * there is none is said only where neither is.
 */
final readonly class DraftAgainstLaw
{
    public const NEW = 'new';

    public const SAME = 'same';

    public const DIFFERS = 'differs';

    public const SEVERAL = 'several';

    public const LATER = 'later';

    public function __construct(private RulesInForce $rules) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalRuleResearchRun $run): array
    {
        $today = BusinessTime::today()->toDateString();
        $drafts = $run->proposals()->with(['ruleVersion.rule.pack', 'ruleVersion.citations.sourceVersion.source:id,name,name_ar', 'sourceVersion.source:id,name,name_ar'])->get();
        $beside = $this->approvedBeside($run, $drafts, $today);

        return $drafts->map(static function (LegalRuleResearchProposal $made) use ($beside): array {
            $draft = $made->ruleVersion;
            ['now' => $now, 'later' => $later] = $beside[(int) $draft->id] ?? ['now' => [], 'later' => []];
            $law = count($now) === 1 ? $now[0] : null;
            $passage = $law === null ? null : LegalRuleResearchProposal::query()->where('legal_rule_version_id', $law->id)->value('passage');
            $differs = $law === null ? [] : array_values(array_filter(PackComparison::differences($law, $draft), static fn (array $one): bool => $one['code'] !== 'sources'));

            return [
                'draft' => ['version_id' => (int) $draft->id, 'title' => $draft->rule?->title, 'title_ar' => $draft->rule?->title_ar, 'kind_name' => RuleWords::say('kind.'.$draft->rule?->kind),
                    'source' => $made->sourceVersion?->source?->only(['id', 'name', 'name_ar']), 'passage' => $made->passage],
                'approved' => $law === null ? null : [...self::named($law), 'passage' => $passage],
                'says' => self::said(match (true) {
                    $law !== null => $differs === [] ? self::SAME : self::DIFFERS,
                    $now !== [] => self::SEVERAL,
                    default => $later === [] ? self::NEW : self::LATER,
                }),
                // The other approved rules on the matter: each of several, and whatever begins later.
                'others' => [...array_map(self::named(...), $law === null ? $now : []), ...array_map(self::named(...), $later)],
                'differs' => $differs,
                // Null where nobody kept the passage the approved rule was written from.
                'passages' => $passage === null ? null : TextComparison::between((string) $passage, (string) $made->passage),
            ];
        })->values()->all();
    }

    /**
     * The approved rules each draft would stand beside: its own earlier version, or else those of its kind on the
     * same subject. Those of today, and those approved for a later day.
     *
     * @param  Collection<int, LegalRuleResearchProposal>  $drafts
     * @return array<int, array{now: list<LegalRuleVersion>, later: list<LegalRuleVersion>}>
     */
    private function approvedBeside(LegalRuleResearchRun $run, Collection $drafts, string $today): array
    {
        $packs = CountryPack::query()->where('topic', $run->topic)->pluck('id')->map(intval(...))->all();
        $found = [];

        foreach ($drafts as $made) {
            $rule = $made->ruleVersion?->rule;

            if ($rule === null) {
                continue;
            }

            $own = $this->approved((int) $run->jurisdiction_id, $rule, $today, static fn (LegalRule $one): bool => (int) $one->id === (int) $rule->id);
            $found[(int) $made->legal_rule_version_id] = $own['now'] !== [] ? $own
                : $this->approved((int) $run->jurisdiction_id, $rule, $today, static fn (LegalRule $one): bool => in_array((int) $one->country_pack_id, $packs, true));
        }

        return $found;
    }

    /**
     * @param  Closure(LegalRule): bool  $about
     * @return array{now: list<LegalRuleVersion>, later: list<LegalRuleVersion>}
     */
    private function approved(int $place, LegalRule $rule, string $today, Closure $about): array
    {
        $ids = array_map(
            // Two versions that claim one day are both approved, and which of them holds is not settled here.
            static fn (array $stretch): array => [...array_map(static fn (array $pair): int => (int) $pair[1]->id, $stretch['governing']), ...array_merge([], ...array_column($stretch['ambiguous'], 'version_ids'))],
            $this->rules->stretchesOf($place, $today, '9999-12-31', [(string) $rule->kind], $about),
        );
        $now = array_values(array_unique($ids[0] ?? []));
        $later = array_values(array_diff(array_unique(array_merge([], ...array_slice($ids, 1))), $now));
        $versions = LegalRuleVersion::query()->with(['rule', 'citations.sourceVersion.source:id,name,name_ar'])->findMany([...$now, ...$later])->keyBy('id');
        $those = static fn (array $ids): array => array_values(array_filter(array_map(static fn (int $id): ?LegalRuleVersion => $versions->get($id), $ids)));

        return ['now' => $those($now), 'later' => $those($later)];
    }

    /** @return array<string, mixed> */
    private static function named(LegalRuleVersion $law): array
    {
        return ['version_id' => (int) $law->id, 'title' => $law->rule?->title, 'title_ar' => $law->rule?->title_ar, 'effective_from' => $law->effective_from?->toDateString()];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function said(string $code): array
    {
        return ['code' => $code, 'en' => (string) __('law_research.against.'.$code, locale: 'en'), 'ar' => (string) __('law_research.against.'.$code, locale: 'ar')];
    }
}
