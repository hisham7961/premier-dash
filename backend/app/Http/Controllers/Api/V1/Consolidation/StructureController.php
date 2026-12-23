<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\Papers\PaperDesk;
use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Who belongs to a group, how much of each is the group's, how each is taken in, and which of two copies counts. */
final class StructureController extends DraftsPapers
{
    public function __construct(PaperView $view, private readonly PaperDesk $desk)
    {
        parent::__construct($view);
    }

    public function index(ConsolidationGroup $group): JsonResponse
    {
        return $this->listed($group, ConsolidationStructure::class, 'version');
    }

    public function store(Request $request, ConsolidationGroup $group): JsonResponse
    {
        return $this->answered($request, $this->desk->draft(ConsolidationStructure::class, $group, self::asked($request), self::reader($request)), 201);
    }

    public function show(Request $request, ConsolidationGroup $group, ConsolidationStructure $structure): JsonResponse
    {
        return $this->shown($request, $structure);
    }

    public function update(Request $request, ConsolidationGroup $group, ConsolidationStructure $structure): JsonResponse
    {
        return $this->answered($request, $this->desk->change($structure, self::asked($request), self::reader($request)));
    }

    /** @return array<string, mixed> */
    private static function asked(Request $request): array
    {
        $day = ['sometimes', 'nullable', ...self::DAY];
        $basis = ['sometimes', 'nullable', 'string', 'max:1000'];

        return $request->validate(self::FROM + [
            'members' => ['present', 'array', 'max:200'],
            'members.*.company_id' => ['required', 'integer', 'min:1'],
            // A share is a number of hundredths with up to six places, sent as text so that none is lost.
            'members.*.ownership' => ['required', 'string', 'regex:/^(100(\.0{1,6})?|\d{1,2}(\.\d{1,6})?)$/'],
            'members.*.control' => ['required', 'string', Rule::in(ConsolidationMember::CONTROLS)],
            'members.*.method' => ['required', 'string', Rule::in(ConsolidationMember::METHODS)],
            'members.*.joined_on' => $day,
            'members.*.left_on' => $day,
            'members.*.investment' => ['sometimes', 'nullable', 'string', Rule::in(ConsolidationMember::INVESTMENTS)],
            'members.*.basis' => $basis,
            'rulings' => ['sometimes', 'array', 'max:200'],
            'rulings.*.company_id' => ['required', 'integer', 'min:1'],
            'rulings.*.other_company_id' => ['required', 'integer', 'min:1'],
            'rulings.*.verdict' => ['required', 'string', Rule::in(ConsolidationPairRuling::VERDICTS)],
            'rulings.*.counts_company_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'rulings.*.basis' => $basis,
        ]);
    }
}
