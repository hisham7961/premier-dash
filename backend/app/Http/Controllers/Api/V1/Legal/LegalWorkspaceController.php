<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Providers\Legal\AdvisorPacks;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the workspace offers beside the conversation itself, for one legal entity. */
class LegalWorkspaceController extends Controller
{
    /** The pack an answer offered, made as the reader's own request and not the assistant's. */
    public function advisorPack(Request $request, LegalEntity $entity, AdvisorPacks $packs): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        abort_unless(AdvisorPacks::mayMake($reader), 403, __('legal.advisor_pack_not_permitted'));

        $asked = $request->validate([
            'purpose' => ['required', 'string', Rule::in(array_keys(AdvisorPacks::PURPOSES))],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', static function (string $attribute, mixed $value, callable $fail) use ($request): void {
                if (CarbonImmutable::parse((string) $request->input('from'))->diffInDays(CarbonImmutable::parse((string) $value)) >= AdvisorPacks::MOST_DAYS) {
                    $fail(__('legal.advisor_pack_period'));
                }
            }],
        ]);
        $export = $packs->make($entity, $asked['purpose'], $asked['from'], $asked['to'], $reader, app()->getLocale());

        return response()->json(['data' => [
            'id' => (int) $export->id,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === ReportExport::COMPLETED ? url('/api/v1/exports/download/'.$export->download_token) : null,
        ]], 201);
    }
}
