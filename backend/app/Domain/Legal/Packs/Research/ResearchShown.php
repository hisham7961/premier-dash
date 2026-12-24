<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs\Research;

use App\Domain\Legal\Packs\RuleSheet;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRuleResearchProposal;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalRuleResearchText;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\User;

/** What is said of the runs over a place: in a line, and whole with the drafts and what each stands on. */
final readonly class ResearchShown
{
    public function __construct(private DraftsFromLaw $model) {}

    /** @return array<string, mixed> */
    public static function line(LegalRuleResearchRun $run): array
    {
        $run->loadMissing(['texts', 'asker:id,name']);
        $leftOut = array_filter($run->left_out ?? []);

        return [
            ...$run->only(['id', 'topic', 'model']),
            'topic_name' => RuleCitation::topics()[$run->topic] ?? null,
            'state' => ['code' => $run->state, ...self::say('state.'.$run->state)],
            'why' => $run->why === null ? null : ['code' => $run->why, ...self::say('why.'.$run->why)],
            'is_under_way' => $run->isUnderWay(),
            // Whoever asked, or whoever it was paid for by where the legal officer began it.
            'asked_by' => $run->asker?->name,
            'begun_by_officer' => (bool) $run->begun_by_officer,
            'asked_at' => $run->asked_at?->toIso8601String(),
            'ended_at' => $run->ended_at?->toIso8601String(),
            'texts' => $run->texts->count(),
            'letters' => (int) $run->texts->sum('letters'),
            'letters_read' => (int) $run->texts->sum('letters_read'),
            'drafts' => (int) ($run->proposals_count ?? $run->proposals()->count()),
            'not_written' => array_map(static fn (string $why, int $count): array => ['code' => $why, 'count' => $count, ...self::say('left_out.'.$why)], array_keys($leftOut), $leftOut),
        ];
    }

    /** @return array<string, mixed> */
    public static function whole(LegalRuleResearchRun $run): array
    {
        // Without the words of the texts, which can be whole laws.
        $text = static fn ($version) => $version->select(['id', 'legal_source_id', 'version_label', 'article_section', 'original_language', 'effective_from'])->with('source:id,name,name_ar');
        $run->load(['texts.sourceVersion' => $text, 'packVersion', 'proposals.ruleVersion.rule', 'proposals.ruleVersion.packVersion', 'proposals.sourceVersion' => $text]);

        return [
            ...self::line($run),
            'pack' => $run->packVersion === null ? null : [
                'id' => (int) $run->packVersion->country_pack_id,
                'version_id' => (int) $run->packVersion->id,
                'version_label' => $run->packVersion->version_label,
            ],
            'read' => $run->texts->map(static fn (LegalRuleResearchText $text): array => [
                ...self::text($text->sourceVersion),
                'letters' => $text->letters,
                'letters_read' => $text->letters_read,
                'held_back' => $text->held_back,
            ])->all(),
            'written' => $run->proposals->map(static function (LegalRuleResearchProposal $made): array {
                $version = $made->ruleVersion;

                return [
                    'version_id' => (int) $version->id,
                    'title' => $version->rule?->title,
                    'title_ar' => $version->rule?->title_ar,
                    'kind_name' => RuleWords::say('kind.'.$version->rule?->kind),
                    'gives' => RuleWords::outcome((string) $version->rule?->kind, is_array($version->outcome) ? $version->outcome : []),
                    'worded' => RuleWords::say('status.'.RuleSheet::standing($version)),
                    'status' => $version->status,
                    'provenance' => $version->provenance,
                    'confidence' => $version->confidence === null ? null : (string) $version->confidence,
                    'stands_on' => self::standsOn($made),
                ];
            })->all(),
        ];
    }

    /**
     * The words a model's draft of a rule stands on, for the rule's own page. Null for any other rule.
     *
     * @return array<string, mixed>|null
     */
    public static function behind(LegalRuleVersion $version): ?array
    {
        $made = LegalRuleResearchProposal::query()->with(['sourceVersion.source', 'ruleVersion.rule'])->where('legal_rule_version_id', $version->id)->first();

        return $made === null ? null : self::standsOn($made);
    }

    /**
     * Whether a run can be asked for here, over which texts, and where a rule is written by hand.
     *
     * @return array<string, mixed>
     */
    public function offer(Jurisdiction $place, User $reader): array
    {
        $packs = CountryPack::query()->real()->where('jurisdiction_id', $place->id)->pluck('id', 'topic');

        return [
            'may_ask' => PlaceResearch::mayAsk($reader),
            'no_model' => $this->model->whyNot(),
            'texts' => PlaceResearch::textsOf($place)->map(static fn (LegalSourceVersion $text): array => [
                ...self::text($text), 'letters' => (int) $text->getAttribute('letters'),
            ])->all(),
            // Past this the end of a text stays unread, and the run says so.
            'letters_at_most' => PlaceResearch::LETTERS_AT_ONCE * PlaceResearch::PARTS,
            'subjects' => array_map(static fn (string $code, array $name): array => [
                'code' => $code, ...$name, 'pack_id' => isset($packs[$code]) ? (int) $packs[$code] : null,
            ], array_keys(RuleCitation::topics()), RuleCitation::topics()),
        ];
    }

    /** @return array<string, mixed> */
    private static function standsOn(LegalRuleResearchProposal $made): array
    {
        return [
            ...self::text($made->sourceVersion),
            'passage' => $made->passage,
            'language' => $made->sourceVersion?->original_language,
            'run_id' => (int) $made->legal_rule_research_run_id,
            // Figures of the rule as it stands today that the passage does not have in digits.
            'to_compare' => FiguresOfARule::notIn($made->passage, $made->ruleVersion),
            'days_to_settle' => FiguresOfARule::daysNotIn($made->passage, $made->ruleVersion),
        ];
    }

    /** @return array<string, mixed> */
    private static function text(?LegalSourceVersion $text): array
    {
        return [
            'source_version_id' => $text === null ? null : (int) $text->id,
            'source' => $text?->source?->only(['id', 'name', 'name_ar']),
            'version_label' => $text?->version_label,
            'article_section' => $text?->article_section,
            'effective_from' => $text?->effective_from?->toDateString(),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function say(string $key): array
    {
        return ['en' => (string) __('legal_research.'.$key, locale: 'en'), 'ar' => (string) __('legal_research.'.$key, locale: 'ar')];
    }
}
