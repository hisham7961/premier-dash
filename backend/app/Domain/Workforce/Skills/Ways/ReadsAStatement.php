<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\ReportFile;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Skills\HowFarRead;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;

/**
 * A finished statement with the rows its file has, of each set of books by itself. Only reports that name no person and
 * no document are read this way: of a register of documents the registry tells the shape, and its rows stay on their page.
 */
final readonly class ReadsAStatement implements Way
{
    public const STATEMENTS = ['financial_summary', 'profit_and_loss', 'balance_sheet', 'cash_flow_statement', 'trial_balance', 'budget_variance', 'sync_completeness', 'odoo_reconciliation'];

    /**
     * @param  list<string>  $reports  the one it reads, or those one is chosen of
     */
    public function __construct(private array $reports, private string $usual = 'last_month') {}

    /** @return list<string> */
    public function reports(): array
    {
        return $this->reports;
    }

    public function takes(): array
    {
        return Fields::days() + (count($this->reports) > 1 ? ['report' => Fields::oneOf($this->reports)] : []);
    }

    public function requires(): array
    {
        return count($this->reports) > 1 ? ['report'] : [];
    }

    public function gives(): array
    {
        return ['figures' => [], 'tables' => $this->reports];
    }

    public function named(): string
    {
        return 'statement '.implode(' ', $this->reports);
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $report = ReportCatalogue::get(count($this->reports) > 1 ? $call->input['report'] : $this->reports[0]);

        $reach = app(HowFarRead::class);
        $read = function (Part $part) use ($call, $reading, $report, $reach): void {
            if (! $call->for->user->hasPermission(Permissions::REPORTS_VIEW) || ! $report->permits($call->for->user)) {
                $reading->without(SkillResult::REFUSED, 'not_permitted');

                return;
            }

            $days = isset($call->input['from'], $call->input['to']) ? DateRange::of($call->input['from'], $call->input['to'])
                : DateRange::preset($call->input['range'] ?? $this->usual, app(EntityClock::class)->today($part->company));
            $far = $reach->of($part, HowFarRead::sourcesOf($report) ?? [], $days->startDate(), $days->endDate());
            $reading->reachedOnly($far);

            if ($far->isNothing) {
                $reading->without(SkillResult::REFUSED, (string) $far->why);

                return;
            }

            $filters = ['from' => $days->startDate(), 'to' => $days->endDate(), ...$part->book === null ? [] : ['currency' => $part->book['currency'], 'companies' => [$part->book['company_id']]]];
            $file = app(ReportFile::class)->build($report, $filters, $call->for->user, $reading->language);
            $reading->restsOn([Permissions::REPORTS_VIEW, ...CompanyAuthority::whatOpened($call->for->user, $report->opensWith(), $part->book === null ? [] : [$part->book['company_id']])]);

            if ($file['unavailable'] ?? false) {
                $reading->without(SkillResult::REFUSED, 'report_cannot_answer');

                return;
            }

            $other = $reading->language === 'ar' ? 'en' : 'ar';
            $this->tell($report, $file, app(ReportFile::class)->build($report, $filters, $call->for->user, $other), $part, $reading, $far->until);
        };

        // One report over one set of books is one step.
        return app(Parts::class)->eachBook($call, $reading, static fn (Part $part) => ReadOnce::during(static fn () => $read($part)));
    }

    /**
     * @param  array<string, mixed>  $file
     * @param  array<string, mixed>  $again  the same in the other language, for the words in its lines
     */
    private function tell(ReportDefinition $report, array $file, array $again, Part $part, Reading $reading, string $asOf): void
    {
        $known = array_column($report->columns, null, 'id');
        $kinds = array_combine($file['columns'], array_map(static fn (string $type): string => match ($type) {
            'text', 'status', 'boolean' => 'text', 'date', 'datetime' => 'day', default => 'figure'
        }, $file['types']));
        $rows = [];
        $others = (static fn (): \Generator => yield from $again['rows'] ?? [])();

        foreach ($file['rows'] as $line) {
            if (count($rows) === Reading::MOST_ROWS) {
                $reading->unknown('more_than_shown');
                break;
            }

            $cells = array_combine($file['columns'], $line);
            $other = $others->valid() ? array_combine($again['columns'], $others->current()) : [];
            $others->next();
            // The same line only where everything but its words is the same.
            $other = array_all($cells, static fn (string $value, string $key): bool => $kinds[$key] === 'text' || ($other[$key] ?? null) === $value) ? $other : [];
            $currency = $cells['currency'] ?? $part->book['currency'] ?? null;
            $rows[] = array_combine($file['columns'], array_map(static fn (string $key, string $value): mixed => match (true) {
                // An empty place stays empty. It is no nought, and why it is empty stands beside it where the report says so.
                $value === '' => null,
                $kinds[$key] === 'text' => $reading->language === 'ar' ? Reading::said($other[$key] ?? $value, $value) : Reading::said($value, $other[$key] ?? null),
                $kinds[$key] !== 'figure' => $value,
                ! is_numeric($value) => $value,
                default => Reading::cell($known[$key]->type === 'money' ? ['value' => $value, 'currency' => $currency] : $value, $known[$key]->unit ?? $known[$key]->type),
            }, array_keys($cells), $cells));
        }

        $reading->table($report->id, $part, array_map(static fn (string $key): array => [
            'key' => $key, 'kind' => $kinds[$key], 'label' => ['en' => $known[$key]->label, 'ar' => $known[$key]->labelAr],
        ], $file['columns']), $rows, title: ['en' => $report->label, 'ar' => $report->labelAr]);
        $rows === [] || $reading->source('report', $report->id.':'.$part->mark(), $reading->language === 'ar' ? $report->labelAr : $report->label, $asOf);
        $reading->aside('method', ['en' => $report->methodologyFor('en'), 'ar' => $report->methodologyFor('ar')], 'informational', $part);
    }
}
