<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use App\Domain\Connect\Files\Bank\Said;
use DateTimeImmutable;
use Generator;

/**
 * SWIFT MT940: the statement of an account, a field at a time, with what stands on the lines after it.
 *
 * A movement has the day of its value, and the day it was booked only where the bank writes it; the year of that one is
 * the year that puts it next to the first. `RC` takes back a credit and so takes money away, `RD` the other way round.
 * An amount has a comma before its decimals and none anywhere else.
 */
final class Mt940 implements ReadsAFile
{
    private const KINDS = [
        'TRF' => 'transfer', 'STO' => 'transfer', 'DDT' => 'transfer', 'DCR' => 'transfer', 'BOE' => 'transfer', 'CLR' => 'transfer', 'SAL' => 'transfer', 'CHG' => 'fee', 'COM' => 'fee', 'BRF' => 'fee',
        'INT' => 'interest', 'DIV' => 'interest', 'FEX' => 'exchange', 'CSH' => 'cash', 'CDT' => 'cash', 'TAX' => 'tax', 'VAT' => 'tax', 'CRD' => 'card', 'POS' => 'card', 'CHK' => 'other', 'ECK' => 'other', 'TCK' => 'other',
        'MSC' => 'unknown', 'RTI' => 'unknown',
    ];

    /** @return Generator<int, array<string, mixed>> */
    public function rows(string $path): Generator
    {
        $ceiling = new Ceiling;
        $account = null;
        $entry = null;
        $hasEnded = true;

        foreach ($this->fields($path) as $line => [$tag, $said]) {
            // What stands behind a movement belongs to it, and only the next field says that it is over.
            if ($entry !== null && $tag !== '86') {
                yield $entry[0] => $this->entry($entry[1], $entry[2], $account['currency']);
                $entry = null;
            }

            switch ($tag) {
                case '20':
                    if (! $hasEnded) {
                        throw new FileRefused(FileRefused::CUT_OFF, $line);
                    }

                    $account = ['what' => Said::ACCOUNT, 'number' => null, 'is_card' => false, 'currency' => null, 'statement' => null, 'from' => null, 'to' => null, 'made_at' => null, 'is_whole' => true];
                    $hasEnded = false;

                    break;

                case '25':
                case '25P':
                    $account['number'] = trim(strtok($said, "\n") ?: '') ?: null;

                    break;

                case '28':
                case '28C':
                    $account['statement'] = trim($said) ?: null;

                    break;

                case '60F':
                case '60M':
                    $balance = $this->balance($said, 'opening', 'booked');

                    if ($balance['what'] === Said::REFUSED) {
                        throw new FileRefused(FileRefused::BROKEN, $line);
                    }

                    // The balance before is that of the day before, and the first day is told by the movements.
                    yield $line => $account = [...$account ?? throw new FileRefused(FileRefused::BROKEN, $line), 'currency' => $balance['currency']];
                    yield $line => $balance;

                    break;

                case '61':
                    if (($account['currency'] ?? null) === null) {
                        throw new FileRefused(FileRefused::BROKEN, $line);
                    }

                    $ceiling->row($line);
                    $entry = [$line, $said, null];

                    break;

                case '86':
                    if ($entry !== null) {
                        yield $entry[0] => $this->entry($entry[1], $said, $account['currency']);
                        $entry = null;
                    }

                    break;

                case '62F':
                case '62M':
                    $hasEnded = true;

                    // `M` says that the next sheet goes on with it.
                    yield $line => [...$this->balance($said, 'closing', 'booked'), 'goes_on' => $tag === '62M'];

                    break;

                case '64':
                    yield $line => $this->balance($said, 'closing', 'available');

                    break;
            }
        }

        // The balance at the end is asked for by the format. Without it, it is not known what is missing.
        if ($entry !== null || ! $hasEnded) {
            throw new FileRefused(FileRefused::CUT_OFF, $entry[0] ?? null);
        }
    }

    /** @return Generator<int, array{string, string}> each field with what stands on its lines */
    private function fields(string $path): Generator
    {
        $file = fopen($path, 'rb');
        $field = null;
        $hasBegun = false;

        try {
            for ($line = 1; ($read = fgets($file, Ceiling::LONGEST_CELL)) !== false; $line++) {
                $read = rtrim($read, "\r\n");

                // The envelope of a message. Its text begins behind `{4:` and ends with a dash.
                $read = (string) preg_replace('/^(?:\{[1235]:(?:[^{}]|\{[^{}]*\})*\})*\{4:\s*/', '', $read);

                if (preg_match('/^-\}?(?:\{5:.*\})?\s*$/', $read) === 1 || preg_match('/^\{[1235]:/', $read) === 1) {
                    $read = null;
                }

                if ($read !== null && preg_match('/^:(\d{2}[A-Z]?):(.*)$/s', $read, $begins) === 1) {
                    if ($field !== null) {
                        yield $field[0] => [$field[1], $field[2]];
                    }

                    $field = [$line, $begins[1], $begins[2]];
                    $hasBegun = true;
                } elseif ($read === null) {
                    if ($field !== null) {
                        yield $field[0] => [$field[1], $field[2]];
                    }

                    $field = null;
                } elseif ($field !== null && $read !== '') {
                    $field[2] .= "\n".$read;

                    if (strlen($field[2]) > Ceiling::LONGEST_CELL) {
                        throw new FileRefused(FileRefused::CELL_TOO_LONG, $line);
                    }
                } elseif ($hasBegun && trim($read) !== '') {
                    throw new FileRefused(FileRefused::BROKEN, $line);
                }
            }

            if ($field !== null) {
                yield $field[0] => [$field[1], $field[2]];
            }
        } finally {
            fclose($file);
        }
    }

    /** @return array<string, mixed> */
    private function balance(string $said, string $when, string $kind): array
    {
        if (preg_match('/^([CD])(\d{6})([A-Z]{3})(\d{1,15},\d{0,6})$/D', trim($said), $told) !== 1) {
            return Said::refused('amount', 'not_an_amount');
        }

        $on = $this->day($told[2]);
        $amount = Said::amount($told[4], ',');

        return $on === null || $amount === null ? Said::refused('on', 'not_a_day') : [
            'what' => Said::BALANCE, 'when' => $when, 'kind' => $kind, 'amount' => $told[1] === 'D' ? Said::minus($amount) : $amount, 'currency' => $told[3], 'on' => $on, 'at' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function entry(string $said, ?string $about, string $currency): array
    {
        [$first, $second] = [...explode("\n", $said, 2), ''];

        // Day of value, day of booking, mark, letter of the money, amount, kind, reference of the owner, reference of the bank.
        if (preg_match('/^(\d{6})(\d{4})?(RC|RD|EC|ED|C|D)([A-Z])?(\d{1,15}(?:,\d{0,6})?)([SNF])([A-Z0-9]{3})(.*)$/D', rtrim($first), $told) !== 1) {
            return Said::refused('entry', 'not_an_entry');
        }

        $value = $this->day($told[1]);
        $booked = $value === null || $told[2] === '' ? $value : $this->dayNextTo($value, $told[2]);
        $amount = str_contains($told[5], ',') ? Said::amount($told[5], ',') : null;

        if ($booked === null || $amount === null) {
            return $booked === null ? Said::refused('booked_on', 'not_a_day') : Said::refused('amount', 'not_an_amount');
        }

        [$theirs, $bank] = [...explode('//', $told[8], 2), ''];
        ['about' => $told86, 'side' => $side, 'reference' => $named] = $this->details((string) $about);

        return [
            'what' => Said::ENTRY,
            // `EC` and `ED` are expected and not there yet.
            'state' => $told[3][0] === 'E' ? 'pending' : 'booked', 'booked_on' => $booked, 'value_on' => $value,
            'amount' => in_array($told[3], ['D', 'RC', 'ED'], true) ? Said::minus($amount) : $amount, 'currency' => $currency,
            'kind' => self::KINDS[$told[7]] ?? ($told[6] === 'S' ? 'transfer' : 'unknown'),
            'number' => Said::reference($bank), 'reference' => $named ?? Said::reference($theirs), 'about' => Said::about([$second, $told86]), 'other_side' => $side,
            'fee' => null, 'original_amount' => null, 'original_currency' => null, 'rate' => null,
            'is_reversal' => $told[3][0] === 'R', 'instead_of' => null, 'takes_back' => false, 'parts' => [], 'parts_fit' => null,
        ];
    }

    /**
     * What a bank writes about a movement: free lines, lines cut into numbered parts (`?20…`), or words between bars (`/REMI/…`).
     *
     * @return array{about: ?string, side: ?string, reference: ?string}
     */
    private function details(string $said): array
    {
        $whole = str_replace("\n", '', $said);

        if (preg_match('/^\d{3}\?|^\?\d{2}/', $whole) === 1) {
            preg_match_all('/\?(\d{2})([^?]*)/', $whole, $parts, PREG_SET_ORDER);
            $words = $side = [];

            foreach ($parts as [, $number, $text]) {
                match (true) {
                    $number === '31', $number === '32', $number === '33' => $side[$number] = $text,
                    $number === '00', $number >= '20' && $number <= '29', $number >= '60' && $number <= '63' => $words[] = $text,
                    default => null,
                };
            }

            $text = implode('', $words);

            return [
                'about' => Said::about([$text, trim(($side['32'] ?? '').($side['33'] ?? ''))]), 'side' => ($side['31'] ?? '') ?: (trim(($side['32'] ?? '').($side['33'] ?? '')) ?: null),
                'reference' => preg_match('/EREF\+(.+?)(?:(?:KREF|MREF|CRED|DEBT|SVWZ|ABWA|IBAN|BIC)\+|$)/', $text, $named) === 1 ? Said::reference($named[1]) : null,
            ];
        }

        return [
            'about' => Said::about([str_replace("\n", ' ', $said)]),
            'side' => preg_match('#/(?:IBAN|ACCW|NAME)/([^/]+)#', $whole, $named) === 1 ? trim($named[1]) : null,
            'reference' => preg_match('#/EREF/([^/]+)#', $whole, $named) === 1 ? Said::reference($named[1]) : null,
        ];
    }

    private function day(string $digits): ?string
    {
        // Two digits of a year. No statement of these is older than the format.
        return Said::day(((int) substr($digits, 0, 2) >= 80 ? '19' : '20').$digits);
    }

    /** A month and a day, in the year that puts it next to the other one: a value of 2 January is booked on 30 December of the year before. */
    private function dayNextTo(string $day, string $monthAndDay): ?string
    {
        $near = null;

        foreach ([0, -1, 1] as $years) {
            $tried = Said::day(((int) substr($day, 0, 4) + $years).$monthAndDay);

            if ($tried !== null) {
                $apart = (int) (new DateTimeImmutable($day))->diff(new DateTimeImmutable($tried))->days;
                $near = $near === null || $apart < $near[0] ? [$apart, $tried] : $near;
            }
        }

        return $near[1] ?? null;
    }
}
