<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Views;

use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Views\Files\ViewFile;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\TakeAViewRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The pages of the center as the server tells them: which there are, one of them, and a file of it. */
final class ViewController extends Controller
{
    public function __construct(private readonly Views $views) {}

    public function index(Request $request): JsonResponse
    {
        $area = $request->validate(['area' => ['sometimes', 'string', Rule::in(array_column(Areas::all(), 'key'))]])['area'] ?? null;

        return response()->json(['data' => [
            'views' => array_map(static fn (array $one): array => [...$one['view']->jsonSerialize(), 'fits' => $one['fits']], $this->views->offered($request->user(), self::scope()->ids(), $area)),
            ...self::scope()->told(),
        ]]);
    }

    public function show(Request $request, string $view): JsonResponse
    {
        $given = $request->except(['companies']);

        return response()->json(['data' => $this->views->told(
            $this->views->ask($view, $request->user(), self::scope()->ids(), $given), $view, $given, self::scope()->told()['left_out'],
        )]);
    }

    public function file(TakeAViewRequest $request, string $view, ViewFile $file): JsonResponse
    {
        $format = $request->validated('format');

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['xlsx', 'csv']], 503);
        }

        $made = $file->make(
            $request->user(), $view, self::scope()->ids(), $request->except(['companies', 'format', 'locale']), $format, $request->validated('locale') ?? app()->getLocale(), self::scope()->told()['left_out'],
        );

        return response()->json(['data' => [
            'id' => $made->id, 'format' => $made->format, 'status' => $made->status, 'row_count' => $made->row_count, 'file_size' => $made->file_size, 'expires_at' => $made->expires_at?->toIso8601String(),
            'download_url' => $made->status === 'completed' ? url('/api/v1/exports/download/'.$made->download_token) : null,
        ]], 201);
    }

    /** Asked for at each request and not kept: a controller may outlive the question it answered. */
    private static function scope(): EnterpriseScope
    {
        return app(EnterpriseScope::class);
    }
}
