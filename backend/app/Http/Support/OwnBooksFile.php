<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportColumn;
use App\Domain\Reporting\ReportExecutor;
use App\Domain\Reporting\Statements\Statement;
use App\Models\LegalEntity;
use Generator;

/**
 * One statement out of the books a company keeps here, as a file.
 *
 * A file is read away from the page that explained it, so it says on itself how far those books are known
 * to be complete.
 */
final readonly class OwnBooksFile
{
    public function __construct(private ReportExecutor $cells) {}

    /**
     * @param  Statement  $made  as its reader has it on the page, without what is closed to them
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public function build(LegalEntity $owner, string $statement, Statement $made, string $from, string $to, string $locale): array
    {
        $report = ReportCatalogue::get($statement);
        $arabic = $locale === 'ar';
        $columns = $report->columns;

        return [
            'title' => ($arabic ? $report->labelAr : $report->label).' - '.$owner->displayName($locale),
            'columns' => array_map(static fn (ReportColumn $column): string => $column->id, $columns),
            'types' => array_map(static fn (ReportColumn $column): string => $column->type, $columns),
            'headers' => array_map(static fn (ReportColumn $column): string => $arabic ? $column->labelAr : $column->label, $columns),
            'rows' => $this->rows($made, $columns, $arabic),
            'notes' => [OwnBooks::over($owner, $from, $to)->saidOfTheState($locale), (string) __('legal_books.not_audited', [], $locale)],
        ];
    }

    /** @param  list<ReportColumn>  $columns */
    private function rows(Statement $made, array $columns, bool $arabic): Generator
    {
        foreach ($made->rows() as $row) {
            $cells = $this->cells->cells($row, $columns, (string) $made->currency);

            yield array_map(static fn (ReportColumn $column): mixed => ($arabic && $column->localised ? $cells[$column->id.'_ar'] ?? null : null) ?? $cells[$column->id] ?? null, $columns);
        }
    }
}
