<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Contracts\ReadsAFile;
use App\Domain\Connect\Files\Bank\Said;
use App\Domain\Support\CharacterSet;
use Brick\Math\BigDecimal;
use DOMElement;
use Generator;
use XMLReader;

/**
 * ISO 20022: the report of a day (camt.052), the statement of an account (camt.053) and the notice of single movements
 * (camt.054), in the versions banks use.
 *
 * An entry is one movement of the account, also where it stands for many payments: those are its parts, and are held
 * against it but never counted beside it. `CdtDbtInd` says which way the money went for a reversal too. No definition
 * of a document and no replacement is read, and nothing is fetched.
 */
final class Camt implements ReadsAFile
{
    /** Message => [the element that holds it, the element of one account]. */
    private const MESSAGES = ['052' => ['BkToCstmrAcctRpt', 'Rpt'], '053' => ['BkToCstmrStmt', 'Stmt'], '054' => ['BkToCstmrDbtCdtNtfctn', 'Ntfctn']];

    /** The versions of the three messages that name the same things in the same places. */
    private const VERSIONS = ['02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '13'];

    private const BALANCES = [
        'OPBD' => ['opening', 'booked'], 'PRCD' => ['opening', 'booked'], 'CLBD' => ['closing', 'booked'], 'ITBD' => ['interim', 'booked'], 'CLAV' => ['closing', 'available'], 'ITAV' => ['interim', 'available'],
        'OPAV' => ['opening', 'available'],
    ];

    private const MOST_PARTS = 50;

    /** @return Generator<int, array<string, mixed>> */
    public function rows(string $path): Generator
    {
        $plain = $this->withoutItsDeclaration($path);
        $before = libxml_use_internal_errors(true);
        $reader = new XMLReader;

        try {
            // `LIBXML_NONET` fetches nothing, and without the two flags for it no replacement is made and no definition loaded.
            // Read out of what is held already: a second file of it would lie open beside the first.
            if (! $reader->XML($plain, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
                throw new FileRefused(FileRefused::BROKEN);
            }

            yield from $this->message($reader);

            foreach (libxml_get_errors() as $error) {
                throw new FileRefused(in_array($error->code, [5, 73, 77], true) ? FileRefused::CUT_OFF : FileRefused::BROKEN, $error->line);
            }
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }

    /** @return Generator<int, array<string, mixed>> */
    private function message(XMLReader $reader): Generator
    {
        $ceiling = new Ceiling;
        $at = [];
        $names = null;
        $account = null;
        $line = 0;
        $goesOn = $this->next($reader);

        while ($goesOn) {
            if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY_REF) {
                throw new FileRefused(FileRefused::ENTITIES);
            }

            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $goesOn = $this->next($reader);

                continue;
            }

            if ($reader->depth > Ceiling::DEEPEST) {
                throw new FileRefused(FileRefused::TOO_DEEP);
            }

            $at = [...array_slice($at, 0, $reader->depth), $reader->localName];

            if ($reader->depth === 0) {
                if ($at !== ['Document'] || preg_match('/^urn:iso:std:iso:20022:tech:xsd:camt\.(05[234])\.001\.(\d\d)$/', $reader->namespaceURI, $said) !== 1 || ! in_array($said[2], self::VERSIONS, true)) {
                    throw new FileRefused(FileRefused::NOT_KNOWN);
                }

                $names = self::MESSAGES[$said[1]];
            }

            $isInside = count($at) === 4 && $at[1] === $names[0] && $at[2] === $names[1];

            if (count($at) === 3 && $at[1] === $names[0] && $at[2] === $names[1]) {
                $account = ['what' => Said::ACCOUNT, 'number' => null, 'is_card' => false, 'currency' => null, 'statement' => null, 'from' => null, 'to' => null, 'made_at' => null, 'is_whole' => true, 'is_notice' => $names === self::MESSAGES['054']];
            } elseif ($isInside) {
                $one = @$reader->expand();

                if (! $one instanceof DOMElement) {
                    // What it begins with is there and its end is not, or is something else. Which of the two is asked at the end.
                    return libxml_get_errors() === [] ? throw new FileRefused(FileRefused::CUT_OFF, $line ?: null) : null;
                }

                $line = $one->getLineNo();

                match ($at[3]) {
                    'Id' => $account['statement'] = trim($one->textContent),
                    'StmtPgntn', 'RptPgntn', 'NtfctnPgntn' => $account['is_whole'] = $this->text($one, 'LastPgInd') !== 'false',
                    'CreDtTm' => $account['made_at'] = $this->moment(trim($one->textContent)),
                    'FrToDt' => [$account['from'], $account['to']] = [$this->day($this->text($one, 'FrDtTm') ?? $this->text($one, 'FrDt')), $this->day($this->text($one, 'ToDtTm') ?? $this->text($one, 'ToDt'))],
                    default => null,
                };

                if ($at[3] === 'Acct') {
                    $account['number'] = $this->text($one, 'Id', 'IBAN') ?? $this->text($one, 'Id', 'Othr', 'Id');
                    $account['currency'] = $this->text($one, 'Ccy');

                    yield $line => $account;
                } elseif ($at[3] === 'Bal') {
                    yield $line => $this->balance($one);
                } elseif ($at[3] === 'Ntry') {
                    $ceiling->row($line);

                    yield $line => $this->entry($one);
                }

                unset($one);
                $goesOn = $this->next($reader, true);

                continue;
            }

            $goesOn = $this->next($reader);
        }
    }

    private function next(XMLReader $reader, bool $past = false): bool
    {
        // What is wrong with the file is asked at the end, and a warning of the library says nothing more.
        return $past ? @$reader->next() : @$reader->read();
    }

    /** The file without its first line, which says how it was written before it was written over. */
    private function withoutItsDeclaration(string $path): string
    {
        $text = (string) file_get_contents($path);

        if (preg_match('/<!(?:DOCTYPE|ENTITY)/i', $text) === 1) {
            throw new FileRefused(FileRefused::ENTITIES);
        }

        return (string) preg_replace('/^\s*<\?xml[^>]*\?>/', '', CharacterSet::decode($text, CharacterSet::UTF_8), 1);
    }

    /** @return array<string, mixed> */
    private function balance(DOMElement $one): array
    {
        $code = $this->text($one, 'Tp', 'CdOrPrtry', 'Cd');
        [$when, $kind] = self::BALANCES[$code] ?? [null, null];

        if ($when === null) {
            return ['what' => Said::LEFT, 'why' => 'another_balance'];
        }

        [$amount, $currency] = $this->money($one);
        $said = $this->text($one, 'Dt', 'DtTm') ?? $this->text($one, 'Dt', 'Dt');
        $on = $this->day($said);

        return match (true) {
            $amount === null => Said::refused('amount', 'not_an_amount'),
            $on === null => Said::refused('on', 'not_a_day'),
            default => ['what' => Said::BALANCE, 'when' => $when, 'kind' => $kind, 'amount' => $amount, 'currency' => $currency, 'on' => $on, 'at' => $this->moment((string) $said)],
        };
    }

    /** @return array<string, mixed> */
    private function entry(DOMElement $one): array
    {
        [$amount, $currency] = $this->money($one);
        $state = $this->text($one, 'Sts', 'Cd') ?? $this->text($one, 'Sts');
        $value = $this->day($this->text($one, 'ValDt', 'DtTm') ?? $this->text($one, 'ValDt', 'Dt'));
        $booked = $this->day($this->text($one, 'BookgDt', 'DtTm') ?? $this->text($one, 'BookgDt', 'Dt')) ?? $value;

        if ($state === 'INFO') {
            return ['what' => Said::LEFT, 'why' => 'only_for_information'];
        }

        if ($amount === null || $currency === null || $booked === null || ! in_array($state, ['BOOK', 'PDNG', 'FUTR'], true)) {
            return match (true) {
                $amount === null => Said::refused('amount', 'not_an_amount'),
                $currency === null => Said::refused('currency', 'currency_unknown'),
                $booked === null => Said::refused('booked_on', 'not_a_day'),
                default => Said::refused('state', 'word_not_known'),
            };
        }

        $payments = array_merge(...array_map(fn (DOMElement $details): array => $this->all($details, 'TxDtls'), $this->all($one, 'NtryDtls')));
        $isAlone = count($payments) === 1;
        $only = $isAlone ? $payments[0] : null;
        $isOut = str_starts_with($amount, '-');
        [$parts, $fit] = $isAlone ? [[], null] : $this->parts($payments, $amount, $currency, $isOut);
        $first = $this->all($one, 'NtryDtls')[0] ?? null;
        $batch = $first === null ? null : ($this->text($first, 'Btch', 'MsgId') ?? $this->text($first, 'Btch', 'PmtInfId'));
        $money = $only ?? $one;
        $elsewhere = $this->all($money, 'AmtDtls', 'InstdAmt', 'Amt')[0] ?? $this->all($one, 'AmtDtls', 'InstdAmt', 'Amt')[0] ?? null;
        $elsewhere = $elsewhere !== null && $elsewhere->getAttribute('Ccy') !== $currency ? $elsewhere : null;

        return [
            'what' => Said::ENTRY, 'state' => $state === 'BOOK' ? 'booked' : 'pending', 'booked_on' => $booked, 'value_on' => $value, 'amount' => $amount, 'currency' => $currency,
            'kind' => $this->kind($one, $only),
            'number' => Said::reference($this->text($one, 'AcctSvcrRef') ?? ($only === null ? null : $this->text($only, 'Refs', 'AcctSvcrRef'))),
            'reference' => ($only === null ? null : $this->referenceOf($only)) ?? Said::reference($batch),
            'about' => Said::about([$only === null ? null : $this->wordsOf($only), $this->text($one, 'AddtlNtryInf'), ...array_map(static fn (array $part): ?string => $part['about'] ?? $part['reference'], $parts)]),
            'other_side' => $only === null ? null : $this->otherSide($only, $isOut),
            'fee' => $this->text($one, 'Chrgs', 'TtlChrgsAndTaxAmt') === null ? null : Said::amount((string) $this->text($one, 'Chrgs', 'TtlChrgsAndTaxAmt')),
            'original_amount' => $elsewhere === null ? null : Said::amount(trim($elsewhere->textContent)), 'original_currency' => $elsewhere?->getAttribute('Ccy') ?: null,
            'rate' => $elsewhere === null ? null : Said::amount((string) ($this->text($money, 'AmtDtls', 'InstdAmt', 'CcyXchg', 'XchgRate') ?? $this->text($money, 'AmtDtls', 'TxAmt', 'CcyXchg', 'XchgRate')
                ?? $this->text($one, 'AmtDtls', 'TxAmt', 'CcyXchg', 'XchgRate'))),
            'is_reversal' => in_array($this->text($one, 'RvslInd'), ['true', '1'], true), 'instead_of' => null, 'takes_back' => false, 'parts' => $parts, 'parts_fit' => $fit,
        ];
    }

    /**
     * The single payments of an entry that stands for many, and whether they come to the same amount.
     *
     * @param  list<DOMElement>  $payments
     * @return array{list<array{amount: ?string, currency: ?string, reference: ?string, about: ?string}>, ?bool} null where one of them says no amount
     */
    private function parts(array $payments, string $amount, string $currency, bool $isOut): array
    {
        $sum = BigDecimal::zero();
        $isTold = $payments !== [];
        $parts = [];

        foreach ($payments as $payment) {
            [$one, $in] = $this->money($payment);

            if ($one === null) {
                $told = $this->all($payment, 'AmtDtls', 'TxAmt', 'Amt')[0] ?? null;
                [$one, $in] = $told === null ? [null, null] : [Said::amount(trim($told->textContent)), $told->getAttribute('Ccy') ?: null];
                $one = $one !== null && $isOut ? Said::minus($one) : $one;
            }

            $isTold = $isTold && $one !== null && $in === $currency;
            $sum = $isTold ? $sum->plus((string) $one) : $sum;

            if (count($parts) < self::MOST_PARTS) {
                $parts[] = ['amount' => $one, 'currency' => $in, 'reference' => $this->referenceOf($payment), 'about' => $this->wordsOf($payment)];
            }
        }

        return [$parts, $isTold ? $sum->isEqualTo($amount) : null];
    }

    private function referenceOf(DOMElement $payment): ?string
    {
        return Said::reference($this->text($payment, 'Refs', 'EndToEndId')) ?? Said::reference($this->text($payment, 'RmtInf', 'Strd', 'CdtrRefInf', 'Ref'))
            ?? Said::reference($this->text($payment, 'Refs', 'TxId')) ?? Said::reference($this->text($payment, 'Refs', 'InstrId'));
    }

    private function wordsOf(DOMElement $payment): ?string
    {
        return Said::about([...array_map(static fn (DOMElement $said): string => $said->textContent, $this->all($payment, 'RmtInf', 'Ustrd')), $this->text($payment, 'AddtlTxInf')]);
    }

    /** Whoever stands on the other side: the account where one is named, otherwise the name. */
    private function otherSide(DOMElement $payment, bool $isOut): ?string
    {
        $who = $isOut ? 'Cdtr' : 'Dbtr';

        return $this->text($payment, 'RltdPties', $who.'Acct', 'Id', 'IBAN') ?? $this->text($payment, 'RltdPties', $who.'Acct', 'Id', 'Othr', 'Id')
            ?? $this->text($payment, 'RltdPties', $who, 'Pty', 'Nm') ?? $this->text($payment, 'RltdPties', $who, 'Nm');
    }

    private function kind(DOMElement $one, ?DOMElement $only): string
    {
        $said = static fn (?string ...$words): string => implode('/', array_map(strval(...), $words));
        $code = $said($this->text($one, 'BkTxCd', 'Domn', 'Cd'), $this->text($one, 'BkTxCd', 'Domn', 'Fmly', 'Cd'), $this->text($one, 'BkTxCd', 'Domn', 'Fmly', 'SubFmlyCd'));

        if ($code === '//' && $only !== null) {
            $code = $said($this->text($only, 'BkTxCd', 'Domn', 'Cd'), $this->text($only, 'BkTxCd', 'Domn', 'Fmly', 'Cd'), $this->text($only, 'BkTxCd', 'Domn', 'Fmly', 'SubFmlyCd'));
        }

        return match (true) {
            preg_match('#/(?:CHRG|COMM|FEES|COME)$#', $code) === 1 => 'fee',
            str_ends_with($code, '/INTR') => 'interest',
            str_ends_with($code, '/TAXE') => 'tax',
            str_starts_with($code, 'FORX/') => 'exchange',
            preg_match('#^PMNT/(?:CCRD|MCRD)/#', $code) === 1 => 'card',
            preg_match('#^PMNT/CNTR/#', $code) === 1 => 'cash',
            preg_match('#^PMNT/(?:RCDT|ICDT|RDDT|IDDT|RRCT|IRCT)/#', $code) === 1 => 'transfer',
            $code === '//' => 'unknown',
            default => 'other',
        };
    }

    /** @return array{?string, ?string} signed, with its currency */
    private function money(DOMElement $one): array
    {
        $told = $this->all($one, 'Amt')[0] ?? null;
        $amount = $told === null ? null : Said::amount(trim($told->textContent));
        $way = $this->text($one, 'CdtDbtInd');

        // Never signed by the bank itself: which way it went is a word of its own.
        return $amount === null || str_starts_with($amount, '-') || ! in_array($way, ['CRDT', 'DBIT'], true)
            ? [null, null]
            : [$way === 'DBIT' ? Said::minus($amount) : $amount, $told->getAttribute('Ccy') ?: null];
    }

    private function text(DOMElement $one, string ...$path): ?string
    {
        $found = $this->all($one, ...$path)[0] ?? null;
        $said = $found === null ? '' : trim($found->textContent);

        return $said === '' ? null : $said;
    }

    /** @return list<DOMElement> what stands at the end of a way of names */
    private function all(DOMElement $one, string ...$path): array
    {
        $here = [$one];

        foreach ($path as $name) {
            $below = [];

            foreach ($here as $element) {
                for ($child = $element->firstChild; $child !== null; $child = $child->nextSibling) {
                    if ($child instanceof DOMElement && $child->localName === $name) {
                        $below[] = $child;
                    }
                }
            }

            $here = $below;
        }

        return $here;
    }

    /** The day as the bank writes it, whatever zone stands behind. */
    private function day(?string $said): ?string
    {
        return $said === null ? null : Said::day(str_replace('-', '', substr($said, 0, 10)));
    }

    private function moment(string $said): ?string
    {
        return preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(Z|[+-]\d\d:\d\d)?$/D', $said) === 1 ? $said : null;
    }
}
