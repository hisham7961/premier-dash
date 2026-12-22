<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\CrossBorder\EntitiesSideBySide;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Several of the owner's legal entities beside each other, each with what it owes itself.
 *
 * `entities=all`, or a list of them, is a reading of several at once: it costs the permission to
 * combine and is written down before the reader has it. It publishes no figure for all of them together.
 */
final class LegalGroupComparisonController extends Controller
{
    private const PER_PAGE = 5;

    /** Each entity is several pages of the center worked out at once, and more columns are not read. */
    private const MOST_AT_ONCE = 10;

    public function __invoke(Request $request, EntitiesSideBySide $entities): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MOST_AT_ONCE],
        ]);
        $reader = $request->user();

        // One that is still a plan owes nobody anything, so it is counted and not compared.
        $page = LegalEntity::query()->registered()->orderBy('name')->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? self::PER_PAGE));

        $catalogue = LegalCrossingController::CATALOGUE;
        $severalAtOnce = $page->total() > 1;
        $note = $severalAtOnce ? '.notes.each_owes_its_own' : '.notes.one_entity_alone';
        $taxes = TaxDisclosure::visibleTo($reader);
        // Nothing here is called an estimate for somebody who may not see one.
        $estimates = static fn (string $locale): ?string => $taxes->modelled
            ? (string) __($catalogue.'.notes.an_estimate_is_not_owed_yet', locale: $locale)
            : null;

        return response()->json([
            'data' => $entities->of($page->getCollection(), $data['from'], $data['to'], $reader, CarbonImmutable::now()),
            'meta' => [
                'period' => ['from' => $data['from'], 'to' => $data['to']],
                'is_consolidated' => false,
                'intercompany_not_eliminated' => $severalAtOnce,
                'note' => __($catalogue.$note, locale: 'en'),
                'note_ar' => __($catalogue.$note, locale: 'ar'),
                'estimate_note' => $estimates('en'),
                'estimate_note_ar' => $estimates('ar'),
                'planned_left_out' => LegalEntity::query()->planned()->count(),
                'may_read_recorded' => $taxes->recorded,
                'may_read_exposure' => RiskDisclosure::visibleTo($reader)->exposure,
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
