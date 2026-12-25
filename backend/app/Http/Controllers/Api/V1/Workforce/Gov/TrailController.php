<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Gov;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\TrailReaders;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Gov\ReadTrailRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Resources\Workforce\TrailInWords;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Who did what in this office, out of the one trail of the platform and by its own rules of who reads an entry. */
final class TrailController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(ReadTrailRequest $request, WorkforceOffice $office, CompanyContext $companies, OfficeClock $clock): JsonResponse
    {
        $asked = $request->validated();
        // An act in the office of a group has an entry under each of its companies. Here it is told once.
        $entries = static fn (): Builder => TrailReaders::readableBy($request->user(), $companies->grantedIds())
            ->whereRaw("(context->>'workforce_office_id')::bigint = ?", [$office->id])->where('legal_entity_id', $office->companyIds()[0]);

        $found = $entries()->with('user')
            ->when($asked['action'] ?? null, static fn (Builder $all, string $action): Builder => str_ends_with($action, '.') ? $all->where('action', 'like', addcslashes($action, '%_\\').'%') : $all->where('action', $action))
            ->when($asked['person'] ?? null, static fn (Builder $all, int|string $person): Builder => $all->where('user_id', $person))
            ->when($asked['from'] ?? null, static fn (Builder $all, string $day): Builder => $all->where('created_at', '>=', $clock->dayStart($office, $day)))
            ->when($asked['to'] ?? null, static fn (Builder $all, string $day): Builder => $all->where('created_at', '<', $clock->dayStart($office, CarbonImmutable::parse($day)->addDay()->toDateString())))
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => array_map(static fn (AuditLog $one): array => [
                'id' => (int) $one->id, 'action' => $one->action, 'by' => $one->user === null ? null : StaffAnswer::person($one->user), 'by_the_platform' => $one->user_id === null,
                'about' => $one->subject_type === null ? null : ['kind' => class_basename($one->subject_type), 'id' => (int) $one->subject_id], 'changes' => $one->changes, 'said' => TrailInWords::of($one), 'at' => $one->created_at->toIso8601String(),
            ], $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'per_page' => $found->perPage(), 'last_page' => $found->lastPage(), 'actions' => $entries()->distinct()->orderBy('action')->pluck('action')->all(),
                'people' => User::query()->whereIn('id', $entries()->whereNotNull('user_id')->distinct()->select('user_id'))->orderBy('name')->get(['id', 'name'])->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->all()],
        ]);
    }
}
