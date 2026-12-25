<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Workforce\Skills\HowFarRead;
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

    /** @return list<string> every report it can make a file of */
    public static function reports(): array
    {
        return array_keys(array_filter(ReportCatalogue::all(), static fn (ReportDefinition $one): bool => array_intersect(self::FORMATS, $one->formats) !== []));
    }

    /** @return array{en: string, ar: string}|null */
    public static function nameOf(string $report): ?array
    {
        return ReportCatalogue::has($report) ? ['en' => ReportCatalogue::get($report)->label, 'ar' => ReportCatalogue::get($report)->labelAr] : null;
    }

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

        $reach = app(HowFarRead::class);

        return app(Parts::class)->eachBook($call, $reading, static function (Part $part) use ($call, $reading, $report, $user, $reach): void {
            if (! $report->permits($user)) {
                $reading->without(SkillResult::REFUSED, 'not_permitted');

                return;
            }

            $format = $call->input['format'] ?? 'xlsx';
            $days = ['from' => $call->input['from'], 'to' => $call->input['to']];
            $far = $reach->of($part, HowFarRead::sourcesOf($report) ?? [], $days['from'], $days['to']);
            $reading->reachedOnly($far);

            if ($far->isNothing) {
                $reading->without(SkillResult::REFUSED, (string) $far->why);

                return;
            }

            $filters = $days + ['currency' => $part->book['currency'], 'companies' => [$part->book['company_id']]];
            $file = self::madeBefore($call, $report->id, $format, $filters);
            $file === null && [, $file] = app(GuardrailGate::class)->run(
                new GuardrailAttempt(GuardedOperation::EXPORT, $user, [$part->book['company_id']], [(int) $part->company->id], 'report:'.$report->id, ['format' => $format] + $filters, ['report' => $report->id, 'format' => $format] + $days, GuardrailAttempt::ASSISTANT),
                static fn (): ReportExport => app(AuthorityInView::class)->forAFile(static fn (): ReportExport => app(ReportRunner::class)->run($user, $report->id, $format, $filters)),
            );

            if (! $file instanceof ReportExport || $file->status !== ReportExport::COMPLETED) {
                $reading->without($file === null ? SkillResult::REFUSED : SkillResult::FAILED, $file === null ? 'guardrail_blocked' : 'went_wrong');

                return;
            }

            $reading->restsOn(CompanyAuthority::whatOpened($user, $report->fileOpensWith(), [$part->book['company_id']]));
            $reading->made('report_export', (int) $file->id);
            $reading->source('report_export', (int) $file->id, $reading->language === 'ar' ? $report->labelAr : $report->label, $far->until);
        });
    }

    /**
     * The file this piece of work made of the same books already, before it was interrupted.
     *
     * @param  array<string, mixed>  $filters
     */
    private static function madeBefore(SkillCall $call, string $report, string $format, array $filters): ?ReportExport
    {
        $ids = array_column(array_filter($call->before, static fn (array $one): bool => $one['kind'] === 'report_export'), 'id');

        return $ids === [] ? null : ReportExport::query()->whereKey($ids)->where(['user_id' => $call->for->user->id, 'report_key' => $report, 'format' => $format])->orderByDesc('id')->get()
            ->first(static fn (ReportExport $one): bool => $one->isDownloadable() && array_intersect_key((array) $one->filters, $filters) == $filters);
    }
}
