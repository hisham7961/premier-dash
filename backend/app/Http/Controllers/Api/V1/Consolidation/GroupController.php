<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\GroupDesk;
use App\Http\Support\Consolidation\GroupOptions;
use App\Http\Support\Consolidation\GroupView;
use App\Models\ConsolidationGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Groups of companies whose books may be added together, across the Odoo accounts they are kept in.
 *
 * Opening one adds nothing up. It says which companies belong together, and what each report of them
 * still needs before there can be one.
 */
final class GroupController extends ConsolidationController
{
    private const NAMES = [
        'name' => ['required', 'string', 'max:160'],
        'name_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
    ];

    public function __construct(private readonly GroupDesk $desk, private readonly GroupView $view) {}

    public function options(GroupOptions $options): JsonResponse
    {
        return response()->json(['data' => $options->all()]);
    }

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['archived' => ['sometimes', 'boolean']]);

        $groups = ConsolidationGroup::query()
            ->when(! (bool) ($asked['archived'] ?? false), static fn ($open) => $open->whereNull('archived_at'))
            ->orderByRaw('archived_at is not null')->orderBy('name')
            ->get();

        return response()->json(['data' => $groups->map($this->view->short(...))->values()->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate(self::NAMES + [
            'head_company_id' => ['required', 'integer', 'min:1'],
            'company_ids' => ['required', 'array', 'min:1', 'max:200'],
            'company_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);

        [$group, $problems] = $this->desk->open(
            self::reader($request), trim($asked['name']), $asked['name_ar'] ?? null, (int) $asked['head_company_id'], array_map(intval(...), $asked['company_ids']),
        );

        return $group === null ? self::refused($problems) : $this->answer($request, $group, 201);
    }

    public function show(Request $request, ConsolidationGroup $group): JsonResponse
    {
        return $this->answer($request, $group);
    }

    public function update(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate(self::NAMES);
        $problems = $this->desk->rename($group, self::reader($request), trim($asked['name']), $asked['name_ar'] ?? null);

        return $problems === [] ? $this->answer($request, $group) : self::refused($problems);
    }

    public function addCompany(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate(['company_id' => ['required', 'integer', 'min:1']]);
        $problems = $this->desk->add($group, self::reader($request), (int) $asked['company_id']);

        return $problems === [] ? $this->answer($request, $group, 201) : self::refused($problems);
    }

    public function removeCompany(Request $request, ConsolidationGroup $group, int $company): JsonResponse
    {
        $problems = $this->desk->remove($group, self::reader($request), $company);

        return $problems === [] ? $this->answer($request, $group) : self::refused($problems);
    }

    /** Put away with everything in it. Nothing is deleted. */
    public function archive(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $problems = $this->desk->archive($group, self::reader($request));

        return $problems === [] ? $this->answer($request, $group) : self::refused($problems);
    }

    private function answer(Request $request, ConsolidationGroup $group, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->view->whole($group->fresh('maker') ?? $group, self::reader($request))], $status);
    }
}
