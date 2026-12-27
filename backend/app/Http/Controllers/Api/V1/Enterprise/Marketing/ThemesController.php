<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Marketing;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Marketing\ThemeDesk;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Marketing\ThemesRequest;
use App\Http\Support\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What creatives are about, in the words of the company. */
final class ThemesController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly ThemeDesk $desk) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'without' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1']]);
        $told = $this->desk->all((int) $this->scope->company()->id, $asked['search'] ?? null, $request->boolean('without'));

        return response()->json(['data' => $told->items(), 'themes' => $this->desk->words((int) $this->scope->company()->id), 'meta' => ['current_page' => $told->currentPage(), 'last_page' => $told->lastPage(), 'per_page' => $told->perPage(), 'total' => $told->total()]]);
    }

    public function update(ThemesRequest $request): JsonResponse
    {
        try {
            $said = $this->desk->say((int) $this->scope->company()->id, $request->integer('source'), $request->validated('creatives'), $request->validated('theme'), $request->user());
        } catch (DecisionRefused $not) {
            return Refusal::because([$not->why], 'enterprise_marketing', $not->status);
        }

        return response()->json(['data' => ['changed' => $said, 'themes' => $this->desk->words((int) $this->scope->company()->id)]]);
    }
}
