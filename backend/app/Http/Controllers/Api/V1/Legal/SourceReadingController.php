<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Fetch\ReadOnRequest;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Asking for one source to be read now. It is put in the queue, so the answer says that it was asked for. */
final class SourceReadingController extends Controller
{
    use SaysWhyRefused;

    public function store(Request $request, int $source, ReadOnRequest $reading): JsonResponse
    {
        $row = LegalSource::query()->find($source);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        /** @var User $by */
        $by = $request->user();
        $problems = $reading->ask($row, $by);

        return $problems === []
            ? response()->json(['data' => ['id' => (int) $row->id, 'reading' => ReadOnRequest::standing($row->fresh(['readingAsker']))]], 202)
            : $this->refused($problems);
    }
}
