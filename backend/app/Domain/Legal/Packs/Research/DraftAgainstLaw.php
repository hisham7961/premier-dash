<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Monitoring\TextComparison;
use App\Domain\Legal\Packs\PackComparison;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPack;
use App\Models\LegalRule;
use App\Models\LegalRuleResearchProposal;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the drafts of one reading say beside what is approved for the same place today.
 *
 * Each draft is set beside the rule in force on the same matter: what they say in fields, and the passage each
 * was written from, article by article. It is a reading aid. It approves nothing and changes nothing, and where no
 * approved rule speaks of the matter it says so instead of comparing with the nearest one.
 */
final readonly class DraftAgainstLaw
{
    public const NEW = 'new';

    public const SAME = 'same';

    public const DIFFERS = 'differs';

    public function __construct(private RulesInForce $rules) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalRuleResearchRun $run): array
    {
        $today = BusinessTime::today()->toDateString();
        $drafts = $run->proposals()->with(['ruleVersion.rule.pack', 'ruleVersion.citations.sourceVersion.source:id,name,name_ar', 'sourceVersion.source:id,name,name_ar'])->get();
        $approved = $this->approvedBeside($run, $drafts, $today);

        return $drafts->map(static function (LegalRuleResearchProposal $made) use ($approved): array {
            $draft = $made->ruleVersion;
            $law = $approved[$draft->id] ?? null;
            $passage = $law === null ? null : LegalRuleResearchProposal::query()->where('legal_rule_version_id', $law->id)->value('passage');
            $differs = $law === null ? [] : array_values(array_filter(PackComparison::differences($law, $draft), static fn (array $one): bool => $one['code'] !== 'sources'));

            return [
                'draft' => ['version_id' => (int) $draft->id, 'title' => $draft->rule?->title, 'title_ar' => $draft->rule?->title_ar, 'kind_name' => RuleWords::say('kind.'.$draft->rule?->kind),
                    'source' => $made->sourceVersion?->source?->only(['id', 'name', 'name_ar']), 'passage' => $made->passage],
                'approved' => $law === null ? null : ['version_id' => (int) $law->id, 'title' => $law->rule?->title, 'title_ar' => $law->rule?->title_ar,
                    'effective_from' => $law->effective_from?->toDateString(), 'passage' => $passage],
                'says' => self::said($law === null ? self::NEW : ($differs === [] ? self::SAME : self::DIFFERS)),
                'differs' => $differs,
                // Null where nobody kept the passage the approved rule was written from.
                'passages' => $passage === null ? null : TextComparison::between((string) $passage, (string) $made->passage),
            ];
        })->values()->all();
    }

    /**
     * The rule in force that each draft would stand beside: its own earlier version, or else the only one of its
     * kind on the same subject. Where several are, none is picked.
     *
     * @param  Collection<int, LegalRuleResearchProposal>  $drafts
     * @return array<int, LegalRuleVersion>
     */
    private function approvedBeside(LegalRuleResearchRun $run, Collection $drafts, string $today): array
    {
        $found = [];

        $packs = CountryPack::query()->where('topic', $run->topic)->pluck('id')->map(intval(...))->all();

        foreach ($drafts as $made) {
            $rule = $made->ruleVersion?->rule;

            if ($rule === null) {
                continue;
            }

            $same = $this->rules->ofRule($rule, $today)['governing'];
            $same = $same !== [] ? $same : $this->rules->governingOn(
                (int) $run->jurisdiction_id, $today, [(string) $rule->kind], static fn (LegalRule $one): bool => in_array((int) $one->country_pack_id, $packs, true),
            )['governing'];

            if (count($same) === 1) {
                $found[(int) $made->legal_rule_version_id] = $same[0][1]->loadMissing(['rule', 'citations.sourceVersion.source:id,name,name_ar']);
            }
        }

        return $found;
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function said(string $code): array
    {
        return ['code' => $code, 'en' => (string) __('law_research.against.'.$code, locale: 'en'), 'ar' => (string) __('law_research.against.'.$code, locale: 'ar')];
    }
}
