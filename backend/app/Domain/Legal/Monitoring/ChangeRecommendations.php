<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Models\CountryPackVersion;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What could be done about a change, one step at a time, each naming the rule it concerns.
 *
 * The platform derives the obvious ones: these rules quote the text that moved, so read them again.
 * A person proposes the rest. Accepting one drafts at most a new rule version, which is approved and
 * activated like any other or not at all.
 */
final readonly class ChangeRecommendations
{
    /** The ones that rewrite a rule, and so wait until the change itself was accepted. */
    private const REWRITES = [LegalChangeRecommendation::AMEND_RULE, LegalChangeRecommendation::END_RULE];

    public function __construct(
        private LegalRuleRegistry $rules,
        private CountryPackRegistry $packs,
        private AuditLogger $audit,
    ) {}

    /** @param  Collection<int, LegalRuleVersion>  $citing */
    public function derive(LegalSourceChange $change, Collection $citing): void
    {
        LegalChangeRecommendation::query()->firstOrCreate([
            'legal_source_change_id' => $change->id,
            'kind' => LegalChangeRecommendation::RECORD_TEXT,
        ], ['provenance' => LegalChangeRecommendation::DERIVED, 'state' => LegalChangeRecommendation::PROPOSED]);

        foreach ($citing->where('status', LegalRuleVersion::ACTIVE) as $version) {
            $citation = $version->citations->first(
                static fn ($c): bool => (int) $c->sourceVersion?->legal_source_id === (int) $change->legal_source_id,
            );

            LegalChangeRecommendation::query()->firstOrCreate([
                'legal_source_change_id' => $change->id,
                'kind' => LegalChangeRecommendation::REVIEW_RULE,
                'legal_rule_version_id' => $version->id,
            ], [
                'legal_rule_id' => $version->legal_rule_id,
                'article' => $citation?->article(),
                'provenance' => LegalChangeRecommendation::DERIVED,
                'state' => LegalChangeRecommendation::PROPOSED,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalChangeRecommendation, 1: list<string>}
     */
    public function propose(LegalSourceChange $change, User $by, array $attributes): array
    {
        $kind = (string) ($attributes['kind'] ?? '');
        $what = trim((string) ($attributes['what'] ?? ''));
        $needsRule = ! in_array($kind, [LegalChangeRecommendation::NEW_RULE, LegalChangeRecommendation::RECORD_TEXT], true);
        $version = isset($attributes['legal_rule_version_id'])
            ? LegalRuleVersion::query()->find((int) $attributes['legal_rule_version_id'])
            : null;

        $problems = array_values(array_filter([
            in_array($kind, LegalChangeRecommendation::KINDS, true) ? null : 'unknown:kind',
            $what === '' ? 'missing:what' : null,
            $change->state === LegalSourceChange::REFUSED ? 'the_change_was_refused' : null,
            $needsRule && ! $version instanceof LegalRuleVersion ? 'names_no_rule' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var LegalChangeRecommendation $row */
        $row = $change->recommendations()->create([
            'kind' => $kind,
            'legal_rule_id' => $version?->legal_rule_id,
            'legal_rule_version_id' => $version?->id,
            'article' => trim((string) ($attributes['article'] ?? '')) ?: null,
            'what' => $what,
            'proposed' => $attributes['proposed'] ?? null,
            'provenance' => LegalChangeRecommendation::PERSON,
            'proposed_by' => $by->id,
            'state' => LegalChangeRecommendation::PROPOSED,
        ]);

        $this->record('legal.change_recommendation.proposed', $row, $by);

        return [$row, []];
    }

    /** @return array{0: ?LegalChangeRecommendation, 1: list<string>} */
    public function accept(LegalChangeRecommendation $row, User $by, ?string $note = null): array
    {
        return DB::transaction(function () use ($row, $by, $note): array {
            [$row, $problems] = $this->waiting($row);

            if (! $row instanceof LegalChangeRecommendation) {
                return [null, $problems];
            }

            $draft = null;

            if (in_array($row->kind, self::REWRITES, true)) {
                [$draft, $problems] = $this->draftFor($row, $by);

                if ($problems !== []) {
                    return [null, $problems];
                }
            }

            $row->forceFill([
                'state' => LegalChangeRecommendation::ACCEPTED,
                'decided_by' => $by->id,
                'decided_at' => CarbonImmutable::now(),
                'decision_note' => $note,
                'drafted_version_id' => $draft?->id,
            ])->save();

            $this->record('legal.change_recommendation.accepted', $row, $by);

            return [$row->fresh(), []];
        });
    }

    /** @return array{0: ?LegalChangeRecommendation, 1: list<string>} */
    public function reject(LegalChangeRecommendation $row, User $by, string $note): array
    {
        [$row, $problems] = $this->waiting($row);

        if (! $row instanceof LegalChangeRecommendation) {
            return [null, $problems];
        }

        if (trim($note) === '') {
            return [null, ['missing:reason']];
        }

        $row->forceFill([
            'state' => LegalChangeRecommendation::REJECTED,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
            'decision_note' => trim($note),
        ])->save();

        $this->record('legal.change_recommendation.rejected', $row, $by);

        return [$row, []];
    }

    /**
     * A draft of the rule's next version: what it says now, with what was proposed laid over it.
     *
     * @return array{0: ?LegalRuleVersion, 1: list<string>}
     */
    private function draftFor(LegalChangeRecommendation $row, User $by): array
    {
        $change = $row->change;

        if ($change->state !== LegalSourceChange::ACCEPTED) {
            return [null, ['the_change_has_not_been_accepted']];
        }

        $proposed = $row->proposed ?? [];
        /** @var LegalRuleVersion $version */
        $version = $row->ruleVersion;
        /** @var LegalRule $rule */
        $rule = $version->rule;

        if ($row->kind === LegalChangeRecommendation::END_RULE && trim((string) ($proposed['effective_to'] ?? '')) === '') {
            return [null, ['missing:effective_to']];
        }

        [$pack, $problems] = isset($proposed['country_pack_version_id'])
            ? [CountryPackVersion::query()->find((int) $proposed['country_pack_version_id']), ['names_no_pack_version']]
            : $this->draftOf($version, $change, $by);

        if (! $pack instanceof CountryPackVersion) {
            return [null, $problems];
        }

        [$draft, $problems] = $this->rules->recordVersion($rule, $pack, [
            'version_label' => $proposed['version_label'] ?? $version->version_label.'-'.$change->id,
            'expression' => $proposed['expression'] ?? $version->expression,
            'inputs' => $proposed['inputs'] ?? $version->inputs,
            'outcome' => [...($version->outcome ?? []), ...($proposed['outcome'] ?? [])],
            'effective_from' => $proposed['effective_from']
                ?? ($row->kind === LegalChangeRecommendation::END_RULE
                    ? $version->effective_from?->toDateString()
                    : $change->takes_effect_on?->toDateString()),
            'effective_to' => $proposed['effective_to'] ?? null,
            'supersedes_id' => $version->id,
        ], $by);

        if (! $draft instanceof LegalRuleVersion) {
            return [null, $problems];
        }

        if ($change->recorded_version_id !== null) {
            $this->rules->cite($draft, (int) $change->recorded_version_id, $row->article);
        }

        return [$draft, []];
    }

    /**
     * Where a change to a published rule is written: the draft its rules already have, or a new one.
     *
     * One already sent for review is left alone, or the reviewer would sign for something else.
     *
     * @return array{0: ?CountryPackVersion, 1: list<string>}
     */
    private function draftOf(LegalRuleVersion $version, LegalSourceChange $change, User $by): array
    {
        /** @var CountryPackVersion $published */
        $published = $version->packVersion;
        $draft = CountryPackVersion::query()
            ->where('country_pack_id', $published->country_pack_id)
            ->whereIn('status', [CountryPackVersion::RESEARCHED, CountryPackVersion::DRAFT])
            ->latest('id')
            ->first();

        return $draft instanceof CountryPackVersion ? [$draft, []] : $this->packs->recordVersion($published->pack, [
            'version_label' => $published->version_label.'-'.$change->id,
            'supersedes_id' => $published->id,
        ], $by);
    }

    /** @return array{0: ?LegalChangeRecommendation, 1: list<string>} */
    private function waiting(LegalChangeRecommendation $row): array
    {
        /** @var LegalChangeRecommendation $locked */
        $locked = LegalChangeRecommendation::query()->lockForUpdate()->findOrFail($row->id);

        return $locked->state === LegalChangeRecommendation::PROPOSED
            ? [$locked, []]
            : [null, ['already:'.$locked->state]];
    }

    private function record(string $action, LegalChangeRecommendation $row, User $by): void
    {
        $this->audit->log($action, $row, [], [
            'legal_source_change_id' => (int) $row->legal_source_change_id,
            'kind' => $row->kind,
            'legal_rule_version_id' => $row->legal_rule_version_id,
            'drafted_version_id' => $row->drafted_version_id,
            'fields' => trim((string) $row->decision_note) === '' ? [] : ['decision_note'],
        ], $by);
    }
}
