<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Board;

use App\Domain\Access\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Board\KeepViewRequest;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSavedView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What somebody narrowed a page to and wants again, in one office. Theirs alone. */
final class SavedViewsController extends Controller
{
    /** More than anybody finds their way in. */
    private const MOST = 50;

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->theirs($request->user(), $office)->orderBy('name')->get()->map(self::told(...))->all()]);
    }

    public function store(KeepViewRequest $request, WorkforceOffice $office): JsonResponse
    {
        if ($this->theirs($request->user(), $office)->count() >= self::MOST) {
            return Refusal::because(['too_many_views'], OrdersController::WORDS);
        }

        $view = $this->theirs($request->user(), $office)->createOrFirst(
            ['user_id' => $request->user()->id, 'office_id' => $office->id, 'name' => trim((string) $request->validated('name'))],
            ['page' => $request->validated('page'), 'view' => $request->view()],
        );

        if (! $view->wasRecentlyCreated) {
            return Refusal::because(['view_name_taken'], OrdersController::WORDS);
        }

        $this->audit->log('workforce.view.saved', $view, context: ['legal_entity_ids' => $office->companyIds()], actor: $request->user());

        return response()->json(['data' => self::told($view)], 201);
    }

    public function destroy(Request $request, WorkforceOffice $office, int $view): Response
    {
        $kept = $this->theirs($request->user(), $office)->findOrFail($view);
        $kept->delete();
        $this->audit->log('workforce.view.deleted', $kept, context: ['legal_entity_ids' => $office->companyIds()], actor: $request->user());

        return response()->noContent();
    }

    /** @return Builder<WorkforceSavedView> */
    private function theirs(User $reader, WorkforceOffice $office): Builder
    {
        return WorkforceSavedView::query()->where('user_id', $reader->id)->where('office_id', $office->id);
    }

    /** @return array<string, mixed> */
    private static function told(WorkforceSavedView $view): array
    {
        return ['id' => (int) $view->id, 'name' => $view->name, 'page' => $view->page, 'view' => (object) $view->view];
    }
}
