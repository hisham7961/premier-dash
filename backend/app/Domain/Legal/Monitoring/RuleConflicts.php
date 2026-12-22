<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where two approved rules answer one question differently for the same day.
 *
 * Both are shown and neither is chosen. Two shapes of it: two versions of one rule with nothing
 * saying which replaced which, and two rules of a jurisdiction that ask the same thing of the same
 * subject and come to different answers.
 */
final readonly class RuleConflicts
{
    public const TWO_VERSIONS = 'two_versions_of_one_rule';

    public const TWO_RULES = 'two_rules_for_one_question';

    public function __construct(private RulesInForce $rules) {}

    /** @return list<array{why: string, kind: string, topic: ?string, versions: list<LegalRuleVersion>}> */
    public function on(Jurisdiction $jurisdiction, string $date): array
    {
        $settled = $this->rules->governingOn((int) $jurisdiction->id, $date, RuleOutcome::KINDS);
        $found = [];

        foreach ($settled['ambiguous'] as $clash) {
            $versions = LegalRuleVersion::query()->with(['rule', 'packVersion.pack'])->whereKey($clash['version_ids'])->orderBy('id')->get();
            $found[] = [
                'why' => self::TWO_VERSIONS,
                'kind' => (string) $versions->first()?->rule?->kind,
                'topic' => $versions->first()?->packVersion?->pack?->topic,
                'versions' => $versions->all(),
            ];
        }

        (new Collection(array_column($settled['governing'], 1)))->loadMissing(['rule', 'packVersion.pack']);

        /** @var array<string, list<array{0: LegalRule, 1: LegalRuleVersion}>> $byQuestion */
        $byQuestion = [];

        foreach ($settled['governing'] as $pair) {
            [$rule, $version] = $pair;
            $byQuestion[$rule->kind.'|'.self::subjectOf($version)][] = $pair;
        }

        foreach ($byQuestion as $pairs) {
            $answers = array_unique(array_map(
                static fn (array $pair): string => (string) json_encode(self::sorted($pair[1]->outcome ?? [])),
                $pairs,
            ));

            if (count($pairs) < 2 || count($answers) < 2) {
                continue;
            }

            $versions = array_column($pairs, 1);
            $found[] = [
                'why' => self::TWO_RULES,
                'kind' => (string) $pairs[0][0]->kind,
                'topic' => $versions[0]->packVersion?->pack?->topic,
                'versions' => $versions,
            ];
        }

        return $found;
    }

    /**
     * What an outcome is about, apart from what it says about it.
     *
     * Two filings of one topic are two duties when they name two forms, and two rules about a product
     * are two questions when they ask for two things.
     */
    private const ABOUT = [
        'tax', 'unit', 'applies_per', 'measured_over', 'measures', 'scope',
        'subject', 'form', 'names', 'question', 'body', 'on_event', 'renews',
    ];

    /** The question a rule asks: its topic, the condition it tests word for word, and what it answers about. */
    private static function subjectOf(LegalRuleVersion $version): string
    {
        $outcome = $version->outcome ?? [];

        return implode('|', [
            (string) $version->packVersion?->pack?->topic,
            (string) $version->expression_digest,
            (string) json_encode(self::sorted(array_intersect_key($outcome, array_flip(self::ABOUT)))),
        ]);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sorted(array $value): array
    {
        ksort($value);

        return array_map(static fn (mixed $item): mixed => is_array($item) ? self::sorted($item) : $item, $value);
    }
}
