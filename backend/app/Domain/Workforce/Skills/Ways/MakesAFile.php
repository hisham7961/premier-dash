<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\AuthorityInView;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\ReportExport;

/**
 * A finished report as a file, one for each set of books, made at once and under the ceiling of whoever asks: a job
 * would make it without. It is the file of the person it is made for, and is fetched where their other files are.
 */
final readonly class MakesAFile implements Way
{
    /** A file is held to the same formats as a table. A printed page needs a browser the server may not have. */
    private const FORMATS = ['xlsx', 'csv'];

    public function takes(): array
    {
        return ['report' => Fields::words(64), 'format' => Fields::oneOf(self::FORMATS), 'from' => Fields::day(), 'to' => Fields::day()];
    }

    public function requires(): array
    {
        return ['report', 'from', 'to'];
    }

    public function gives(): array
    {
        return ['figures' => [], 'tables' => []];
    }

    public function named(): string
    {
        return 'file';
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $wanted = $call->input['report'];
        $user = $call->for->user;

        if (! ReportCatalogue::has($wanted)) {
            throw new NotWithout('report');
        }

        $report = ReportCatalogue::get($wanted);

        if (! in_array($call->input['format'] ?? 'xlsx', $report->formats, true)) {
            throw new NotWithout('format');
        }

        return app(Parts::class)->eachBook($call, $reading, static function (Part $part) use ($call, $reading, $report, $user): void {
            if (! $report->permits($user)) {
                $reading->without($part, SkillResult::REFUSED, 'not_permitted');

                return;
            }

            $format = $call->input['format'] ?? 'xlsx';
            $days = ['from' => $call->input['from'], 'to' => $call->input['to']];
            $filters = $days + ['currency' => $part->book['currency'], 'companies' => [$part->book['company_id']]];
            [, $file] = app(GuardrailGate::class)->run(
                new GuardrailAttempt(GuardedOperation::EXPORT, $user, [$part->book['company_id']], [(int) $part->company->id], 'report:'.$report->id, ['format' => $format] + $filters, ['report' => $report->id, 'format' => $format] + $days, GuardrailAttempt::ASSISTANT),
                static fn (): ReportExport => app(AuthorityInView::class)->forAFile(static fn (): ReportExport => app(ReportRunner::class)->run($user, $report->id, $format, $filters)),
            );

            if (! $file instanceof ReportExport || $file->status !== ReportExport::COMPLETED) {
                $reading->without($part, $file === null ? SkillResult::REFUSED : SkillResult::FAILED, $file === null ? 'guardrail_blocked' : 'went_wrong');

                return;
            }

            $reading->restsOn([$report->permission]);
            $reading->made('report_export', (int) $file->id);
            $reading->source('report_export', (int) $file->id, $reading->language === 'ar' ? $report->labelAr : $report->label, $days['to']);
        });
    }
}
