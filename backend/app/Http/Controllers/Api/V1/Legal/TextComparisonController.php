<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Domain\Legal\Worded;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalSourceVersion;
use App\Models\LegalTextComparison;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Texts held beside the original: how one came out, and which rules in force rest on one that was not. */
final class TextComparisonController extends Controller
{
    use SaysWhyRefused;

    /** The texts behind rules in force that nobody has compared, each with the rules that rest on it. */
    public function index(Request $request): JsonResponse
    {
        $place = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer']])['jurisdiction_id'] ?? null;
        $texts = UncomparedTexts::listed($place === null ? null : Jurisdiction::idsWithin((int) $place));

        return response()->json([
            'data' => $texts,
            'meta' => ['rules' => count(array_unique(array_merge(...array_map(
                static fn (array $text): array => array_column($text['rules'], 'version_id'),
                $texts,
            ))))],
        ]);
    }

    /** Somebody compared a text with the original and says how it came out. Nothing enters into force by it. */
    public function store(Request $request, int $source, int $version, TextComparisons $comparisons, AuditLogger $audit): JsonResponse
    {
        $text = LegalSourceVersion::query()->with('source')->where('legal_source_id', $source)->find($version);

        if ($text === null) {
            return response()->json(['message' => __('legal.source_version_not_found')], 404);
        }

        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:12'],
            'compared_with' => ['sometimes', 'nullable', 'string', 'max:500'],
            'compared_with_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'compared_on' => ['sometimes', 'nullable', 'string', 'max:10'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$comparison, $problems] = $comparisons->record($text, $data, $request->user());

        if (! $comparison instanceof LegalTextComparison) {
            return $this->refused($problems);
        }

        // The place it was compared with is published law. What somebody wrote beside it is not copied out.
        $audit->log('legal.source_version.compared', $text, ['verification_state'], [
            'legal_source_id' => $source,
            'outcome' => $comparison->outcome,
            'compared_on' => $comparison->compared_on->toDateString(),
            'names_the_official_place' => $comparison->compared_with !== null,
            'content_digest' => $comparison->content_digest,
        ], $request->user());

        $text->refresh();

        return response()->json(['data' => [
            'verification' => Worded::of('verification', TextComparisons::standing($text)),
            'comparison' => TextComparisons::told($comparison),
        ]], 201);
    }
}
