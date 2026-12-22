<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Models\LegalEntity;
use App\Models\LegalRisk;
use Illuminate\Support\Facades\DB;

/**
 * The risk matrix, counted server-side — V4 §21 R21.15.
 *
 * *"Compute a risk heatmap server-side as a matrix (severity against likelihood, and against
 * jurisdiction or entity) returning each cell's count and the filter that drills into it, scoped to
 * the reader."*
 *
 * ## Why the counting is here and not on the client
 *
 * A client that counts the rows it was sent counts the rows it was *allowed*, which is a different
 * number from the rows there are, and nothing on the page says which it is showing. Counted here,
 * the matrix and the register are two answers from one scope: the total under the grid equals the
 * number of rows the same reader gets from the index, and a cell's filter, pasted into that index,
 * returns exactly the rows the cell counted.
 *
 * ## A missing cell is not a cell of nought
 *
 * Only cells with at least one risk are returned, and both axes are published beside them so a
 * client can draw the full grid with the rest blank. The difference matters because of what the
 * grid is read as: a heatmap full of zeroes looks like a business with nothing wrong, and §4 is
 * explicit that an absence of findings is not a finding of compliance. So the payload counts what
 * was recorded and says, in both languages, that the grid is a picture of this register rather than
 * of the business.
 *
 * ## Scope
 *
 * `LegalRisk::query()` carries `LegalEntityScope`, so a reader outside an entity's scope reaches no
 * rows — and because the cells are built from the rows rather than from the axes, they reach no
 * cells either. That is R21.15's own test: *no cells rather than empty counts*. A grid of zeroes
 * returned to a reader who may see nothing would tell them the entity exists and is clean, both of
 * which they are not entitled to be told.
 *
 * ## Why the drill-down filters are in this response and not in `DrilldownRegistry`
 *
 * The registry's targets carry a *per-target* filter map keyed by `DimensionRegistry` ids: it
 * cannot express "severity = high AND likelihood = rare", which is what a cell IS. Registering a
 * legal target there would also cost a metric in `MetricRegistry` naming it, and inventing a metric
 * to hang a link on is how a registry stops meaning anything. So each cell carries the query
 * parameters that filter the risk index to itself, which that index already accepts.
 */
final class RiskHeatmap
{
    /** The second axis a client may ask for, beside severity. */
    public const AGAINST = ['likelihood', 'jurisdiction', 'determination', 'remediation_state'];

    /**
     * The matrix for one entity over one period.
     *
     * @param  string  $against  one of {@see self::AGAINST}
     * @return array<string, mixed>
     */
    public function for(
        LegalEntity $entity,
        string $from,
        string $to,
        string $against = 'likelihood',
        bool $openOnly = false,
    ): array {
        $column = $against === 'jurisdiction' ? 'jurisdiction_id' : $against;

        $rows = LegalRisk::query()
            ->where('legal_entity_id', $entity->id)
            ->whereBetween('detected_on', [$from, $to])
            ->when($openOnly, fn ($q) => $q->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES))
            ->groupBy('severity', $column)
            ->select([
                'severity',
                $column.' as axis',
                /*
                 * R21.19: a count that mixes a model's proposals with a reviewer's findings
                 * overstates what is known, and a heatmap is read as what is known. So `total`
                 * counts the authoritative rows and `proposed` counts the rest beside it — both
                 * published, neither folded into the other.
                 */
                DB::raw("count(*) filter (where provenance <> 'ai_proposed') as total"),
                DB::raw("count(*) filter (where provenance = 'ai_proposed') as proposed"),

                /*
                 * Overdue counted in the same pass rather than in a second query. Two queries over
                 * one grid is how a cell's count and its overdue count come to disagree, and the
                 * disagreement shows on screen as an overdue count larger than the cell.
                 */
                /*
                 * Over the SAME population as the cell's count, which is the part that was wrong:
                 * `total` filtered out a model's proposals and `overdue` did not, so a cell holding
                 * one human finding and two overdue proposals published `{count: 1, overdue: 2}` —
                 * an overdue count larger than the cell it sits in, read by an owner as two missed
                 * statutory deadlines that nobody has reviewed.
                 *
                 * `proposed_overdue` counts the other population, beside it rather than folded in,
                 * because a proposal with a date in the past is worth seeing — and worth seeing as
                 * what it is.
                 */
                DB::raw(
                    "count(*) filter (where provenance <> 'ai_proposed'"
                    .' and statutory_deadline is not null'
                    .' and statutory_deadline < current_date'
                    ." and remediation_state not in ('resolved', 'accepted', 'withdrawn')) as overdue"
                ),
                DB::raw(
                    "count(*) filter (where provenance = 'ai_proposed'"
                    .' and statutory_deadline is not null'
                    .' and statutory_deadline < current_date'
                    ." and remediation_state not in ('resolved', 'accepted', 'withdrawn')) as proposed_overdue"
                ),
                DB::raw(
                    "count(*) filter (where provenance <> 'ai_proposed'"
                    ." and determination <> 'possible') as settled"
                ),
            ])
            ->get();

        $cells = [];
        $total = 0;
        $proposed = 0;
        $overdue = 0;
        $proposedOverdue = 0;

        foreach ($rows as $row) {
            $axis = $row->axis === null ? null : (string) $row->axis;

            $cells[] = [
                'severity' => (string) $row->severity,
                'axis' => $axis,
                'count' => (int) $row->total,
                'proposed' => (int) $row->proposed,
                'overdue' => (int) $row->overdue,
                'proposed_overdue' => (int) $row->proposed_overdue,
                'settled' => (int) $row->settled,

                /*
                 * The filter that drills into this cell: the risk index's own parameters, so a
                 * client builds the link by appending them and the list it gets back holds exactly
                 * the rows this cell counted. The period travels too, because a cell counted over
                 * one period and a list filtered over another is the commonest way a drill-down
                 * comes to show a different number from the thing clicked.
                 */
                'filter' => array_filter([
                    'severity' => (string) $row->severity,
                    $against === 'jurisdiction' ? 'jurisdiction_id' : $against => $axis,
                    'detected_from' => $from,
                    'detected_to' => $to,
                    'open' => $openOnly ? 'true' : null,
                ], static fn (mixed $value): bool => $value !== null),
            ];

            $total += (int) $row->total;
            $proposed += (int) $row->proposed;
            $overdue += (int) $row->overdue;
            $proposedOverdue += (int) $row->proposed_overdue;
        }

        return [
            'legal_entity_id' => (int) $entity->id,
            'from' => $from,
            'to' => $to,
            'against' => $against,
            'open_only' => $openOnly,

            // Both axes, so a client draws the whole grid and leaves the cells this did not
            // return blank rather than printing a nought in them.
            'severities' => RiskVocabulary::SEVERITIES,
            'axis_values' => $this->axisValues($against, $entity, $from, $to, $openOnly),

            'cells' => $cells,
            'counted' => $total,
            'proposed' => $proposed,
            'overdue' => $overdue,
            'proposed_overdue' => $proposedOverdue,

            /*
             * §4's sentence about coverage, said about this grid. An owner reading a pale heatmap
             * concludes the business is in order, and the grid cannot support that: it shows what
             * has been worked out, and the part nobody has looked at is not on it at all.
             */
            'note' => 'This grid counts what has been recorded against this entity. A blank cell '
                .'means nothing has been recorded there, which is not the same as nothing being wrong.',
            'note_ar' => 'تَعُدّ هذه الشبكة ما سُجِّل على هذه الجهة. والخانة الفارغة تعني أنه لم '
                .'يُسجَّل فيها شيء، وهذا ليس كقولنا إنه لا خطأ هناك.',
        ];
    }

    /**
     * The values the second axis can take, in the order a grid should draw them.
     *
     * The closed vocabularies come from their own constants. Jurisdictions come from the rows,
     * because the alternative is every jurisdiction in the database as a column — most of which
     * this entity has nothing to do with, and each of which would be an empty column implying this
     * entity was assessed there.
     *
     * @return list<array<string, mixed>>
     */
    private function axisValues(
        string $against,
        LegalEntity $entity,
        string $from,
        string $to,
        bool $openOnly,
    ): array {
        if ($against === 'jurisdiction') {
            return LegalRisk::query()
                ->where('legal_risks.legal_entity_id', $entity->id)
                ->whereBetween('detected_on', [$from, $to])
                /*
                 * The same narrowing the cells got. Without it, asking for the open risks drew a
                 * column for a jurisdiction whose risks had all been resolved — a fully blank
                 * column under a note saying a blank cell means nothing was recorded there, which
                 * is the opposite of what happened.
                 */
                ->when($openOnly, fn ($q) => $q->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES))
                ->leftJoin('jurisdictions', 'jurisdictions.id', '=', 'legal_risks.jurisdiction_id')
                ->distinct()
                ->select([
                    'legal_risks.jurisdiction_id as id',
                    'jurisdictions.name as name',
                    'jurisdictions.name_ar as name_ar',
                ])
                ->orderBy('jurisdictions.name')
                ->get()
                ->map(static fn (object $row): array => [
                    'key' => $row->id === null ? null : (string) $row->id,
                    'name' => $row->name,
                    'name_ar' => $row->name_ar,
                ])
                ->all();
        }

        $values = match ($against) {
            'determination' => RiskVocabulary::DETERMINATIONS,
            'remediation_state' => RiskVocabulary::REMEDIATION_STATES,
            default => RiskVocabulary::LIKELIHOODS,
        };

        // No names: these are vocabulary keys the clients already translate, and a name written
        // here would be a second English spelling of a word the dictionaries already hold.
        return array_map(static fn (string $value): array => ['key' => $value], $values);
    }
}
