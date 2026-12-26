<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use App\Domain\Connect\Files\Bank\Said;
use Generator;

/**
 * OFX as banks hand it out, in both of its spellings: the first, where a value has no closing tag, and the second,
 * which is XML. Both are read as tags and values and nothing else; a document that brings definitions is refused.
 *
 * A day is taken as the bank writes it, whatever zone stands beside it. The first movement that replaces another one
 * names it, and so does one that only says that another never was.
 */
final class Ofx implements ReadsAFile
{
    /** What a bank calls a movement, in our words. */
    private const KINDS = [
        'INT' => 'interest', 'DIV' => 'interest', 'FEE' => 'fee', 'SRVCHG' => 'fee', 'ATM' => 'cash', 'CASH' => 'cash', 'POS' => 'card', 'XFER' => 'transfer',
        'DIRECTDEP' => 'transfer', 'DIRECTDEBIT' => 'transfer', 'REPEATPMT' => 'transfer', 'PAYMENT' => 'transfer',
    ];

    /** What holds values and is read as one thing. */
    private const WHOLE = ['STMTTRN', 'STMTTRNP', 'LEDGERBAL', 'AVAILBAL', 'BANKACCTFROM', 'CCACCTFROM', 'STATUS'];

    /** @return Generator<int, array<string, mixed>> */
    public function rows(string $path): Generator
    {
        $text = (string) file_get_contents($path);
        $begins = stripos($text, '<OFX>');

        if ($begins === false) {
            throw new FileRefused(FileRefused::CUT_OFF);
        }

        if (str_contains(substr($text, 0, $begins), '<!')) {
            throw new FileRefused(FileRefused::ENTITIES);
        }

        $ceiling = new Ceiling;
        $account = $this->nobody();
        $isTold = false;
        $open = [];
        $one = null;
        $line = 1 + substr_count($text, "\n", 0, $begins);
        $last = $begins;

        foreach ($this->tags($text, $begins) as $at => [$name, $isClosing, $value]) {
            $line += substr_count($text, "\n", $last, $at - $last);
            $last = $at;

            if ($isClosing) {
                // A value may be closed or not. What holds others is, and in its turn.
                if (end($open) !== $name) {
                    if (in_array($name, $open, true)) {
                        throw new FileRefused(FileRefused::BROKEN, $line);
                    }

                    continue;
                }

                array_pop($open);

                if ($one !== null && $one[0] === $name) {
                    [$kind, $values, $began] = $one;
                    $one = null;

                    if ($kind === 'BANKACCTFROM' || $kind === 'CCACCTFROM') {
                        $account['number'] = trim(($values['BANKID'] ?? '').' '.($values['ACCTID'] ?? '')) ?: null;
                        $account['is_card'] = $kind === 'CCACCTFROM';
                    } elseif ($kind === 'STATUS') {
                        if (strtoupper($values['SEVERITY'] ?? '') === 'ERROR') {
                            throw new FileRefused(FileRefused::ERROR_INSIDE, $began);
                        }
                    } else {
                        if (! $isTold) {
                            yield $began => $account;
                            $isTold = true;
                        }

                        $ceiling->row($began);

                        yield $began => in_array($kind, ['LEDGERBAL', 'AVAILBAL'], true) ? $this->balance($kind, $values, $account['currency']) : $this->entry($values, $account['currency'], $kind === 'STMTTRNP');
                    }
                }

                if (in_array($name, ['STMTRS', 'CCSTMTRS'], true)) {
                    if (! $isTold) {
                        yield $line => $account;
                    }

                    [$account, $isTold] = [['made_at' => $account['made_at']] + $this->nobody(), false];
                }

                continue;
            }

            if ($value === null) {
                $open[] = $name;

                if (count($open) > Ceiling::DEEPEST) {
                    throw new FileRefused(FileRefused::TOO_DEEP, $line);
                }

                if ($one === null && in_array($name, self::WHOLE, true)) {
                    $one = [$name, [], $line];
                }

                continue;
            }

            if ($one !== null) {
                // The first of a name is that of the thing itself, and a later one of something inside it.
                $one[1][$name] ??= $value;
                // Under `CURRENCY` the amount is in it, under `ORIGCURRENCY` it was changed out of it.
                $name === 'CURSYM' && $one[1]['CURSYM IN'] ??= (string) end($open);

                continue;
            }

            match ($name) {
                'CURDEF' => $account['currency'] = strtoupper($value),
                'DTSTART' => $account['from'] = Said::day($value),
                'DTEND' => $account['to'] = Said::day($value),
                'DTSERVER' => $account['made_at'] = $this->moment($value),
                default => null,
            };
        }

        if ($open !== [] || stripos($text, '</OFX>', $begins) === false) {
            throw new FileRefused(FileRefused::CUT_OFF, $line);
        }
    }

    /** @return array<string, mixed> */
    private function nobody(): array
    {
        return ['what' => Said::ACCOUNT, 'number' => null, 'is_card' => false, 'currency' => null, 'statement' => null, 'from' => null, 'to' => null, 'made_at' => null, 'is_whole' => true];
    }

    /**
     * Each tag with whether it closes and what stands behind it, null where nothing does and something opens inside.
     *
     * @return Generator<int, array{string, bool, ?string}> by where it stands
     */
    private function tags(string $text, int $at): Generator
    {
        while (($begin = strpos($text, '<', $at)) !== false) {
            $end = strpos($text, '>', $begin);

            if ($end === false || $end - $begin > 200) {
                throw new FileRefused($end === false ? FileRefused::CUT_OFF : FileRefused::BROKEN);
            }

            $tag = substr($text, $begin + 1, $end - $begin - 1);

            if (str_starts_with($tag, '!') || str_starts_with($tag, '?')) {
                throw new FileRefused(FileRefused::ENTITIES);
            }

            if (preg_match('#^(/?)([A-Za-z0-9.]{1,40})(\s*/)?$#', trim($tag), $said) !== 1) {
                throw new FileRefused(FileRefused::BROKEN);
            }

            $next = strpos($text, '<', $end);
            $value = trim(substr($text, $end + 1, ($next === false ? strlen($text) : $next) - $end - 1));

            if (strlen($value) > Ceiling::LONGEST_CELL) {
                throw new FileRefused(FileRefused::CELL_TOO_LONG);
            }

            $name = strtoupper($said[2]);
            $isClosing = $said[1] === '/';
            $at = $end + 1;

            // One that closes at once, or whose closing tag follows, has an empty value and opens nothing.
            $isEmpty = isset($said[3]) || ($value === '' && $next !== false && strcasecmp(substr($text, $next, strlen($name) + 3), "</{$name}>") === 0);

            yield $begin => [$name, $isClosing, $isClosing || ($value === '' && ! $isEmpty) ? null : $this->plain($value)];

            if ($isEmpty && ! isset($said[3])) {
                $at = $next + strlen($name) + 3;
            }
        }
    }

    /** The five replacements every such file may use, and no other. */
    private function plain(string $value): string
    {
        return str_contains($value, '&') ? trim(html_entity_decode((string) preg_replace('/&(?!(?:amp|lt|gt|quot|apos|nbsp|#\d{1,7}|#x[0-9a-f]{1,6});)/i', '&amp;', $value), ENT_QUOTES | ENT_XML1 | ENT_HTML5, 'UTF-8')) : $value;
    }

    /** @param  array<string, string>  $values */
    private function balance(string $kind, array $values, ?string $currency): array
    {
        $amount = Said::amount($values['BALAMT'] ?? '', '.,');
        $on = Said::day($values['DTASOF'] ?? '');

        return match (true) {
            $amount === null => Said::refused('amount', 'not_an_amount'),
            $on === null => Said::refused('on', 'not_a_day'),
            default => ['what' => Said::BALANCE, 'when' => 'closing', 'kind' => $kind === 'AVAILBAL' ? 'available' : 'booked', 'amount' => $amount, 'currency' => $currency, 'on' => $on, 'at' => $this->moment($values['DTASOF'])],
        };
    }

    /** @param  array<string, string>  $values */
    private function entry(array $values, ?string $currency, bool $isPending): array
    {
        $amount = Said::amount($values['TRNAMT'] ?? '', '.,');
        $booked = Said::day($values['DTPOSTED'] ?? $values['DTTRAN'] ?? '');
        $type = strtoupper($values['TRNTYPE'] ?? '');
        $beside = strtoupper($values['CURSYM'] ?? '');
        $isElsewhere = $beside !== '' && $currency !== null && $beside !== $currency;

        if ($isElsewhere && ($values['CURSYM IN'] ?? '') === 'CURRENCY') {
            [$currency, $isElsewhere] = [$beside, false];
        }

        if ($amount === null || $booked === null) {
            return $amount === null ? Said::refused('amount', 'not_an_amount') : Said::refused('booked_on', 'not_a_day');
        }

        return [
            'what' => Said::ENTRY, 'state' => $isPending || $type === 'HOLD' ? 'pending' : 'booked', 'booked_on' => $booked, 'value_on' => Said::day($values['DTAVAIL'] ?? $values['DTUSER'] ?? ''),
            'amount' => $amount, 'currency' => $currency, 'kind' => self::KINDS[$type] ?? ($type === 'CREDIT' || $type === 'DEBIT' || $type === '' ? 'unknown' : 'other'),
            'number' => ($values['FITID'] ?? '') ?: null, 'reference' => Said::reference($values['REFNUM'] ?? $values['CHECKNUM'] ?? null),
            'about' => Said::about([$values['NAME'] ?? null, $values['MEMO'] ?? null]), 'other_side' => ($values['NAME'] ?? '') ?: null,
            'fee' => null, 'original_amount' => null, 'original_currency' => $isElsewhere ? $beside : null, 'rate' => $isElsewhere ? Said::amount($values['CURRATE'] ?? '', '.,') : null,
            'is_reversal' => false, 'instead_of' => ($values['CORRECTFITID'] ?? '') ?: null, 'takes_back' => strtoupper($values['CORRECTACTION'] ?? '') === 'DELETE', 'parts' => [], 'parts_fit' => null,
        ];
    }

    /** `20270131120000.000[+3:AST]`. Without a zone it is in that of Greenwich, as the format says. */
    private function moment(string $said): ?string
    {
        $day = Said::day($said);

        if ($day === null || preg_match('/^\d{8}(?:(\d{2})(\d{2})(\d{2})(?:\.\d+)?)?(?:\[([+-]?\d{1,2})(?:\.(\d{1,2}))?(?::[^\]]*)?\])?/', trim($said), $time) !== 1 || ($time[1] ?? '') === '' || (int) $time[1] > 23) {
            return null;
        }

        $hours = (int) ($time[4] ?? 0);
        $minutes = match ($time[5] ?? '') {
            '5', '50' => 30, '75' => 45, '25' => 15, '30' => 30, default => 0
        };

        return sprintf('%sT%s:%s:%s%s%02d:%02d', $day, $time[1], $time[2], $time[3], str_starts_with($time[4] ?? '', '-') ? '-' : '+', abs($hours), $minutes);
    }
}
