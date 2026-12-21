<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What applies, per jurisdiction and per activity — V4 §15's R15.13.
 *
 * §15 asks that "an entity with several activities operating in several jurisdictions resolves to a
 * per-(jurisdiction, activity) applicability matrix, scoped so a reader sees only the legal entities
 * their existing company and connection access reaches".
 *
 * The question it answers is the one an owner of several businesses in several countries actually
 * asks: *what does each thing I do, in each place I do it, make me owe?* A flat list of obligations
 * cannot answer it — a hundred rows in four countries across three activities is a spreadsheet, not
 * an answer — and a single count per entity answers the wrong question, because the whole point of
 * §15 is that a cosmetics importer and a logistics company are not alike even inside one company.
 *
 * ## Built from what is recorded, never from the dashboard profile
 *
 * Every row comes from obligations the engine actually derived and the contributions behind them.
 * The activity on a row is the activity a contributing rule *read* — a verified
 * `actual_activity` or `licensed_activity` fact — which is R15.6's requirement that applicability
 * resolve from the entity's own facts and never from `company_business_activities`.
 *
 * A row whose activity is empty is the honest one for everything that applies regardless: a general
 * VAT return is owed by the business whatever it does, and filing it under one of its activities
 * would claim a reason that no rule gave.
 *
 * ## Scope
 *
 * There is no scope clause in this class, and that is deliberate. `LegalObligation` carries
 * `LegalEntityScope`, so an obligation belonging to an entity this reader does not reach was never
 * in the query — the same guarantee the obligation list itself relies on, rather than a second
 * filter here that could be forgotten or written slightly differently. §29: a jurisdiction filter
 * is not an authorization grant, and nothing here grants one.
 *
 * ## What `unknown` means on a row
 *
 * It is counted and never folded into anything else. §9 forbids converting unknown into not
 * applicable, and a matrix that showed a jurisdiction as settled because its unknowns had been
 * rounded away would be §4's false clean bill drawn as a grid.
 */
final class ApplicabilityMatrix
{
    /** The applicability a row counts under, in the order a reader should read them. */
    public const ANSWERS = ['yes', 'unknown', 'exempt', 'no'];

    /**
     * One row per (legal entity, jurisdiction, activity), with the counts behind it.
     *
     * @param  list<int>  $entityIds  narrow to these entities; empty means every one in scope
     * @param  list<int>  $jurisdictionIds  narrow to these jurisdictions; empty means all
     * @return list<array<string, mixed>>
     */
    public function rows(array $entityIds = [], array $jurisdictionIds = []): array
    {
        /*
         * Left-joined, because an obligation that no rule contributed to — a manual one, or one
         * recorded before §15's contributions existed — still belongs on the matrix. An inner join
         * would drop it, and the jurisdiction would read as lighter than it is.
         */
        $rows = LegalObligation::query()
            ->leftJoin('legal_obligation_contributions as c', 'c.legal_obligation_id', '=', 'legal_obligations.id')
            ->when($entityIds !== [], fn ($q) => $q->whereIn('legal_obligations.legal_entity_id', $entityIds))
            ->when($jurisdictionIds !== [], fn ($q) => $q->whereIn('legal_obligations.jurisdiction_id', $jurisdictionIds))
            ->groupBy(
                'legal_obligations.legal_entity_id',
                'legal_obligations.jurisdiction_id',
                'activity_code',
                'legal_obligations.applicability',
            )
            ->select([
                'legal_obligations.legal_entity_id',
                'legal_obligations.jurisdiction_id',
                DB::raw("coalesce(c.activity_code, '') as activity_code"),
                'legal_obligations.applicability',
                DB::raw('count(distinct legal_obligations.id) as obligations'),
                DB::raw('count(distinct legal_obligations.topic) as topics'),
            ])
            ->get();

        return $this->fold($rows);
    }

    /**
     * The activities an entity has on record that no obligation names yet — §15's `unknown`.
     *
     * A cosmetics importer in a country whose pack has no cosmetics rules has an activity and no
     * obligations under it, and the honest answer is "nothing researched here yet", not an empty
     * cell that reads as nothing owed. R15.7 is explicit that this is `unknown` with a stated
     * reason rather than `not applicable`, and a matrix that left the activity out entirely would
     * be making exactly that conversion by omission.
     *
     * Only verified activities, for the reason `FactEvidence` reads only verified ones: an activity
     * somebody claimed is a question about the business, not a finding about it.
     *
     * @param  list<int>  $entityIds
     * @return list<array<string, mixed>>
     */
    public function activitiesWithNothingResearched(array $entityIds, array $rows): array
    {
        $named = [];

        foreach ($rows as $row) {
            if ($row['activity_code'] !== '') {
                $named[$row['legal_entity_id'].':'.$row['activity_code']] = true;
            }
        }

        $gaps = [];

        $facts = LegalEntityFact::query()
            ->when($entityIds !== [], fn ($q) => $q->whereIn('legal_entity_id', $entityIds))
            ->whereIn('fact_key', [LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::LICENSED_ACTIVITY])
            ->where('provenance', LegalFactKey::VERIFIED)
            ->whereNull('effective_to')
            ->get();

        foreach ($facts as $fact) {
            $value = is_array($fact->value) ? $fact->value : [];
            $code = is_string($value['code'] ?? null) ? $value['code'] : '';

            if ($code === '' || isset($named[$fact->legal_entity_id.':'.$code])) {
                continue;
            }

            $gaps[$fact->legal_entity_id.':'.$code] = [
                'legal_entity_id' => (int) $fact->legal_entity_id,
                'activity_code' => $code,
                'fact_key' => $fact->fact_key,
                // Machine-readable, as R15.7 asks. Not "none apply": nobody has established that.
                'reason' => 'no_approved_rules_name_this_activity',
            ];
        }

        return array_values($gaps);
    }

    /**
     * Collapse the per-answer rows into one row per (entity, jurisdiction, activity).
     *
     * @param  Collection<int, LegalObligation>  $rows
     * @return list<array<string, mixed>>
     */
    private function fold(Collection $rows): array
    {
        $folded = [];

        foreach ($rows as $row) {
            $key = $row->legal_entity_id.':'.$row->jurisdiction_id.':'.$row->activity_code;

            $folded[$key] ??= [
                'legal_entity_id' => (int) $row->legal_entity_id,
                'jurisdiction_id' => (int) $row->jurisdiction_id,
                'activity_code' => (string) $row->activity_code,
                // Empty means the rules behind these obligations read no activity fact — a general
                // return is owed whatever the business does.
                'applies_regardless_of_activity' => $row->activity_code === LegalObligationContribution::NO_ACTIVITY,
                'counts' => array_fill_keys(self::ANSWERS, 0),
                'obligations' => 0,
                'topics' => 0,
            ];

            $answer = (string) $row->applicability;

            if (array_key_exists($answer, $folded[$key]['counts'])) {
                $folded[$key]['counts'][$answer] += (int) $row->obligations;
            }

            $folded[$key]['obligations'] += (int) $row->obligations;
            $folded[$key]['topics'] = max($folded[$key]['topics'], (int) $row->topics);
        }

        $all = array_values($folded);

        usort($all, static fn (array $a, array $b): int => [$a['legal_entity_id'], $a['jurisdiction_id'], $a['activity_code']]
            <=> [$b['legal_entity_id'], $b['jurisdiction_id'], $b['activity_code']]);

        return $all;
    }
}
