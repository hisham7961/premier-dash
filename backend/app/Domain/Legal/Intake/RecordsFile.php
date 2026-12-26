<?php

declare(strict_types=1);

namespace App\Domain\Legal\Intake;

use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\Tables\NotATable;
use App\Domain\Support\Tables\TableFile;
use App\Models\CountryPack;
use App\Models\LegalObligationEvidence;
use Brick\Math\BigDecimal;

/**
 * A file of facts about a company, of the duties it keeps a list of, or of the proof that they were
 * met, read a row at a time.
 *
 * Every row comes back with what it says and with everything about it that could not be read. What
 * could be read two ways is not read: a share written as 0.4 is four tenths of one per cent to one
 * person and forty per cent to a spreadsheet, and only whoever has the file knows which.
 *
 * Whether a row may be recorded is not asked here. {@see RecordsImport} asks the same registers a
 * person writes to.
 */
final class RecordsFile
{
    public const FACTS = 'facts';

    public const EVIDENCE = 'evidence';

    /** A list of duties the company keeps for itself. */
    public const DUTIES = 'duties';

    public const HOLDS = [self::FACTS, self::EVIDENCE, self::DUTIES];

    /** Each row goes through the registers one at a time, as if a person had typed it. */
    public const MOST_ROWS = 500;

    /** What somebody says of a column that has nothing to do with the records. */
    public const LEFT_OUT = 'left_out';

    /** An official text is evidence by its version in the library, which a file has no way to name. */
    public const PROOFS = [
        LegalObligationEvidence::FILING_RECEIPT, LegalObligationEvidence::DOCUMENT, LegalObligationEvidence::TRANSACTION,
        LegalObligationEvidence::ATTESTATION, LegalObligationEvidence::EXTERNAL_REFERENCE,
    ];

    /** column => whether every row needs it. Facts have, besides these, what their kind records. */
    private const COLUMNS = [
        self::FACTS => ['fact' => true, 'effective_from' => true, 'effective_to' => false, 'source_note' => false, 'paper' => false, 'company' => false],
        self::EVIDENCE => [
            'duty' => true, 'due' => false, 'proof' => true, 'reference' => true, 'shows' => false, 'occurred_on' => false, 'valid_until' => false,
            'description' => false, 'paper' => false, 'company' => false,
        ],
        self::DUTIES => [
            'duty' => true, 'duty_ar' => false, 'basis' => true, 'place' => false, 'subject' => false, 'period' => false, 'due' => false,
            'paper' => false, 'company' => false,
        ],
    ];

    private const LONGEST = ['reference' => 255, 'description' => 5000, 'source_note' => 2000];

    private const YES = ['yes', 'true', '1', 'y', 'نعم'];

    private const NO = ['no', 'false', '0', 'n', 'لا'];

    /** Digits and marks an Arabic keyboard writes, as the ones every figure here is kept in. */
    private const WESTERN = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '٪' => '%', '٫' => '.', '٬' => ',',
    ];

    /** @return array<string, bool> column => whether every row needs it */
    public static function columns(string $holds): array
    {
        return self::COLUMNS[$holds];
    }

    /**
     * What the file says. A problem in it is a code, a colon and the column it is about.
     *
     * Where a heading does not tell what a column is, `columns` asks: by the letter a spreadsheet
     * writes above it, with what was `$told` of it. That is the heading it should have had, or
     * {@see LEFT_OUT}.
     *
     * @param  array<string, string>  $told  the letter of a column => what somebody said of it
     * @return array{
     *     rows: list<array{line: int, said: array<string, mixed>, problems: list<string>}>,
     *     problems: list<array{line: ?int, problem: string}>,
     *     columns: list<array{letter: string, heading: string, read_as: ?string}>,
     * }
     */
    public static function read(string $path, string $format, string $holds, array $told = []): array
    {
        $found = ['rows' => [], 'problems' => []];
        [$columns, $named, $asked] = [null, [], []];
        $sheetRead = null;

        try {
            foreach (TableFile::rows($path, $format) as ['sheet' => $sheet, 'line' => $line, 'cells' => $cells]) {
                if ($sheetRead !== null && $sheet !== $sheetRead) {
                    break;
                }

                if ($columns === null) {
                    [$sheetRead, $named] = [$sheet, $cells];
                    [$columns, $problems, $asked] = self::headings($cells, $holds, $told);

                    if ($problems !== []) {
                        return [
                            'rows' => [],
                            'problems' => array_map(static fn (string $problem): array => ['line' => $line, 'problem' => $problem], $problems),
                            'columns' => self::asked($asked, $named),
                        ];
                    }

                    continue;
                }

                if (count($found['rows']) === self::MOST_ROWS) {
                    return ['rows' => [], 'problems' => [['line' => null, 'problem' => 'too_many:file']], 'columns' => []];
                }

                $found['rows'][] = ['line' => $line, ...self::row($cells, $columns, $holds)];
            }
        } catch (NotATable $file) {
            return ['rows' => [], 'problems' => [['line' => null, 'problem' => $file->problem]], 'columns' => []];
        }

        if ($found['rows'] === []) {
            $found['problems'][] = ['line' => null, 'problem' => 'nothing_in_it:file'];
        }

        // A column without a heading is one only where something stands in it.
        foreach (array_merge([], ...array_column($found['rows'], 'problems')) as $problem) {
            if (str_starts_with($problem, 'no_heading:')) {
                $asked[self::placeOf(substr($problem, strlen('no_heading:')))] = null;
            }
        }

        return [...$found, 'columns' => self::asked($asked, $named)];
    }

    /**
     * What each column is, what is wrong with the line that names them, and what was said of those
     * whose heading does not settle it, by where each stands.
     *
     * A column nobody here knows is told and not passed over. What stands under it would otherwise
     * be left out with nobody noticing. What somebody said of a column counts, and not its heading.
     *
     * @param  list<string>  $written
     * @param  array<string, string>  $told
     * @return array{0: array{fixed: array<string, int>, fields: array<int, string>, names: array<int, string>}, 1: list<string>, 2: array<int, ?string>}
     */
    private static function headings(array $written, string $holds, array $told): array
    {
        [$cells, $names, $asked] = [$written, $written, []];

        foreach ($told as $letter => $said) {
            $at = self::placeOf($letter);
            $cells[$at] = $said === self::LEFT_OUT ? '' : $said;
            $names[$at] = ($written[$at] ?? '') === '' ? $letter : $written[$at];
            $asked[$at] = $said;
        }

        ksort($cells);
        $fixed = TableFile::headings($cells, self::names($holds));
        $fields = $holds === self::FACTS ? self::fieldNames() : [];
        $known = array_unique(array_merge([], ...array_map(static fn (array $of): array => array_merge([], ...array_values($of)), array_values($fields))));
        $isFixed = array_flip($fixed);
        [$others, $seen, $problems] = [[], [], []];

        foreach ($cells as $at => $cell) {
            $said = TableFile::plain($cell);

            if ($said === '' || isset($isFixed[$at])) {
                continue;
            }

            $problem = match (true) {
                isset($seen[$said]) || self::isFixed($said, $holds) => 'twice',
                in_array($said, $known, true) => null,
                default => 'no_such_heading',
            };

            if ($problem === null) {
                $others[$at] = $said;
            } else {
                $problems[] = $problem.':'.$names[$at];
                $asked[$at] ??= null;
            }

            $seen[$said] = true;
        }

        foreach (array_keys(array_filter(self::COLUMNS[$holds])) as $needed) {
            if (! isset($fixed[$needed])) {
                $problems[] = 'no_such_column:'.$needed;
            }
        }

        return [['fixed' => $fixed, 'fields' => $others, 'names' => $names], $problems, $asked];
    }

    /**
     * The columns to ask about, in the order they stand.
     *
     * @param  array<int, ?string>  $asked
     * @param  list<string>  $written
     * @return list<array{letter: string, heading: string, read_as: ?string}>
     */
    private static function asked(array $asked, array $written): array
    {
        ksort($asked);

        return array_map(
            static fn (int $at, ?string $said): array => ['letter' => self::letterOf($at), 'heading' => $written[$at] ?? '', 'read_as' => $said],
            array_keys($asked), array_values($asked),
        );
    }

    private static function isFixed(string $said, string $holds): bool
    {
        return in_array($said, array_map(TableFile::plain(...), array_merge([], ...array_values(self::names($holds)))), true);
    }

    /**
     * @param  list<string>  $cells
     * @param  array{fixed: array<string, int>, fields: array<int, string>, names: array<int, string>}  $columns
     * @return array{said: array<string, mixed>, problems: list<string>}
     */
    private static function row(array $cells, array $columns, string $holds): array
    {
        $said = array_map(static fn (int $at): string => $cells[$at] ?? '', $columns['fixed']) + array_fill_keys(array_keys(self::COLUMNS[$holds]), '');
        $problems = [];

        foreach ($cells as $at => $cell) {
            if ($cell !== '' && trim($columns['names'][$at] ?? '') === '') {
                $problems[] = 'no_heading:'.self::letterOf($at);
            }
        }

        foreach (array_keys(array_filter(self::COLUMNS[$holds])) as $needed) {
            if ($said[$needed] === '') {
                $problems[] = 'missing:'.$needed;
            }
        }

        foreach (self::LONGEST as $column => $longest) {
            if (mb_strlen($said[$column] ?? '') > $longest) {
                $problems[] = 'too_long:'.$column;
            }
        }

        foreach (['effective_from', 'effective_to', 'occurred_on', 'valid_until', 'due'] as $column) {
            if (($said[$column] ?? '') === '') {
                continue;
            }

            $said[$column] = strtr($said[$column], self::WESTERN);

            if (! Statement::isDate($said[$column])) {
                $problems[] = 'not_a_date:'.$column;
            }
        }

        if ($said['paper'] !== '') {
            $number = ltrim(strtr($said['paper'], self::WESTERN), '#');
            $said['paper'] = $number;

            if (preg_match('/^\d{1,15}$/D', $number) !== 1) {
                $problems[] = 'not_a_number_of_a_paper:paper';
            }
        }

        [$more, $wrong] = match ($holds) {
            self::FACTS => self::fact($said['fact'], $cells, $columns),
            self::EVIDENCE => self::proof($said),
            self::DUTIES => self::listed($said),
        };

        return ['said' => [...$said, ...$more], 'problems' => [...$problems, ...$wrong]];
    }

    /**
     * Which kind of fact a row is, and the value it gives, in the types its kind records.
     *
     * @param  list<string>  $cells
     * @param  array{fixed: array<string, int>, fields: array<int, string>, names: array<int, string>}  $columns
     * @return array{0: array{key: ?string, value: array<string, mixed>}, 1: list<string>}
     */
    private static function fact(string $kind, array $cells, array $columns): array
    {
        $key = self::keyOf($kind, self::kindNames());

        if ($key === null) {
            return [['key' => null, 'value' => []], $kind === '' ? [] : ['no_such_kind:fact']];
        }

        [$value, $problems] = [[], []];
        $names = self::fieldNames()[$key];

        foreach ($columns['fields'] as $at => $heading) {
            $given = $cells[$at] ?? '';

            if ($given === '') {
                continue;
            }

            $field = self::keyOf($heading, $names);

            if ($field === null) {
                $problems[] = 'not_of_this_kind:'.$columns['names'][$at];

                continue;
            }

            [$value[$field], $problem] = self::typed(FactField::typeOf($key, $field), $given, FactField::choicesFor($key, $field));

            if ($problem !== null) {
                $problems[] = $problem.':'.$field;
            }
        }

        return [['key' => $key, 'value' => $value], $problems];
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array{0: array{proof: string, shows: string}, 1: list<string>}
     */
    private static function proof(array $said): array
    {
        $kind = self::keyOf($said['proof'], self::called('proofs', self::PROOFS));
        $shows = $said['shows'] === '' ? LegalObligationEvidence::FULFILMENT : self::keyOf($said['shows'], self::called('shows', LegalObligationEvidence::SHOWS));

        return [['proof' => (string) $kind, 'shows' => (string) $shows], array_values(array_filter([
            $kind === null && $said['proof'] !== '' ? 'not_on_the_list:proof' : null,
            $shows === null ? 'not_on_the_list:shows' : null,
            Statement::isDate($said['occurred_on']) && Statement::isDate($said['valid_until']) && $said['valid_until'] < $said['occurred_on'] ? 'out_of_order:valid_until' : null,
        ]))];
    }

    /**
     * Whether the subject is one the rules here are kept under, and its period as this platform writes one.
     *
     * @param  array<string, mixed>  $said
     * @return array{0: array{topic: string, period: string}, 1: list<string>}
     */
    private static function listed(array $said): array
    {
        $topic = self::keyOf($said['subject'], array_map(
            static fn (string $key): array => array_map(TableFile::plain(...), [$key, ...array_values(RuleCitation::topics()[$key])]),
            array_combine(CountryPack::TOPICS, CountryPack::TOPICS),
        ));

        return [
            ['topic' => (string) $topic, 'period' => mb_strtoupper(strtr($said['period'], self::WESTERN))],
            $topic === null && $said['subject'] !== '' ? ['not_on_the_list:subject'] : [],
        ];
    }

    /**
     * What a cell says, in the type its field records, or as it stands where it cannot be read, so
     * that the register says what is wrong with it.
     *
     * @param  list<string>  $choices
     * @return array{0: mixed, 1: ?string}
     */
    private static function typed(string $type, string $said, array $choices): array
    {
        return match ($type) {
            FactField::PERCENTAGE => self::percentage($said),
            FactField::AMOUNT, FactField::WHOLE, FactField::MONTH, FactField::DAY,
            FactField::ENTITY, FactField::USER, FactField::RULE_VERSION => [self::figure($said), null],
            FactField::DATE => [strtr($said, self::WESTERN), null],
            FactField::YES_NO => [match (true) {
                in_array(TableFile::plain($said), self::YES, true) => true,
                in_array(TableFile::plain($said), self::NO, true) => false,
                default => $said,
            }, null],
            FactField::COUNTRY, FactField::CURRENCY, FactField::LAST_FOUR, FactField::JURISDICTION => [mb_strtoupper(strtr($said, self::WESTERN)), null],
            FactField::CHOICE => [self::keyOf($said, self::inBoth('legal_entities.choices.', $choices)) ?? $said, null],
            default => [$said, null],
        };
    }

    /**
     * A share of a hundred.
     *
     * A cell formatted as a percentage holds 0.4 for forty per cent, and the file does not say that
     * it was formatted. So one per cent and less is read only where the sign was written.
     *
     * @return array{0: string, 1: ?string}
     */
    private static function percentage(string $said): array
    {
        $figure = self::figure(rtrim(rtrim(strtr($said, self::WESTERN)), '%'));
        $share = FactField::decimal($figure);
        $hasTheSign = str_contains(strtr($said, self::WESTERN), '%');

        return [$figure, ! $hasTheSign && $share instanceof BigDecimal && $share->isPositive() && $share->isLessThanOrEqualTo(1) ? 'could_be_two_shares' : null];
    }

    /** "1,234.50" and "1234.5" are one figure. "1.234,50" is left as it is, and is refused as none. */
    private static function figure(string $said): string
    {
        $said = trim(strtr($said, self::WESTERN));

        return preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $said) === 1 ? str_replace(',', '', $said) : $said;
    }

    /** @param  array<string, list<string>>  $names */
    private static function keyOf(string $said, array $names): ?string
    {
        $said = TableFile::plain($said);

        foreach ($names as $key => $called) {
            if ($said !== '' && in_array($said, $called, true)) {
                return (string) $key;
            }
        }

        return null;
    }

    /** @return array<string, list<string>> column => its names in both languages, and its key */
    private static function names(string $holds): array
    {
        return self::inBoth("legal_intake.columns.{$holds}.", array_keys(self::COLUMNS[$holds]));
    }

    /** @return array<string, list<string>> */
    private static function kindNames(): array
    {
        return self::inBoth('legal_entities.asked.', LegalFactKey::all());
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, list<string>>
     */
    private static function called(string $group, array $keys): array
    {
        return self::inBoth("legal_intake.{$group}.", $keys);
    }

    /**
     * What the fields of each kind of fact go by.
     *
     * @return array<string, array<string, list<string>>> kind => [field => names]
     */
    private static function fieldNames(): array
    {
        static $names = null;

        return $names ??= array_map(static fn (string $key): array => self::fieldsOf($key), array_combine(LegalFactKey::all(), LegalFactKey::all()));
    }

    /** @return array<string, list<string>> */
    private static function fieldsOf(string $key): array
    {
        [, $required, $optional] = LegalFactKey::catalogue()[$key];
        $names = self::inBoth('legal_entities.fields.', [...$required, ...$optional]);

        foreach ($names as $field => $called) {
            // An identifier is a person's number, and an account's where the row is an account.
            if (trans()->has("legal_entities.fields_of.{$key}.{$field}")) {
                $names[$field] = [...$called, ...self::inBoth("legal_entities.fields_of.{$key}.", [$field])[$field]];
            }
        }

        return $names;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, list<string>>
     */
    private static function inBoth(string $group, array $keys): array
    {
        $names = [];

        foreach ($keys as $key) {
            $names[$key] = array_values(array_unique(array_map(TableFile::plain(...), [
                $key, (string) __($group.$key, locale: 'en'), (string) __($group.$key, locale: 'ar'),
            ])));
        }

        return $names;
    }

    /** The letter a spreadsheet writes above a column. */
    private static function letterOf(int $at): string
    {
        $letters = '';

        for ($left = $at + 1; $left > 0; $left = intdiv($left - 1, 26)) {
            $letters = chr(65 + ($left - 1) % 26).$letters;
        }

        return $letters;
    }

    /** Where the column with these letters stands, the first being 0. */
    private static function placeOf(string $letters): int
    {
        return array_reduce(str_split($letters), static fn (int $before, string $letter): int => $before * 26 + ord($letter) - 64, 0) - 1;
    }
}
