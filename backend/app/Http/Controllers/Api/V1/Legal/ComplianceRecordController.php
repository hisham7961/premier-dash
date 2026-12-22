<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Controls\InternalControls;
use App\Domain\Legal\Modules\Sanctions\SanctionsScreening;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The three §24 modules that hold records: screening, internal controls and their exceptions.
 *
 * Each action answers with the module's published position rather than with its rows. The rows are
 * what the permission keys protect — a screening run names a person, and a control exception names
 * what went wrong and who owns it — so what travels here is the state, the counts and the reason
 * each count is what it is.
 *
 * ## Screening is never published as "clear"
 *
 * `SanctionsScreening::position()` returns `unavailable` unless a run actually searched a dated
 * list, and the response carries that state unchanged. The two counts beside it — runs that reached
 * a usable list, and runs that did not — are what lets a reader tell "nobody has screened" from
 * "the screening found nothing", which on a tile that printed only a number look identical.
 *
 * ## Permissions
 *
 * Screening costs `legal.view_sensitive_parties` on top of `legal.view`: a screening position is a
 * statement about named people even when no name travels, because the subject count is a count of
 * this owner's directors and shareholders. Controls cost `legal.view` alone — a control framework
 * is about process, not parties — and a reader without the parties key gets `not_permitted` on the
 * screening figure by name rather than a shorter response.
 */
class ComplianceRecordController extends Controller
{
    public function __construct(
        private readonly SanctionsScreening $screening,
        private readonly InternalControls $controls,
    ) {}

    /**
     * One entity's sanctions-screening position, with the vocabulary a client needs to read it.
     */
    public function screening(Request $request, int $legalEntity): JsonResponse
    {
        // Resolved through the scoped query: an entity this reader may not reach is not found.
        $entity = LegalEntity::query()->whereKey($legalEntity)->firstOrFail();

        $maySeeParties = $request->user()?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true;

        $position = $maySeeParties
            ? $this->screening->position((int) $entity->id)
            : Metric::unavailable(
                Unavailable::NOT_PERMITTED,
                __('legal.screening_needs_the_parties_key'),
                [],
                __('legal.screening_needs_the_parties_key', [], 'ar'),
            );

        return response()->json([
            'data' => [
                'legal_entity_id' => (int) $entity->id,
                'position' => $position,
                'source' => $this->screening->sourceState()->toArray(),
            ],
            'meta' => [
                'subject_kinds' => SanctionsVocabulary::SUBJECT_KINDS,
                'adjudications' => SanctionsVocabulary::ADJUDICATIONS,
                // The vocabulary deliberately has no word for "clear", and saying so here stops a
                // client inventing one for its own filter menu.
                'cleared_adjudications' => SanctionsVocabulary::CLEARED,
                'stale_after_days' => SanctionsVocabulary::STALE_AFTER_DAYS,
                'never_clear_note' => __('legal.screening_is_never_clear_without_a_dated_list'),
            ],
        ]);
    }

    /**
     * The internal-control framework's coverage, and every control whose definition is unfinished.
     */
    public function controls(Request $request): JsonResponse
    {
        $withinDays = $request->integer('within_days') > 0
            ? $request->integer('within_days')
            : InternalControls::DEFAULT_WINDOW_DAYS;

        $coverage = $this->controls->coverage(null, $withinDays);

        return response()->json([
            'data' => [
                'coverage' => $coverage,
                // Named separately rather than folded into the coverage figure. R24.26: a control
                // missing part of its definition is excluded from the count and reported as
                // incomplete, and a reader who cannot see which ones cannot close the gap.
                'incomplete' => $coverage->meta['incomplete_controls'] ?? [],
            ],
            'meta' => [
                'frequencies' => ControlVocabulary::FREQUENCIES,
                'results' => ControlVocabulary::RESULTS,
                'exception_states' => ControlVocabulary::EXCEPTION_STATES,
                'required_parts' => ControlVocabulary::REQUIRED_PARTS,
                'window_days' => $withinDays,
                'incomplete_note' => __('legal.controls_incomplete_is_not_ineffective'),
            ],
        ]);
    }
}
