<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;

/** A file about one office, through the one way files leave: every company behind the office is named on it, and the rights are asked again when it is fetched. */
final readonly class FileOfAnOffice
{
    public function __construct(private ReportRunner $runner) {}

    /**
     * @param  array<string, mixed>  $about  what the row of the export says beside view, companies and days
     * @param  Closure(string): array<string, mixed>  $build
     */
    public function make(User $reader, WorkforceOffice $office, string $view, string $format, string $from, string $to, array $about, Closure $build): JsonResponse
    {
        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $office->companyIds()))));
        $file = $this->runner->runView(
            $reader, $format,
            ['view' => $view, 'companies' => $books, 'legal_entity_ids' => $office->companyIds(), 'from' => $from, 'to' => $to, ...$about,
                // Asked again when the file is fetched, for each of the companies: what is in it, and what a group asks beside the right to look.
                'relies_on' => array_values(array_unique([...$about['relies_on'] ?? [], ...array_diff(OfficesInReach::asks($office), [Permissions::WORKFORCE_VIEW])]))],
            ['locale' => app()->getLocale(), 'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'), 'companies' => $office->displayName(app()->getLocale())],
            $build,
        );

        return response()->json(['data' => [
            'id' => $file->id, 'format' => $file->format, 'status' => $file->status, 'row_count' => $file->row_count, 'file_size' => $file->file_size, 'expires_at' => $file->expires_at?->toIso8601String(),
            'download_url' => $file->status === 'completed' ? url('/api/v1/exports/download/'.$file->download_token) : null,
        ]], 201);
    }
}
