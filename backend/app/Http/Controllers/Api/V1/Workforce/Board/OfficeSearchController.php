<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Search\FoundGroup;
use App\Http\Controllers\Controller;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One field over an office: who works in it, its departments, its work, and what every other piece adds. */
final class OfficeSearchController extends Controller
{
    public function __invoke(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['q' => ['required', 'string', 'min:2', 'max:120'], 'per_group' => ['sometimes', 'integer', 'min:1', 'max:20']]);
        $words = mb_strtolower(Folded::text(trim($asked['q'])));
        $groups = [];

        foreach (mb_strlen($words) < 2 ? [] : app()->tagged(Searched::class) as $piece) {
            foreach ($piece->find($office, $request->user(), $words, (int) ($asked['per_group'] ?? 5)) as $found) {
                $groups[] = self::told($found);
            }
        }

        return response()->json(['data' => ['groups' => $groups], 'meta' => ['skipped' => []]]);
    }

    /** @return array<string, mixed> */
    private static function told(FoundGroup $found): array
    {
        return ['type' => $found->type, 'label' => $found->label['en'], 'label_ar' => $found->label['ar'], 'total' => $found->total, 'results' => $found->results];
    }
}
