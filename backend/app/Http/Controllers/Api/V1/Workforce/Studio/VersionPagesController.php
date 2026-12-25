<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Studio\Comparison;
use App\Domain\Workforce\Studio\Preview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\CompareVersionsRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A version of an employee looked at in four ways: as it is written, by what it would let the employee do, beside another one, and by what happened to it. */
final class VersionPagesController extends Controller
{
    use TellsTheStudio;

    private const PER_PAGE = 50;

    public function __construct(private readonly StudioAnswer $answer, private readonly StaffAnswer $staff) {}

    public function builder(Request $request, WorkforceOffice $office, WorkforceDeploymentVersion $version): JsonResponse
    {
        return response()->json(['data' => $this->answer->builder($version, $office, $request->user())]);
    }

    /** For the person who asks: whom it works for decides what it may see. */
    public function preview(Request $request, WorkforceOffice $office, WorkforceDeploymentVersion $version, Preview $preview): JsonResponse
    {
        return response()->json(['data' => ['employee' => $this->whose($version), 'version' => $this->staff->versionRow($version, $office, $request->user())] + $preview->of($version, $office, $request->user())]);
    }

    /** Beside the version that was named, or the one in force, or the one before. The first one stands beside nothing. */
    public function compare(CompareVersionsRequest $request, WorkforceOffice $office, WorkforceDeploymentVersion $version, Comparison $comparison): JsonResponse
    {
        $number = $request->validated('with');
        $others = WorkforceDeploymentVersion::query()->where('deployment_id', $version->deployment_id)->whereKeyNot($version->id);
        $inForce = $version->deployment->version_id;
        $other = $number !== null
            ? (clone $others)->where('number', $number)->first()
            : ($inForce === null ? null : (clone $others)->whereKey($inForce)->where('number', '<', $version->number)->first()) ?? (clone $others)->where('number', '<', $version->number)->orderByDesc('number')->first();

        if ($number !== null && $other === null) {
            return $this->refused(['nothing_to_compare_with']);
        }

        return response()->json(['data' => [
            'employee' => $this->whose($version),
            'version' => $this->staff->versionRow($version, $office, $request->user()), 'with' => $other === null ? null : $this->staff->versionRow($other, $office, $request->user()),
            ...$comparison->of($other?->terms ?? [], $version->terms, $office, $request->user()),
        ]]);
    }

    /** What happened to an employee, the newest first: each stage of its own and of its versions, and each new place. */
    public function history(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $page = WorkforceEvent::query()->where('deployment_id', $deployment->id)->whereIn('type', [EventType::DeploymentStage->value, EventType::VersionStage->value, EventType::DeploymentPlaced->value])
            ->orderByDesc('seq')->paginate(self::PER_PAGE);
        $people = User::query()->withTrashed()->whereKey($page->getCollection()->where('actor_kind', 'person')->pluck('actor_id')->unique()->all())->get()->keyBy('id');

        return response()->json([
            'data' => $page->getCollection()->map(static fn (WorkforceEvent $one): array => [
                'seq' => $one->seq, 'type' => $one->type->value, 'at' => $one->at->toIso8601String(), 'by' => $one->actor_kind === 'person' ? StaffAnswer::person($people->get($one->actor_id)) : null, 'facts' => (object) $one->facts,
            ])->all(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function whose(WorkforceDeploymentVersion $version): ?array
    {
        return StaffAnswer::employee($version->deployment()->with('employee')->first());
    }
}
