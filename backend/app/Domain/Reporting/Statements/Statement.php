<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use Brick\Math\BigDecimal;

/**
 * One company's statement for one span, in the currency its books are kept in.
 *
 * There is no statement of two companies. Two sets of books are two statements, one after the
 * other, and nothing here can add them.
 *
 * A statement that cannot be drawn has no lines and says why. Printing the part that could be read
 * would look like the whole.
 */
final readonly class Statement
{
    /**
     * @param  int|string  $companyId  the company's, or the name of a legal entity's own books where no company keeps them
     * @param  list<StatementLine>  $lines
     * @param  list<string>  $columns  the money columns its lines carry
     * @param  array{reason: string, en: string, ar: string}|null  $withheldBecause
     */
    public function __construct(
        public string $kind,
        public int|string $companyId,
        public string $company,
        public ?string $currency,
        public string $from,
        public string $to,
        public array $columns,
        public array $lines,
        public ?array $withheldBecause = null,
    ) {}

    public function isDrawn(): bool
    {
        return $this->withheldBecause === null;
    }

    public function line(string $key): ?StatementLine
    {
        foreach ($this->lines as $line) {
            if ($line->key === $key) {
                return $line;
            }
        }

        return null;
    }

    public function amount(string $key, string $column = 'amount'): ?BigDecimal
    {
        return $this->line($key)?->amount($column);
    }

    /**
     * The statement as rows of a report.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        if ($this->withheldBecause !== null) {
            return [[
                'id' => $this->kind.':'.$this->companyId.':none',
                'company' => $this->company,
                'level' => StatementLine::HEADING,
                'account' => null,
                'line' => 'Not available for this period',
                'line_ar' => 'غير متاحة لهذه الفترة',
                ...array_fill_keys($this->columns, null),
                'currency' => $this->currency,
                'note' => $this->withheldBecause['en'],
                'note_ar' => $this->withheldBecause['ar'],
            ]];
        }

        $rows = [];

        foreach ($this->lines as $line) {
            $amounts = [];

            foreach ($this->columns as $column) {
                $amount = $line->amount($column);
                $amounts[$column] = $amount === null ? null : (string) $amount;
            }

            $rows[] = [
                'id' => $this->kind.':'.$this->companyId.':'.$line->key,
                'company' => $this->company,
                'level' => $line->level,
                'account' => $line->account,
                'line' => $line->label,
                'line_ar' => $line->labelAr,
                ...$amounts,
                'currency' => $line->amounts === [] ? null : $this->currency,
                'note' => $line->note,
                'note_ar' => $line->noteAr,
            ];
        }

        return $rows;
    }
}
