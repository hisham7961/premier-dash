<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry;
use App\Domain\Legal\Modules\Adapters\SourceOutcome;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recording a sanctions screening honestly — V4 §24 (R24.10, R24.11).
 *
 * ## What this class refuses to do
 *
 * It will not produce a screening result. There is no configured list anywhere in this
 * installation — {@see ExternalSourceRegistry} binds the unconfigured driver to every source — so
 * {@see self::screen()} records a `blocked` run naming the adapter's own reason, and the count of
 * potential matches on that row is NULL rather than nought.
 *
 * That is the deliverable rather than a limitation. §24 is explicit: *"never fabricate a live
 * screening, filing or official-verification outcome in its absence."* The way that rule gets
 * broken is an adapter returning an empty list and a screen rendering "no matches found", which
 * is a screening result produced by a screening that never happened — and it is indistinguishable
 * on the page from a real clean result.
 *
 * ## What it will do, against a list somebody really has
 *
 * Record which list version was searched, with that list's publisher and publication date; refuse
 * the criteria outright if any of them is a protected characteristic; mark the run `stale` rather
 * than `completed` where the list's age is unknown or past the bound; and write every potential
 * match as `pending` for a named person to adjudicate. The platform publishes no identity
 * conclusion of its own at any point in that sequence.
 */
final readonly class SanctionsScreening
{
    /**
     * Screen one subject, and record what that amounted to.
     *
     * Returns the stored run. A run is always stored, even when nothing could be searched: a
     * screening that was attempted and blocked is a fact about this entity's compliance position,
     * and discarding it would leave the register looking like nobody had tried.
     *
     * @param  array<string, mixed>  $criteria
     *
     * @throws \InvalidArgumentException When a criterion is a protected characteristic.
     */
    public function screen(
        int $legalEntityId,
        string $subjectKind,
        string $subjectLabel,
        array $criteria,
        ?int $ranBy = null,
        ?SanctionsListVersion $list = null,
        ?CarbonImmutable $asOf = null,
    ): SanctionsScreeningRun {
        $asOf ??= CarbonImmutable::now();

        /*
         * R24.11, before anything else happens. Refused rather than filtered: silently dropping a
         * nationality criterion would run the screening on a narrower basis than the caller asked
         * for and report it as the screening they requested.
         */
        $offending = SanctionsVocabulary::protectedCharacteristicsIn($criteria);

        if ($offending !== []) {
            throw new \InvalidArgumentException(
                'A sanctions screening may not use a protected characteristic as a match criterion. '
                .'Offending keys: '.implode(', ', $offending).'.',
            );
        }

        if (! in_array($subjectKind, SanctionsVocabulary::SUBJECT_KINDS, true)) {
            throw new \InvalidArgumentException('Unknown screening subject kind: '.$subjectKind.'.');
        }

        // The list this installation could actually use, where the caller named none.
        $list ??= $this->mostRecentList();

        [$outcome, $reason] = $this->outcomeFor($list, $asOf);

        return DB::transaction(function () use (
            $legalEntityId, $subjectKind, $subjectLabel, $criteria, $ranBy, $list, $asOf, $outcome, $reason
        ): SanctionsScreeningRun {
            /** @var SanctionsScreeningRun $run */
            $run = SanctionsScreeningRun::query()->create([
                'legal_entity_id' => $legalEntityId,
                // A stale list is still the list that was looked at, so it is cited. A blocked run
                // reached nothing and cites nothing.
                'sanctions_list_version_id' => $outcome === SanctionsVocabulary::BLOCKED
                    ? null
                    : $list?->id,
                'subject_kind' => $subjectKind,
                'subject_label' => $subjectLabel,
                'criteria' => $criteria,
                'outcome' => $outcome,
                'blocked_reason' => $reason === null ? null : $reason['en'],
                'blocked_reason_ar' => $reason === null ? null : $reason['ar'],
                // NULL on anything but a real search. The schema's own CHECK holds this from the
                // other side, so a later caller cannot write a nought here by accident.
                'potential_matches' => $outcome === SanctionsVocabulary::COMPLETED ? 0 : null,
                'ran_at' => $asOf,
                'ran_by' => $ranBy,
            ]);

            return $run;
        });
    }

    /**
     * Record a potential match against a run, for a person to adjudicate.
     *
     * Only against a run that really searched. A match on a blocked run would be a finding from a
     * list nobody read, and the count on that run is NULL rather than a number this could increment.
     *
     * @param  list<string>  $matchedOn
     */
    public function recordPotentialMatch(
        SanctionsScreeningRun $run,
        string $listEntryReference,
        string $listEntryLabel,
        array $matchedOn,
        ?string $similarity = null,
    ): SanctionsPotentialMatch {
        if (! $run->isASearch()) {
            throw new \LogicException(
                'A potential match cannot be recorded against a run that searched nothing — its '
                .'outcome is "'.(string) $run->outcome.'".',
            );
        }

        return DB::transaction(function () use ($run, $listEntryReference, $listEntryLabel, $matchedOn, $similarity): SanctionsPotentialMatch {
            /** @var SanctionsPotentialMatch $match */
            $match = SanctionsPotentialMatch::query()->create([
                'sanctions_screening_run_id' => $run->id,
                'legal_entity_id' => $run->legal_entity_id,
                'list_entry_reference' => $listEntryReference,
                'list_entry_label' => $listEntryLabel,
                'matched_on' => array_values($matchedOn),
                'similarity' => $similarity,
                'adjudication' => SanctionsVocabulary::PENDING,
            ]);

            // Recounted from the rows rather than incremented, for the reason the rest of this
            // platform recomputes a derived figure: an increment is right until two matches are
            // written in the same request and wrong for as long as the run exists.
            SanctionsScreeningRun::query()
                ->whereKey($run->id)
                ->update([
                    'potential_matches' => SanctionsPotentialMatch::query()
                        ->where('sanctions_screening_run_id', $run->id)->count(),
                ]);

            return $match;
        });
    }

    /**
     * Adjudicate one potential match — R24.11's named human decision.
     *
     * @throws \InvalidArgumentException On an unknown adjudication or a blank reason.
     */
    public function adjudicate(
        SanctionsPotentialMatch $match,
        string $adjudication,
        int $decidedBy,
        string $reason,
        ?CarbonImmutable $asOf = null,
    ): SanctionsPotentialMatch {
        if (! in_array($adjudication, SanctionsVocabulary::DECIDED, true)) {
            throw new \InvalidArgumentException(
                'A match is adjudicated to one of: '.implode(', ', SanctionsVocabulary::DECIDED)
                .'. "'.$adjudication.'" is not one of them — and "pending" is a state a decision '
                .'leaves, never one it reaches.',
            );
        }

        if (trim($reason) === '') {
            throw new \InvalidArgumentException(
                'An adjudication records why. A decision with no reason is the one nobody can '
                .'review a year later, which is when it matters.',
            );
        }

        $match->forceFill([
            'adjudication' => $adjudication,
            'decided_by' => $decidedBy,
            'decided_at' => $asOf ?? CarbonImmutable::now(),
            'decision_reason' => $reason,
        ])->save();

        return $match;
    }

    /**
     * The screening position for one entity, as a figure a screen can print.
     *
     * Returns `unavailable` whenever no run searched a usable list — which is every installation
     * today. The alternative, a count of zero matches over zero real searches, is the number this
     * whole module exists not to print.
     */
    public function position(int $legalEntityId): Metric
    {
        $searched = (int) SanctionsScreeningRun::query()
            ->where('legal_entity_id', $legalEntityId)->searched()->count();

        $notSearched = (int) SanctionsScreeningRun::query()
            ->where('legal_entity_id', $legalEntityId)->notSearched()->count();

        $pending = (int) SanctionsPotentialMatch::query()
            ->where('legal_entity_id', $legalEntityId)->pending()->count();

        $meta = [
            'runs_that_searched_a_dated_list' => $searched,
            'runs_that_reached_no_usable_list' => $notSearched,
            'potential_matches_awaiting_a_person' => $pending,
            'external_source' => ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS,
            'external_source_configured' => ExternalSourceRegistry::for(
                ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS,
            )->isConfigured(),
        ];

        if ($searched === 0) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                $notSearched === 0
                    ? 'No sanctions screening has been attempted for this entity.'
                    : sprintf(
                        '%d screening(s) were attempted and none reached a usable list, so there is '
                        .'no screening position to report — not a clear one.',
                        $notSearched,
                    ),
                $meta,
                $notSearched === 0
                    ? 'لم تُجرَ أي محاولة فحص عقوبات لهذا الكيان.'
                    : sprintf(
                        'جرت %d محاولة فحص ولم تصل أي منها إلى قائمة صالحة، فلا توجد نتيجة فحص '
                        .'تُعرض — وليست نتيجة خالية من المطابقات.',
                        $notSearched,
                    ),
            );
        }

        // Even with real searches behind it, an unadjudicated match is not a cleared one: the count
        // is published as the number awaiting a person rather than resolved either way.
        return Metric::ok($searched, $meta);
    }

    /**
     * Whether this run could be a real search, and why not where it could not.
     *
     * @return array{0: string, 1: array{en: string, ar: string}|null}
     */
    private function outcomeFor(?SanctionsListVersion $list, CarbonImmutable $asOf): array
    {
        if ($list === null) {
            $refusal = ExternalSourceRegistry::for(ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS)
                ->query(['purpose' => 'screening']);

            // The adapter's own sentence rather than one written here, so the reason a reader sees
            // is the reason the seam actually gave and the two can never drift.
            return [SanctionsVocabulary::BLOCKED, [
                'en' => (string) $refusal->detail,
                'ar' => (string) $refusal->detailAr,
            ]];
        }

        $staleness = $list->stalenessReason($asOf);

        if ($staleness !== null) {
            return [SanctionsVocabulary::STALE, $staleness];
        }

        return [SanctionsVocabulary::COMPLETED, null];
    }

    /**
     * The newest list this installation holds, or null where it holds none.
     *
     * Ordered by publication date with nulls last: an undated list is the weakest thing to screen
     * against, so it is never preferred over a dated one — and where it is all there is, the run
     * is marked stale rather than completed.
     */
    private function mostRecentList(): ?SanctionsListVersion
    {
        /** @var SanctionsListVersion|null $list */
        $list = SanctionsListVersion::query()
            ->orderByRaw('published_at DESC NULLS LAST')
            ->orderByDesc('retrieved_at')
            ->first();

        return $list;
    }

    /**
     * What a blocked screening looks like to a caller that wants the adapter's own answer.
     *
     * Exposed so a screen can state, before any run is attempted, that no list is configured —
     * rather than inviting the reader to start a screening and discover it from the refusal.
     */
    public function sourceState(): SourceOutcome
    {
        return ExternalSourceRegistry::for(ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS)
            ->query(['purpose' => 'availability']);
    }
}
