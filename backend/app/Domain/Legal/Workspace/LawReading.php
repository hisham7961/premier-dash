<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\OutcomeWords;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;

/**
 * What the approved rules say in one place on one day.
 *
 * Public law and nothing else: no entity, no figure of anybody's and no file is read here, so that
 * what a company has on record can never be mistaken for what the law asks. A version whose dates do
 * not cover the day is not in the answer, and two that both claim it are reported as unsettled.
 */
final readonly class LawReading
{
    public function __construct(private LawOfAPlace $law, private RulesInForce $rules) {}

    /**
     * @param  list<string>  $kinds
     * @return array{
     *     covered: bool,
     *     rules: list<array{rule: LegalRule, version: LegalRuleVersion, place: Jurisdiction, topic: ?string, kind: array{en: string, ar: string}, states: array{en: string, ar: string}|null, sources: list<array<string, mixed>>}>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
     * }
     */
    public function on(Jurisdiction $place, string $date, array $kinds = RuleOutcome::KINDS, ?string $topic = null): array
    {
        $found = $this->law->governingOn((int) $place->id, $date, $kinds);
        $places = Jurisdiction::query()->whereKey(LawOfAPlace::reaching((int) $place->id))->get()->keyBy('id');
        $told = [];

        foreach ($found['governing'] as [$rule, $version]) {
            $version->loadMissing(['sourceVersions.source', 'packVersion.pack']);
            $of = $version->packVersion?->pack;

            if ($topic !== null && $of?->topic !== $topic) {
                continue;
            }

            $told[] = [
                'rule' => $rule,
                'version' => $version,
                'place' => $places->get((int) $of?->jurisdiction_id) ?? $place,
                'topic' => $of?->topic,
                'kind' => OutcomeWords::kind((string) $rule->kind),
                'states' => OutcomeWords::of((string) $rule->kind, $version->outcome),
                'sources' => $version->sourceVersions->map(static fn (LegalSourceVersion $source): array => [
                    'source_version_id' => (int) $source->id,
                    'name' => (string) $source->source?->name,
                    'name_ar' => (string) ($source->source?->name_ar ?: $source->source?->name),
                    'version' => (string) $source->version_label,
                    'document' => $source->document_identifier,
                    'article' => $source->article_section,
                    'published_on' => $source->published_on?->toDateString(),
                    'read_on' => $source->retrieved_at?->toDateString(),
                ])->values()->all(),
            ];
        }

        return [
            'covered' => collect(LawOfAPlace::reaching((int) $place->id))->contains(fn (int $id): bool => $this->rules->covers($id, $date)),
            'rules' => $told,
            'ambiguous' => $found['ambiguous'],
        ];
    }

    /** @return list<string> */
    public static function topics(): array
    {
        return array_keys(RuleCitation::topics());
    }
}
