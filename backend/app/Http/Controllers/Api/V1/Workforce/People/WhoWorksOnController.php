<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\People;

use App\Domain\Workforce\Staff\WhoWorksOn;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Models\WorkforceDeployment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** For the pages of the older centers: which employees, of the offices open to the reader, stand behind what they show. */
final class WhoWorksOnController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(WhoWorksOn::KINDS)], 'which' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/D'], 'entity' => ['sometimes', 'integer', 'min:1'],
        ]);
        $found = WhoWorksOn::find($asked['kind'], $asked['which'], isset($asked['entity']) ? (int) $asked['entity'] : null, $request->user());

        return response()->json(['data' => $found->map(static fn (WorkforceDeployment $one): array => [
            ...Who::employee($one), 'office' => ['id' => (int) $one->office_id, 'name' => $one->office->displayName('en'), 'name_ar' => $one->office->displayName('ar')],
        ])->all()]);
    }
}
