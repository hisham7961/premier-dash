<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Support\Figures;
use App\Models\LegalRuleVersion;
use Carbon\CarbonInterface;

/**
 * The rule versions a stored scenario's answer rested on, re-read every time it is opened — V4
 * R20.17.
 *
 * *"Every simulation run records the assumptions it used, the baseline source snapshot it read and
 * the legal rule-pack versions it applied, so a run can be replayed and reproduced; a replay under a
 * changed lever vocabulary or a superseded rule pack reports the scenario unrunnable with the reason
 * named instead of silently dropping an assumption."*
 *
 * ## The failure this class exists to prevent
 *
 * A scenario saved in March asked what crossing the registration threshold would cost under the rule
 * in force in March. In June that rule was superseded: the threshold moved, or the measure it is
 * tested against changed, or a reviewer withdrew the version because the source it cited turned out
 * to say something else.
 *
 * The obvious implementation re-runs the scenario against whatever is active now and shows a figure.
 * It is wrong in a way that cannot be seen on the screen: the heading still says what the owner
 * asked, the figure is current and defensible on its own, and nothing says the question was answered
 * under a different rule from the one it was asked about. An owner comparing the June reading to the
 * March one learns that something changed and not what — and the most likely thing they conclude is
 * that their own business moved.
 *
 * So a pinned version that is no longer active makes the scenario **unrunnable with the reason
 * named**. Not degraded, not recomputed with a warning: refused, with the rule key, the version
 * label and what became of it. The successor version is named too, because the next thing the owner
 * will want is to re-ask the question under it — which is a new question and is theirs to ask.
 *
 * ## Superseded since, and superseded already
 *
 * A scenario may ask about a day in the past, or a day after a change that is already published, and
 * the version governing that day can be one a newer version has replaced. Answering under it is
 * right. What is not right is answering under a version that was replaced *after* the scenario was
 * last run: the reader is owed the news before the figure. So a superseded version stops a scenario
 * unless it was superseded already when the scenario last read it.
 *
 * ## What this does not pin
 *
 * The measured figures. A scenario reads them through the same engine the finance screen uses, and
 * that engine resolves the companies and the permissions against **whoever is running it**, which is
 * why a shared scenario shares the supposition and never the money. What one person's run started
 * from is kept in that person's own run: {@see ScenarioRuns}.
 */
final class PinnedRuleVersions
{
    private const CODES = [
        'gone' => 'a_pinned_rule_version_is_gone',
        'replaced' => 'a_pinned_rule_version_is_no_longer_in_force',
        'withdrawn' => 'a_pinned_rule_version_is_no_longer_in_force',
        'silent' => 'a_pinned_rule_version_does_not_speak_on_this_date',
        'changed' => 'a_pinned_rule_version_no_longer_matches_its_approval',
    ];

    /**
     * The ids to store, from the versions a run actually read.
     *
     * De-duplicated and sorted, so two runs that read the same rules store the same list and a
     * reader diffing two scenarios is not shown an ordering difference as though it were a change.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @return list<int>
     */
    public function pin(iterable $versions): array
    {
        $ids = [];

        foreach ($versions as $version) {
            $ids[] = (int) $version->id;
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Everything about these pinned versions that would stop the scenario being computed.
     *
     * An empty list means every pinned version is still active and still speaks on the date the
     * scenario asks about. Anything else is a refusal, and each entry says what became of which rules.
     *
     * @param  mixed  $stored  the raw `pinned_rule_versions` column, trusted no further than read
     * @param  CarbonInterface|null  $ranAt  when the scenario last read them
     * @return list<array{code: string, en: string, ar: string, rules: list<array<string, mixed>>}> one for each reason, with the rules it is the reason for
     */
    public function problemsWith(mixed $stored, string $asOf, ?CarbonInterface $ranAt = null): array
    {
        $ids = $this->readIds($stored);

        if ($ids === []) {
            // Nothing pinned is not a problem: a scenario saved before it was ever run has nothing
            // to re-read, and the first run is what pins. A scenario that HAS run and lost its pins
            // is indistinguishable from one that never ran, which is why `pinned_rule_versions` is
            // written in the same statement that records `last_run_at`.
            return [];
        }

        /** @var array<int, LegalRuleVersion> $found */
        $found = LegalRuleVersion::query()
            ->whereIn('id', $ids)
            ->with(['rule:id,key,title,title_ar', 'supersededBy:id,version_label', 'packVersion.pack:id,code'])
            ->get()
            ->keyBy(static fn (LegalRuleVersion $v): int => (int) $v->id)
            ->all();

        $stopped = [];

        foreach ($ids as $id) {
            $why = $this->whyItStops($found[$id] ?? null, $asOf, $ranAt);

            if ($why !== null) {
                $stopped[$why][] = $this->named($id, $found[$id] ?? null);
            }
        }

        // A pack published again replaces all its rules at once. That is one thing to be told, not twenty.
        return array_map(
            fn (string $why, array $rules): array => $this->problem($why, $rules, $asOf),
            array_keys($stopped),
            $stopped,
        );
    }

    /**
     * What stands in the way of answering under a version that was answered under before.
     *
     * In force and silent on the day asked about is not the same as gone, and neither is a version
     * whose expression no longer matches the digest its reviewer approved: a rule edited under an
     * approval is a rule nobody approved.
     */
    private function whyItStops(?LegalRuleVersion $version, string $asOf, ?CarbonInterface $ranAt): ?string
    {
        return match (true) {
            // Nothing in the registry deletes one, so a pack was removed whole or a backup restored.
            $version === null => 'gone',
            ! $version->isActive() && ! $this->wasReplacedAlready($version, $ranAt) => $version->supersededBy === null ? 'withdrawn' : 'replaced',
            ! $version->spokeOn($asOf) => 'silent',
            ! $version->digestMatches() => 'changed',
            default => null,
        };
    }

    /**
     * Whether a replaced version had been replaced already when the scenario last read it.
     *
     * Strictly before: a replacement in the same second as the run is treated as after it, because
     * the mistake that way round costs a question asked again and the other costs a stale answer.
     */
    private function wasReplacedAlready(LegalRuleVersion $version, ?CarbonInterface $ranAt): bool
    {
        return $version->status === LegalRuleVersion::SUPERSEDED
            && $ranAt !== null
            && $version->updated_at !== null
            && $version->updated_at->lessThan($ranAt);
    }

    /**
     * The pinned ids, read defensively.
     *
     * @return list<int>
     */
    public function readIds(mixed $stored): array
    {
        if (! is_array($stored)) {
            return [];
        }

        $ids = [];

        foreach ($stored as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $ids[] = (int) $value;
            }
        }

        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
        sort($ids);

        return $ids;
    }

    /**
     * The rule as a person knows it and as the registry does. The successor is named because the next
     * thing its reader wants is to ask the question again under it, which is theirs to do.
     *
     * @return array{rule_version_id: int, rule_key: string|null, title: string|null, title_ar: string|null, version: string|null, pack: string|null, pack_version: string|null, status: string|null, replaced_by: string|null}
     */
    private function named(int $id, ?LegalRuleVersion $version): array
    {
        return [
            'rule_version_id' => $id,
            'rule_key' => $version?->rule?->key,
            'title' => $version?->rule?->title,
            'title_ar' => $version?->rule?->title_ar,
            'version' => $version?->version_label,
            'pack' => $version?->packVersion?->pack?->code,
            'pack_version' => $version?->packVersion?->version_label,
            'status' => $version?->status,
            'replaced_by' => $version?->supersededBy?->version_label,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return array{code: string, en: string, ar: string, rules: list<array<string, mixed>>}
     */
    private function problem(string $why, array $rules, string $asOf): array
    {
        $said = static fn (string $locale): string => trans_choice('legal.scenario_stopped.'.$why, count($rules), [
            'date' => Figures::inline($asOf),
            'rules' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (array $rule): string => Figures::name(
                (string) (($locale === 'ar' ? $rule['title_ar'] : null) ?? $rule['title'] ?? $rule['rule_key'] ?? ''),
            ), $rules)),
        ], $locale);

        return ['code' => self::CODES[$why], 'en' => $said('en'), 'ar' => $said('ar'), 'rules' => $rules];
    }
}
