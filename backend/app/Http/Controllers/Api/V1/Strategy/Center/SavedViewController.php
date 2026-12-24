<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Center;

use App\Domain\Access\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\SaveViewRequest;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategySavedView;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The views of the strategic center somebody keeps for themselves, of one company. */
final class SavedViewController extends Controller
{
    /** More than anybody finds their way in. */
    private const MOST = 50;

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $views = $this->theirs($request->user(), $entity)->orderBy('name')->get();

        return response()->json(['data' => $views->map(self::told(...))->all()]);
    }

    public function store(SaveViewRequest $request, LegalEntity $entity): JsonResponse
    {
        $theirs = $this->theirs($request->user(), $entity);
        $name = trim((string) $request->validated('name'));

        if ((clone $theirs)->count() >= self::MOST) {
            return Refusal::because(['too_many_views'], 'strategy_web');
        }

        $view = $theirs->createOrFirst(
            ['user_id' => $request->user()->id, 'legal_entity_id' => $entity->id, 'name' => $name],
            ['page' => $request->validated('page'), 'view' => $request->view()],
        );

        if (! $view->wasRecentlyCreated) {
            return Refusal::because(['view_name_taken'], 'strategy_web');
        }

        $this->audit->log('strategy.view.saved', $view, actor: $request->user());

        return response()->json(['data' => self::told($view)], 201);
    }

    public function destroy(Request $request, LegalEntity $entity, int $view): Response
    {
        $kept = $this->theirs($request->user(), $entity)->findOrFail($view);
        $kept->delete();
        $this->audit->log('strategy.view.deleted', $kept, actor: $request->user());

        return response()->noContent();
    }

    /** @return Builder<StrategySavedView> */
    private function theirs(User $reader, LegalEntity $company): Builder
    {
        return StrategySavedView::query()->where('user_id', $reader->id)->where('legal_entity_id', $company->id);
    }

    /** @return array<string, mixed> */
    private static function told(StrategySavedView $view): array
    {
        return ['id' => (int) $view->id, 'name' => $view->name, 'page' => $view->page, 'view' => (object) $view->view];
    }
}
