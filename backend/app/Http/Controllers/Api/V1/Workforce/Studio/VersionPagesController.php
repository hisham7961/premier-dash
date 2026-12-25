<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Workforce\Studio\Comparison;
use App\Domain\Workforce\Studio\Preview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\CompareVersionsRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A version of an employee looked at in three ways: as it is written, by what it would let the employee do, and beside another one. */
final class VersionPagesController extends Controller
{
    use TellsTheStudio;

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

    /** @return array<string, mixed>|null */
    private function whose(WorkforceDeploymentVersion $version): ?array
    {
        return StaffAnswer::employee($version->deployment()->with('employee')->first());
    }
}
