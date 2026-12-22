<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Legal\Profile\Statement;
use App\Models\LegalAccountingEntry;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;
use ZipArchive;

/**
 * A file of accounting entries, read a line at a time and judged a line at a time.
 *
 * Every line is either whole or named with what is wrong with it. Nothing is guessed: a date that
 * could be two days, an amount with a comma that could be a decimal point and an account of no known
 * kind are each sent back to whoever has the file, because every guess would be a figure nobody
 * can trace.
 */
final class EntriesFile
{
    public const FORMATS = ['csv', 'xlsx'];

    public const MOST_LINES = 20000;

    /** Enough for the largest file of that many lines, and too little to fill a disk with. */
    private const MOST_UNPACKED = 100 * 1024 * 1024;

    /** How many lines are named when many are wrong. The count says how many there are in all. */
    private const MOST_NAMED = 100;

    /** column => [whether a line needs it, the names it goes by]. */
    private const COLUMNS = [
        'date' => [true, ['date', 'entry date', 'posting date', 'التاريخ', 'تاريخ القيد']],
        'reference' => [false, ['reference', 'ref', 'journal entry', 'number', 'المرجع', 'رقم القيد']],
        'account_code' => [true, ['account code', 'account', 'code', 'رمز الحساب', 'رقم الحساب']],
        'account_name' => [false, ['account name', 'اسم الحساب']],
        'account_type' => [true, ['account type', 'type', 'نوع الحساب']],
        'description' => [false, ['description', 'label', 'memo', 'البيان', 'الوصف']],
        'debit' => [true, ['debit', 'مدين']],
        'credit' => [true, ['credit', 'دائن']],
        'currency' => [false, ['currency', 'العملة']],
    ];

    /** The words a kind of account goes by, besides its own. */
    private const TYPES = [
        'income' => ['income', 'revenue', 'إيراد', 'إيرادات', 'ايرادات'],
        'expense' => ['expense', 'expenses', 'cost', 'مصروف', 'مصروفات', 'تكلفة'],
        'asset' => ['asset', 'assets', 'أصل', 'أصول', 'اصول'],
        'liability' => ['liability', 'liabilities', 'التزام', 'التزامات', 'خصوم'],
        'equity' => ['equity', 'حقوق الملكية', 'حقوق ملكية'],
    ];

    /** @return list<string> */
    public static function needed(): array
    {
        return array_keys(array_filter(self::COLUMNS, static fn (array $column): bool => $column[0]));
    }

    /** @return list<string> */
    public static function columns(): array
    {
        return array_keys(self::COLUMNS);
    }

    /**
     * @return array{lines: list<array<string, mixed>>, problems: list<array{line: ?int, problem: string}>, refused: int, read: int}
     *                                                                                                                               problem is a code, a colon and the column it is about
     */
    public static function read(string $path, string $format, string $currency): array
    {
        $found = ['lines' => [], 'problems' => [], 'refused' => 0, 'read' => 0];

        if (! in_array($format, self::FORMATS, true) || ($format === 'xlsx' && ! self::unpacksToSomethingSane($path))) {
            return ['problems' => [['line' => null, 'problem' => 'not_a_table:file']]] + $found;
        }

        $reader = $format === 'csv' ? new CsvReader : new XlsxReader;
        $where = null;
        $seen = [];

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $at => $row) {
                    $cells = self::cells($row);

                    if (implode('', $cells) === '') {
                        continue;
                    }

                    if ($where === null) {
                        $where = self::headings($cells);
                        $missing = array_diff(self::needed(), array_keys($where));

                        if ($missing !== []) {
                            $found['problems'] = array_values(array_map(static fn (string $column): array => ['line' => (int) $at, 'problem' => 'no_such_column:'.$column], $missing));

                            return $found;
                        }

                        continue;
                    }

                    if (++$found['read'] > self::MOST_LINES) {
                        return ['lines' => [], 'problems' => [['line' => null, 'problem' => 'too_many:file']], 'refused' => 0, 'read' => $found['read']];
                    }

                    [$line, $problems] = self::line($cells, $where, $currency);

                    if ($problems !== []) {
                        $found['refused']++;
                        $found['problems'] = [...$found['problems'], ...array_map(static fn (string $problem): array => ['line' => (int) $at, 'problem' => $problem], $problems)];

                        continue;
                    }

                    // Two lines that say the same thing in one file are two lines. The second is
                    // told apart by being the second, here and in the next file they come in.
                    $said = implode("\x1f", [$line['entry_date'], $line['reference'] ?? '', $line['account_code'], $line['description'] ?? '', $line['debit'], $line['credit'], $line['currency']]);
                    $seen[$said] = ($seen[$said] ?? 0) + 1;
                    $found['lines'][] = ['line' => (int) $at, ...$line, 'digest' => hash('sha256', $said."\x1f".$seen[$said])];
                }

                // The first sheet with a heading is the ledger. What is on the others is notes.
                if ($where !== null) {
                    break;
                }
            }
        } catch (Throwable) {
            return ['lines' => [], 'problems' => [['line' => null, 'problem' => 'not_a_table:file']], 'refused' => 0, 'read' => 0];
        } finally {
            $reader->close();
        }

        if ($where === null || $found['read'] === 0) {
            $found['problems'][] = ['line' => null, 'problem' => 'nothing_in_it:file'];
        }

        $found['problems'] = array_slice($found['problems'], 0, self::MOST_NAMED);

        return $found;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, int> column => where it is
     */
    private static function headings(array $cells): array
    {
        $where = [];

        foreach ($cells as $at => $cell) {
            // A file saved by a spreadsheet can begin with a mark nobody sees.
            $name = mb_strtolower(trim(str_replace(["\u{FEFF}", '_'], ['', ' '], $cell)));

            foreach (self::COLUMNS as $column => [, $names]) {
                if (in_array($name, $names, true)) {
                    $where[$column] ??= $at;
                }
            }
        }

        return $where;
    }

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $where
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function line(array $cells, array $where, string $currency): array
    {
        $said = static fn (string $column): string => isset($where[$column]) ? trim($cells[$where[$column]] ?? '') : '';
        $problems = [];
        $amounts = [];

        foreach (['debit', 'credit'] as $side) {
            $amounts[$side] = self::amount($said($side));

            if ($amounts[$side] === null) {
                $problems[] = 'not_an_amount:'.$side;
            }
        }

        $type = self::typeOf($said('account_type'));
        $in = strtoupper($said('currency')) ?: $currency;

        foreach ([
            'missing:date' => $said('date') === '',
            'not_a_date:date' => $said('date') !== '' && ! Statement::isDate($said('date')),
            'missing:account_code' => $said('account_code') === '',
            'too_long:account_code' => mb_strlen($said('account_code')) > 64,
            'too_long:reference' => mb_strlen($said('reference')) > 120,
            'missing:account_type' => $said('account_type') === '',
            'not_a_kind_of_account:account_type' => $said('account_type') !== '' && $type === null,
            'not_a_currency:currency' => preg_match('/^[A-Z]{3}$/', $in) !== 1,
        ] as $problem => $is) {
            if ($is) {
                $problems[] = $problem;
            }
        }

        if ($problems === [] && $amounts['debit']->isZero() === $amounts['credit']->isZero()) {
            $problems[] = $amounts['debit']->isZero() ? 'no_amount:debit' : 'on_both_sides:debit';
        }

        if ($problems !== []) {
            return [[], $problems];
        }

        $text = static fn (string $column, int $longest): ?string => $said($column) === '' ? null : mb_substr($said($column), 0, $longest);

        return [[
            'entry_date' => $said('date'),
            'reference' => $text('reference', 120),
            'account_code' => $said('account_code'),
            'account_name' => $text('account_name', 255),
            'account_type' => $type,
            'description' => $text('description', 500),
            'debit' => (string) $amounts['debit'],
            'credit' => (string) $amounts['credit'],
            'currency' => $in,
        ], []];
    }

    /**
     * An amount as written, exactly, or null where it could be read two ways.
     *
     * "1,234.50" and "1234.5" are one amount. "1.234,50" is not read: which mark is the decimal
     * point is something the file does not say.
     */
    private static function amount(string $said): ?BigDecimal
    {
        if ($said === '') {
            return BigDecimal::zero()->toScale(4);
        }

        if (preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $said) === 1) {
            $said = str_replace(',', '', $said);
        }

        if (preg_match('/^\d{1,15}(?:\.\d+)?$/', $said) !== 1) {
            return null;
        }

        try {
            return BigDecimal::of($said)->toScale(4, RoundingMode::Unnecessary);
        } catch (MathException) {
            // More places than any money has. It was worked out and never rounded by its author.
            return null;
        }
    }

    private static function typeOf(string $said): ?string
    {
        $said = mb_strtolower($said);

        foreach (self::TYPES as $type => $words) {
            if (in_array($said, $words, true)) {
                return $type;
            }
        }

        return in_array($said, LegalAccountingEntry::TYPES, true) ? $said : null;
    }

    /** @return list<string> */
    private static function cells(Row $row): array
    {
        return array_values(array_map(static function ($cell): string {
            // A formula is never worked out here: what the spreadsheet last wrote beside it is read.
            $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

            return match (true) {
                $value === null, is_bool($value) => '',
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                is_string($value) => trim($value),
                // Written the shortest way that reads back as the same number, which is the way the
                // file has it.
                default => (string) json_encode($value),
            };
        }, $row->getCells()));
    }

    /** A spreadsheet is a zip, and a small zip can unpack to something enormous. */
    private static function unpacksToSomethingSane(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $size = 0;

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $size += (int) ($zip->statIndex($at)['size'] ?? 0);
        }

        $zip->close();

        return $size <= self::MOST_UNPACKED;
    }
}
