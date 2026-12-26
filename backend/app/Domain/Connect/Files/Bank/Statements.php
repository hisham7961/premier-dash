<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Bank;

use App\Domain\Connect\Files\Found;
use App\Domain\Connect\Files\Shapes\KnownCodes;
use App\Domain\Connect\Files\Shapes\MadeKey;
use App\Domain\Connect\Files\Unwelcome;
use App\Domain\Fabric\Contracts\Row;
use Carbon\CarbonImmutable;
use Closure;
use Generator;

/**
 * The statements in a file turned into movements and balances, in two readings of it.
 *
 * The first holds each statement against itself and learns which numbers the bank gave twice. The second tells the rows.
 * A movement goes by the number of the bank where it has one of its own, and otherwise by its day, amount, reference and
 * place among equals, so that two statements that share a week bring each movement once.
 */
final class Statements
{
    /** @var list<Section>|null */
    private ?array $sections = null;

    /** @var array<string, int> numbers of the bank, as short marks => how often */
    private array $numbers = [];

    /** @var array<string, true> what a reversal of this file takes back: its reference and the amount the other way round */
    private array $wanted = [];

    /**
     * @param  Closure(): iterable<int, array<string, mixed>>  $read  the file from its beginning, as {@see Said} has it
     * @param  Closure(string): ?string  $person  what is kept of whoever stands on the other side
     * @param  Closure(string, string): list<string>  $earlier  the keys of movements that came in before, by reference and amount
     * @param  list<string>  $knownAs  how the account of the source is written in what was taken before
     */
    public function __construct(
        private readonly Closure $read,
        private readonly int $company,
        private readonly string $zone,
        private readonly ?string $currency,
        private readonly Closure $person,
        private readonly Closure $earlier,
        private readonly array $knownAs = [],
    ) {}

    /** @return list<Section> */
    public function sections(): array
    {
        if ($this->sections !== null) {
            return $this->sections;
        }

        $this->sections = [];

        foreach (($this->read)() as $said) {
            if ($said['what'] === Said::ACCOUNT) {
                $number = $said['number'];
                // The number of a card is not kept in any form: its last digits have to do.
                $digest = $number === null || $said['is_card'] ? null : Account::digest($this->company, $number, $this->knownAs);
                $this->sections[] = new Section($digest, $number === null ? null : Account::hint($number), $said['currency'] ?? $this->currency, $said['statement'], $said['made_at'], $said['is_whole'], $said['from'], $said['to']);

                continue;
            }

            $section = end($this->sections);
            $section === false || $section->hear($said);

            if ($said['what'] === Said::ENTRY) {
                if ($said['number'] !== null) {
                    $mark = hash('xxh128', $said['number'], true);
                    $this->numbers[$mark] = ($this->numbers[$mark] ?? 0) + 1;
                }

                if ($said['is_reversal'] && $said['reference'] !== null) {
                    $this->wanted[self::pair($said['reference'], Said::minus((string) $said['amount']))] = true;
                }
            }
        }

        return $this->sections;
    }

    /**
     * @param  ?string  $account  the digest of the one account that is asked for, where a file holds several
     * @return Generator<int, Found>
     */
    public function rows(?string $account = null): Generator
    {
        $sections = $this->sections();
        $at = -1;
        $places = [];
        $balances = [];
        $reversals = [];
        /** @var array<string, list<string>> $answers */
        $answers = [];

        foreach (($this->read)() as $line => $said) {
            if ($said['what'] === Said::ACCOUNT) {
                $at++;

                continue;
            }

            $section = $sections[$at] ?? null;

            if ($section === null || ($account !== null && $section->digest !== $account)) {
                continue;
            }

            $seen = $this->seenAt($section);

            if ($said['what'] === Said::REFUSED) {
                yield Found::unread('movements', $line, $said['why'], $said['field']);
            } elseif ($said['what'] === Said::BALANCE) {
                if ($said['when'] !== 'opening') {
                    $balances[] = [$line, $said, $seen];
                }
            } elseif ($said['what'] === Said::ENTRY) {
                if ($said['instead_of'] !== null) {
                    yield Found::row('movements', $line, new Row($said['instead_of'], $seen, [], isGone: true));
                }

                if ($said['takes_back']) {
                    continue;
                }

                $values = $this->movement($said, $section);

                if (is_string($values)) {
                    yield Found::unread('movements', $line, $values, 'currency');

                    continue;
                }

                [$key, $otherwise] = $this->keysOf($said, $values, $places);

                if ($said['is_reversal']) {
                    $reversals[] = [$line, $key, $values, $seen, $otherwise];

                    continue;
                }

                if ($said['reference'] !== null && isset($this->wanted[$pair = self::pair($said['reference'], (string) $said['amount'])])) {
                    $answers[$pair][] = $key;
                }

                yield Found::row('movements', $line, new Row($key, $seen, $values), $otherwise);
            }
        }

        foreach ($reversals as [$line, $key, $values, $seen, $otherwise]) {
            yield Found::row('movements', $line, new Row($key, $seen, [...$values, ...$this->takesBack($values, $answers)]), $otherwise);
        }

        yield from $this->balances($balances);
    }

    /**
     * What a reversal takes back, where exactly one movement answers to its reference and amount. More than one is not guessed between.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, list<string>>  $answers
     * @return array{reverses_key?: string}
     */
    private function takesBack(array $values, array $answers): array
    {
        if (! isset($values['reference'])) {
            return [];
        }

        $amount = Said::minus((string) $values['amount']);
        $keys = $answers[self::pair($values['reference'], $amount)] ?? ($this->earlier)($values['reference'], $amount);

        return count($keys) === 1 ? ['reverses_key' => $keys[0]] : [];
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>|string its values, or why it is none
     */
    private function movement(array $said, Section $section): array|string
    {
        $currency = $said['currency'] ?? $section->currency;

        if ($currency === null || ! KnownCodes::exists($currency)) {
            return $currency === null ? 'currency_unknown' : 'not_a_currency';
        }

        $isElsewhere = $said['original_currency'] !== null && KnownCodes::exists($said['original_currency']);

        return array_filter([
            'state' => $said['state'], 'booked_on' => $said['booked_on'], 'value_on' => $said['value_on'], 'amount' => $said['amount'], 'currency' => $currency, 'kind' => $said['kind'],
            // One that is somebody's address is none.
            'reference' => $said['reference'] === null || str_contains($said['reference'], '@') ? null : Unwelcome::without($said['reference']), 'about' => $said['about'] === null ? null : Unwelcome::without($said['about']),
            'other_side' => $said['other_side'] === null ? null : ($this->person)($said['other_side']), 'fee' => $said['fee'],
            'original_amount' => $isElsewhere ? $said['original_amount'] : null, 'original_currency' => $isElsewhere ? $said['original_currency'] : null, 'rate' => $isElsewhere ? $said['rate'] : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * The number a movement goes by, and the one it has where the bank gave its number twice in one file and once in another.
     *
     * @param  array<string, mixed>  $said
     * @param  array<string, mixed>  $values
     * @param  array<string, int>  $places
     * @return array{0: string, 1: ?string}
     */
    private function keysOf(array $said, array $values, array &$places): array
    {
        $number = $said['number'] === null || str_contains($said['number'], '@') ? null : mb_substr($said['number'], 0, 150);

        if ($number === null) {
            return [self::placed(MadeKey::of('movements', $values), $places), null];
        }

        // Some banks give a payment and its fee one number. The amount tells them apart, whichever stands first.
        $both = $number.':'.$said['amount'];

        return $this->numbers[hash('xxh128', $said['number'], true)] === 1 ? [$number, $both] : [self::placed($both, $places), $number];
    }

    /** @param  array<string, int>  $places */
    private static function placed(string $made, array &$places): string
    {
        $mark = hash('xxh128', $made, true);

        return MadeKey::placed($made, $places[$mark] = ($places[$mark] ?? 0) + 1);
    }

    /**
     * The last thing a file says of each balance of each day.
     *
     * @param  list<array{int, array<string, mixed>, ?CarbonImmutable}>  $told
     * @return Generator<int, Found>
     */
    private function balances(array $told): Generator
    {
        $last = [];

        foreach ($told as [$line, $said, $seen]) {
            $currency = $said['currency'] ?? $this->currency;

            if ($currency === null || ! KnownCodes::exists($currency)) {
                yield Found::unread('balances', $line, 'currency_unknown', 'currency');

                continue;
            }

            $key = "{$said['kind']}:{$currency}:{$said['on']}";
            $at = ($said['at'] === null ? $this->endOf((string) $said['on']) : CarbonImmutable::parse($said['at'], $this->zone))->utc();
            $last[$key] = [$line, new Row($key, $seen, ['at' => $at->format('Y-m-d\TH:i:s\Z'), 'kind' => $said['kind'], 'amount' => $said['amount'], 'currency' => $currency])];
        }

        foreach ($last as [$line, $row]) {
            yield Found::row('balances', $line, $row);
        }
    }

    /** What a statement says is true of the moment it was made, or of the end of its last day. */
    private function seenAt(Section $section): ?CarbonImmutable
    {
        return match (true) {
            $section->madeAt !== null => CarbonImmutable::parse($section->madeAt, $this->zone)->utc(),
            $section->to !== null || $section->closing !== null => $this->endOf($section->closing['on'] ?? (string) $section->to)->utc(),
            default => null,
        };
    }

    private function endOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, $this->zone)->setTime(23, 59, 59);
    }

    private static function pair(string $reference, string $amount): string
    {
        return hash('xxh128', $reference."\x1f".rtrim(rtrim(str_contains($amount, '.') ? $amount : $amount.'.', '0'), '.'), true);
    }
}
