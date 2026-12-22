<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Concerns\SendsExportedFiles;
use App\Http\Controllers\Controller;
use App\Http\Support\FilingPresenter;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalTaxonomy;
use App\Providers\Legal\FilingDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The documents of a filing: making one, and taking one away.
 *
 * Every one that was made is still there, after another was made, after the filing was handed in
 * and after it was amended.
 */
class FilingDocumentController extends Controller
{
    use AnswersForFilings;
    use SendsExportedFiles;

    public function __construct(
        private readonly FilingDocuments $documents,
        private readonly FilingPresenter $presenter,
    ) {}

    public function store(Request $request, LegalFiling $filing): JsonResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(FilingDocuments::formats())],
            'taxonomy_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        if ($data['format'] === 'pdf' && ReportWriter::browser() === null) {
            return response()->json(MissingPdfBrowser::answer(), 503);
        }

        $taxonomy = isset($data['taxonomy_id']) ? LegalTaxonomy::query()->find((int) $data['taxonomy_id']) : null;

        if (isset($data['taxonomy_id']) && $taxonomy === null) {
            return self::refused(['unknown:taxonomy']);
        }

        $filing->loadMissing(FilingPresenter::RELATIONS);
        [$document, $problems] = $this->documents->make($filing, (string) $data['format'], $taxonomy, app()->getLocale(), self::reader($request));

        return $document === null
            ? self::refused($problems)
            : response()->json(['data' => $this->presenter->whole($filing->fresh() ?? $filing, self::reader($request))], 201);
    }

    /** The bytes, for anybody entitled to the figures in them and not only whoever made it. */
    public function download(Request $request, LegalFilingArtifact $document): StreamedResponse|JsonResponse
    {
        $user = self::reader($request);

        if (! ReportPackages::permits(ReportPackages::FILING, $user, $document->made_from['carries'] ?? [])) {
            return response()->json(['error' => 'not_permitted', 'message' => FilingPresenter::withheld()['en'], 'message_ar' => FilingPresenter::withheld()['ar']], 403);
        }

        $export = $document->export;

        if ($export === null || ! $export->isDownloadable()) {
            return response()->json([
                'error' => 'expired',
                'message' => 'This document is no longer kept. Make it again.',
                'message_ar' => 'لم يعد هذا المستند محفوظاً. أصدره من جديد.',
            ], 410);
        }

        return $this->sendExportedFile(
            $export,
            'filing-'.$document->legal_filing_id.'-'.$document->id.'.'.self::extensionOf($export),
            fn () => $this->documents->recordDownload($document, $user),
        );
    }
}
