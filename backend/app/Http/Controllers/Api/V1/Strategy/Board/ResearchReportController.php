<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Board;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Strategy\Board\ResearchReport;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Board\ResearchReportRequest;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** What research found and what changed, taken out as a file. The file asks for the same permissions again when it is opened. */
final class ResearchReportController extends Controller
{
    public function __invoke(ResearchReportRequest $request, LegalEntity $entity, ResearchReport $report, CompanyKnowledge $knowledge, ReportRunner $runner): JsonResponse
    {
        [$from, $to, $format, $reader] = [$request->validated('from'), $request->validated('to'), $request->validated('format'), $request->user()];

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= ResearchReport::MOST_DAYS) {
            return Refusal::because(['too_many_days'], 'strategy_board');
        }

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $who = $knowledge->of($entity)->without($reader);
        $read = $report->read($who, $from, $to, $reader);
        $export = $runner->runView(
            $reader, $format,
            ['view' => ResearchReport::VIEW, 'legal_entity_id' => (int) $entity->id, 'from' => $from, 'to' => $to, 'relies_on' => $read['needs']],
            ['locale' => app()->getLocale(), 'period' => ReportMeta::period($from, $to, app()->getLocale()), 'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'), 'synced' => null],
            static fn (string $locale): array => $report->build($read, $who, $reader, $locale),
        );

        return response()->json(['data' => [
            'id' => $export->id, 'format' => $export->format, 'status' => $export->status, 'row_count' => $export->row_count, 'file_size' => $export->file_size, 'expires_at' => $export->expires_at?->toIso8601String(),
            'download_url' => $export->status === 'completed' ? url('/api/v1/exports/download/'.$export->download_token) : null, 'some_are_withheld' => $read['withheld'],
        ]], 201);
    }
}
