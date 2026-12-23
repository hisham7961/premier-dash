<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Consolidation\Matching\ContactDesk;
use App\Http\Support\Consolidation\CompaniesNamed;
use App\Http\Support\Consolidation\GroupWords;
use App\Models\ConsolidationGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contacts in the books that may be a company of the group, and what somebody said about each.
 *
 * Never with the tax number itself: that it is the same as a company's is enough to say why a contact
 * is here.
 */
final class ContactController extends ConsolidationController
{
    public function __construct(private readonly ContactDesk $desk) {}

    public function index(ConsolidationGroup $group): JsonResponse
    {
        $found = $this->desk->of($group);
        $companies = CompaniesNamed::of([...array_merge(...array_column($found, 'in')), ...array_merge(...array_column($found, 'may_be')), ...array_map(static fn (array $one): ?int => $one['settled']?->is_company_id, $found)]);
        $named = static fn (array $ids): array => array_values(array_intersect_key($companies, array_flip($ids)));

        return response()->json([
            'data' => array_map(static fn (array $one): array => [
                'id' => $one['id'],
                'name' => $one['name'],
                'in_books_of' => $named($one['in']),
                'may_be' => $named($one['may_be']),
                'signs' => GroupWords::all('contact_sign', $one['signs']),
                'is_open' => ! $one['holds'],
                'settled' => $one['settled'] === null ? null : [
                    'is' => $companies[(int) $one['settled']->is_company_id] ?? null,
                    'note' => $one['settled']->note,
                    'by' => $one['settled']->settler?->name,
                    'at' => $one['settled']->settled_at->toIso8601String(),
                ],
            ], $found),
            'meta' => ['open' => count(array_filter($found, static fn (array $one): bool => ! $one['holds']))],
        ]);
    }

    /** Which company it is, or none, with the reason. It changes the next report and none that was made. */
    public function settle(Request $request, ConsolidationGroup $group): JsonResponse
    {
        $asked = $request->validate([
            'contact_id' => ['required', 'integer', 'min:1'],
            'company_id' => ['present', 'nullable', 'integer', 'min:1'],
            'note' => ['required', 'string', 'max:1000'],
        ]);
        $problems = $this->desk->settle($group, self::reader($request), (int) $asked['contact_id'], $asked['company_id'] === null ? null : (int) $asked['company_id'], $asked['note']);

        return $problems === [] ? $this->index($group) : self::refused($problems);
    }
}
