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
        ?int $subjectFactId = null,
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

        [$outcome, $reason] = $this->outcomeFor($list, $subjectLabel, $asOf);
        $alike = $list !== null && $outcome !== SanctionsVocabulary::BLOCKED
            ? NameComparison::against($list, $subjectLabel)
            : ['found' => [], 'left_out' => 0];

        // How it was compared travels with the run, so what it could have missed can be judged later.
        // An old list is compared too: a likeness on it is worth a look, and only its silence is not.
        $criteria += ['name' => true, 'likeness_from' => NameComparison::LIKENESS_FROM, 'left_out' => $alike['left_out']];

        return DB::transaction(function () use (
            $legalEntityId, $subjectKind, $subjectLabel, $subjectFactId, $criteria, $ranBy, $list, $asOf, $outcome, $reason, $alike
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
                'subject_fact_id' => $subjectFactId,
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

            foreach ($alike['found'] as $entry) {
                $this->recordPotentialMatch($run, $entry['reference'], $entry['name'], ['name'], $entry['likeness']);
            }

            return $run->refresh();
        });
    }

    /**
     * Compare one name with the latest version of every list held, one run for each.
     *
     * Several lists because a name absent from one publisher's list can be on another's. With none
     * held there is one run, and it is blocked.
     *
     * @return list<SanctionsScreeningRun>
     */
    public function screenAgainstEveryList(
        int $legalEntityId,
        string $subjectKind,
        string $subjectLabel,
        ?int $ranBy = null,
        ?int $subjectFactId = null,
    ): array {
        $lists = $this->latestOfEachList();

        if ($lists === []) {
            return [$this->screen($legalEntityId, $subjectKind, $subjectLabel, [], $ranBy, subjectFactId: $subjectFactId)];
        }

        return array_map(fn (SanctionsListVersion $list): SanctionsScreeningRun => $this->screen(
            $legalEntityId, $subjectKind, $subjectLabel, [], $ranBy, $list, subjectFactId: $subjectFactId,
        ), $lists);
    }

    /** @return list<SanctionsListVersion> */
    public function latestOfEachList(): array
    {
        return array_values(SanctionsListVersion::query()
            ->orderByRaw('list_key, published_at DESC NULLS LAST, retrieved_at DESC')
            ->withCount('entries')
            ->get()
            ->unique('list_key')
            ->all());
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
        if ($run->outcome === SanctionsVocabulary::BLOCKED) {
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

            if (! $run->isASearch()) {
                // An out-of-date list has likenesses and no count: a number would read as the whole.
                return $match;
            }

            // Recounted from the rows rather than incremented, so two written together stay right.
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
     * Whether anything can be compared at all, and whether the list is young enough to say much.
     *
     * @return array{0: string, 1: array{en: string, ar: string}|null}
     */
    private function outcomeFor(?SanctionsListVersion $list, string $subjectLabel, CarbonImmutable $asOf): array
    {
        if ($list === null) {
            $refusal = ExternalSourceRegistry::for(ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS)
                ->query(['purpose' => 'screening']);

            // The adapter's own sentence, so the reason a reader sees is the reason the seam gave.
            return [SanctionsVocabulary::BLOCKED, [
                'en' => (string) $refusal->detail,
                'ar' => (string) $refusal->detailAr,
            ]];
        }

        if ($list->entries()->doesntExist()) {
            return [SanctionsVocabulary::BLOCKED, [
                'en' => sprintf('The %s list is on record without its names, so nothing could be compared.', (string) $list->list_key),
                'ar' => sprintf('قائمة %s مسجلة من دون الأسماء الواردة فيها، فلم تُجرَ أي مقارنة.', (string) $list->list_key),
            ]];
        }

        if (! NameComparison::canCompare($list, $subjectLabel)) {
            return [SanctionsVocabulary::BLOCKED, NameComparison::isArabic($subjectLabel) ? [
                'en' => sprintf('The %s list holds no names written in Arabic, so this name could not be compared. Try it as written in English.', (string) $list->list_key),
                'ar' => sprintf('لا تتضمن قائمة %s أسماء مكتوبة بالعربية، فتعذّرت مقارنة هذا الاسم. جرّب كتابته بالإنجليزية.', (string) $list->list_key),
            ] : [
                'en' => sprintf('The %s list holds only names written in Arabic, so this name could not be compared. Try it as written in Arabic.', (string) $list->list_key),
                'ar' => sprintf('لا تتضمن قائمة %s إلا أسماء مكتوبة بالعربية، فتعذّرت مقارنة هذا الاسم. جرّب كتابته بالعربية.', (string) $list->list_key),
            ]];
        }

        $staleness = $list->stalenessReason($asOf);

        return $staleness !== null
            ? [SanctionsVocabulary::STALE, $staleness]
            : [SanctionsVocabulary::COMPLETED, null];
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
