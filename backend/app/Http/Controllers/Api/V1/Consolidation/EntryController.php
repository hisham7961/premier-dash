<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\Papers\EntryPaper;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\ReversalDesk;
use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Entries of the group's own: in no company's books, and never in Odoo.
 *
 * One counts from its day once somebody else approved it, and is taken back only by another that turns
 * it round.
 */
final class EntryController extends DraftsPapers
{
    private const AMOUNT = ['sometimes', 'nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,6})?$/'];

    private const WHY = [
        'reason' => ['required', 'string', 'max:2000'],
        'evidence' => ['required', 'string', 'max:2000'],
    ];

    public function __construct(PaperView $view, private readonly PaperDesk $desk, private readonly ReversalDesk $reversals)
    {
        parent::__construct($view);
    }

    public function index(ConsolidationGroup $group): JsonResponse
    {
        $page = ConsolidationAdjustment::query()->where('consolidation_group_id', $group->id)
            ->with([...PaperView::WITH, 'lines', 'reverses', 'reversal.approval'])
            ->orderByDesc('number')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map($this->view->entryInAList(...), $page->items()),
            'meta' => self::pages($page),
        ]);
    }

    public function store(Request $request, ConsolidationGroup $group): JsonResponse
    {
        return $this->answered($request, $this->desk->draft(ConsolidationAdjustment::class, $group, self::asked($request), self::reader($request)), 201);
    }

    public function show(Request $request, ConsolidationGroup $group, ConsolidationAdjustment $entry): JsonResponse
    {
        return $this->shown($request, $entry);
    }

    /** The lines of a reversal are those of the entry it turns round, so only its day and its reasons are anybody's to change. */
    public function update(Request $request, ConsolidationGroup $group, ConsolidationAdjustment $entry): JsonResponse
    {
        $asked = $entry->reverses === null ? self::asked($request) : [
            ...$request->validate(['effective_on' => ['required', ...self::DAY]] + self::WHY),
            'kind' => $entry->reverses->kind, 'lines' => EntryPaper::turned($entry->reverses), 'reverses' => $entry->reverses,
        ];

        return $this->answered($request, $this->desk->change($entry, $asked, self::reader($request)));
    }

    public function reverse(Request $request, ConsolidationGroup $group, ConsolidationAdjustment $entry): JsonResponse
    {
        $asked = $request->validate(['effective_on' => ['required', ...self::DAY]] + self::WHY);

        return $this->answered($request, $this->reversals->draft($entry, $asked['effective_on'], $asked['reason'], $asked['evidence'], self::reader($request)), 201);
    }

    /** @return array<string, mixed> */
    private static function asked(Request $request): array
    {
        return $request->validate(self::WHY + [
            'kind' => ['required', 'string', Rule::in(ConsolidationAdjustment::KINDS)],
            'effective_on' => ['required', ...self::DAY],
            'lines' => ['required', 'array', 'min:2', 'max:200'],
            'lines.*.account_code' => ['required', 'string', 'max:32'],
            'lines.*.company_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'lines.*.debit' => self::AMOUNT,
            'lines.*.credit' => self::AMOUNT,
            'lines.*.description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }
}
