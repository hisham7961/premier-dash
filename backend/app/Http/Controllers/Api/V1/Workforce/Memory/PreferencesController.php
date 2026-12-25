<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Memory;

use App\Domain\Workforce\Knowledge\Preferences;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkforcePreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The wishes of whoever is signed in, and of nobody else. */
final class PreferencesController extends Controller
{
    public function __construct(private readonly Preferences $preferences) {}

    public function index(): JsonResponse
    {
        return $this->told();
    }

    public function store(Request $request): JsonResponse
    {
        return $this->said($request, null, 201);
    }

    public function update(Request $request, WorkforcePreference $preference): JsonResponse
    {
        return $this->said($request, $preference);
    }

    public function destroy(Request $request, WorkforcePreference $preference): JsonResponse
    {
        $this->preferences->takeBack($preference, $request->user());

        return $this->told();
    }

    private function said(Request $request, ?WorkforcePreference $instead, int $status = 200): JsonResponse
    {
        $said = $request->validate([
            'kind' => ['required', 'string', Rule::in(WorkforcePreference::KINDS)],
            'text' => ['required', 'string', 'max:'.Preferences::LONGEST],
            'office_id' => ['present', 'nullable', 'integer'],
        ]);
        /** @var User $by */
        $by = $request->user();
        [, $problems] = $this->preferences->say($by, $said['kind'], $said['text'], $said['office_id'] === null ? null : (int) $said['office_id'], $instead);

        return $problems === [] ? $this->told($status) : KnowledgeController::refused($problems);
    }

    private function told(int $status = 200): JsonResponse
    {
        return response()->json(['data' => WorkforcePreference::query()->orderByRaw('office_id is not null')->orderBy('office_id')->orderBy('id')->get()->map(static fn (WorkforcePreference $one): array => [
            'id' => (int) $one->id, 'office_id' => $one->office_id === null ? null : (int) $one->office_id, 'kind' => $one->kind, 'text' => $one->text, 'said_at' => $one->updated_at?->toIso8601String(),
        ])->all(), 'meta' => ['kinds' => WorkforcePreference::KINDS, 'one_of' => WorkforcePreference::ONE_OF, 'at_most' => Preferences::AT_MOST]], $status);
    }
}
