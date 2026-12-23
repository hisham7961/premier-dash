<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\MissingPermission;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\Memory\CorporateMemory;
use App\Domain\Legal\Workspace\Memory\MemoryEntry;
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
    /**
     * The entity's history in one line: what was asked, written, decided, filed and put on file.
     *
     * Read out of the stores that hold it and authorised again here, for whoever is asking now.
     */
    public function memory(Request $request, LegalEntity $entity, CorporateMemory $memory): JsonResponse
    {
        $asked = $request->validate([
            'kinds' => ['sometimes', 'array'],
            'kinds.*' => ['string', Rule::in($memory->kinds())],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        /** @var User $reader */
        $reader = $request->user();
        $page = (int) ($asked['page'] ?? 1);
        $perPage = (int) ($asked['per_page'] ?? 50);
        $line = $memory->of($entity, $reader, $asked['kinds'] ?? [], $asked['from'] ?? null, $asked['to'] ?? null, $page, $perPage);

        return response()->json([
            'data' => $line['entries'],
            'meta' => [
                'total' => $line['total'],
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($line['total'] / $perPage)),
                'kinds' => array_map(static fn (string $kind): array => [
                    'key' => $kind, 'count' => $line['counts'][$kind] ?? 0, ...MemoryEntry::words('kinds.'.$kind),
                ], $memory->kinds()),
                'withheld' => count(array_filter($line['entries'], static fn (array $entry): bool => $entry['withheld'])),
                // Said beside the list, or its silence about other people's questions reads as there being none.
                'consultations_are' => MemoryEntry::words('consultations_are_yours'),
                'statement' => LegalDisclosure::statement(),
            ],
        ]);
    }

    /** The pack an answer offered, made as the reader's own request and not the assistant's. */
    public function advisorPack(Request $request, LegalEntity $entity, AdvisorPacks $packs): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        if (($lacks = AdvisorPacks::whatIsMissing($reader)) !== null) {
            throw MissingPermission::of($lacks, $reader, 'legal.advisor_pack_not_permitted');
        }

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
