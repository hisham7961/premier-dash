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
 * place among equals, so that two statements that share a week bring each movement once. A number the bank gave to two
 * movements is told apart by amount and day, here and beside what came in before ({@see Numbered}).
 */
final class Statements
{
    /** @var list<Section>|null */
    private ?array $sections = null;

    /** @var array<string, string> numbers of the bank, as short marks => a mark of the amount and the day, empty where it gave the number to two movements */
    private array $numbers = [];

    /** @var array<string, true> what a reversal of this file takes back: its reference or its number, and the amount the other way round */
    private array $wanted = [];

    /** Movements that stand in more than one statement of the file and are one. */
    private int $repeated = 0;

    /**
     * @param  Closure(): iterable<int, array<string, mixed>>  $read  the file from its beginning, as {@see Said} has it
     * @param  Closure(string): ?string  $person  what is kept of whoever stands on the other side
     * @param  Closure(?string, ?string, string): list<string>  $earlier  the keys of movements that came in before, by number of the bank or reference, and amount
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
                $this->sections[] = new Section($digest, $number === null ? null : Account::hint($number), $said['currency'] ?? $this->currency, $said['statement'], $said['made_at'], $said['is_whole'], $said['from'], $said['to'], $said['is_notice'] ?? false);

                continue;
            }

            $section = end($this->sections);
            $section === false || $section->hear($said);

            if ($said['what'] === Said::ENTRY) {
                $number = self::numberOf($said);

                if ($number !== null) {
                    $mark = hash('xxh128', $number, true);
                    $its = hash('xxh128', MadeKey::apart('', $said), true);
                    $this->numbers[$mark] = ($this->numbers[$mark] ?? $its) === $its ? $its : '';
                }

                foreach ($said['is_reversal'] ? self::namesOf($said) : [] as $name) {
                    $this->wanted[self::pair($name, Said::minus((string) $said['amount']))] = true;
                }
            }
        }

        return $this->sections;
    }

    /** How many movements stood in more than one statement of the file, once its rows were told. */
    public function repeated(): int
    {
        return $this->repeated;
    }

    /**
     * @param  ?string  $account  the digest of the one account that is asked for, where a file holds several
     * @return Generator<int, Found>
     */
    public function rows(?string $account = null): Generator
    {
        $sections = $this->sections();
        $at = -1;
        /** @var array<int, array<string, int>> $places by section */
        $places = [];
        [$others, $rest] = $this->besideEachOther($account);
        $balances = [];
        $reversals = [];
        /** @var array<string, list<string>> $answers */
        $answers = [];

        foreach (($this->read)() as $line => $said) {
            if ($said['what'] === Said::ACCOUNT) {
                // What was met is only needed as long as another statement shares its days.
                isset($rest[$at]) || $places = array_diff_key($places, [$at => true]);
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

                [$key, $otherwise] = $this->keysOf($said, $values, $places, $at, $others[$at] ?? []);

                if ($said['is_reversal']) {
                    $reversals[] = [$line, $key, $values, $seen, $otherwise, self::namesOf($said)];

                    continue;
                }

                foreach ($this->wanted === [] ? [] : self::namesOf($said) as $name) {
                    if (isset($this->wanted[$pair = self::pair($name, (string) $said['amount'])])) {
                        $answers[$pair][$key] = $key;
                    }
                }

                yield Found::row('movements', $line, new Row($key, $seen, $values), $otherwise);
            }
        }

        foreach ($reversals as [$line, $key, $values, $seen, $otherwise, $names]) {
            [$here, $before] = $this->takesBack($names, Said::minus((string) $values['amount']), $answers);

            yield Found::row('movements', $line, new Row($key, $seen, $before === null ? $values : [...$values, 'reverses_key' => $before]), $otherwise, isReversal: true, takesBack: $here);
        }

        yield from $this->balances($balances);
    }

    /**
     * What a reversal takes back, where exactly one movement answers to its number, or else to its reference, and to its
     * amount. More than one is not guessed between.
     *
     * @param  array{number?: string, reference?: string}  $names
     * @param  array<string, array<string, string>>  $answers
     * @return array{?string, ?string} the key of one of this file, or of one that came in before
     */
    private function takesBack(array $names, string $amount, array $answers): array
    {
        foreach ($names as $kind => $name) {
            $here = $answers[self::pair($name, $amount)] ?? [];

            if (count($here) === 1) {
                return [(string) array_key_first($here), null];
            }

            $before = $here === [] ? ($this->earlier)($kind === 'number' ? $name : null, $kind === 'reference' ? $name : null, $amount) : [];

            if (count($before) === 1) {
                return [null, $before[0]];
            }
        }

        return [null, null];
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
     * The number a movement goes by, and the other one it has where another file knows its number better.
     *
     * @param  array<string, mixed>  $said
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, int>>  $places
     * @param  array<int, bool>  $others  the statements before this one that share its days => whether this one goes on from there
     * @return array{0: string, 1: ?string}
     */
    private function keysOf(array $said, array $values, array &$places, int $at, array $others): array
    {
        $number = self::numberOf($said);

        if ($number === null) {
            $made = MadeKey::of('movements', $values);

            return [MadeKey::placed($made, $this->place($made, $places, $at, $others)), null];
        }

        // Some banks give a payment and its fee one number, or every month's rent. The amount and the day tell them apart.
        $both = MadeKey::apart($number, $values);
        $place = $this->place($both, $places, $at, $others);
        $keys = [MadeKey::placed(mb_substr($number, 0, 150), $place), MadeKey::placed($both, $place)];

        return $this->numbers[hash('xxh128', $number, true)] === '' ? array_reverse($keys) : $keys;
    }

    /**
     * Which of several equal ones it is. Two statements of the file that share a day tell of the same movements, unless
     * the one goes on where the other ended.
     *
     * @param  array<int, array<string, int>>  $places
     * @param  array<int, bool>  $others
     */
    private function place(string $made, array &$places, int $at, array $others): int
    {
        $mark = hash('xxh128', $made, true);
        $before = 0;

        foreach ($others as $other => $goesOn) {
            $goesOn && $before = max($before, $places[$other][$mark] ?? 0);
        }

        $place = $places[$at][$mark] = max($before, $places[$at][$mark] ?? 0) + 1;
        array_any(array_keys($others, false, true), static fn (int $other): bool => ($places[$other][$mark] ?? 0) >= $place) && $this->repeated++;

        return $place;
    }

    /**
     * Which statements of the account share days with one before them, and which have to be remembered for a later one.
     *
     * @return array{array<int, array<int, bool>>, array<int, true>}
     */
    private function besideEachOther(?string $account): array
    {
        $sections = array_filter($this->sections(), static fn (Section $one): bool => $account === null || $one->digest === $account);
        uasort($sections, static fn (Section $one, Section $other): int => $one->from <=> $other->from);
        $open = $others = $rest = [];

        foreach ($sections as $at => $section) {
            // In the order of their days, so that a year of daily statements is not held each against each.
            $open = array_filter($open, static fn (int $one): bool => $sections[$one]->to >= $section->from);

            foreach ($open as $one) {
                if ($section->sharesDaysWith($sections[$one])) {
                    [$first, $second] = [min($at, $one), max($at, $one)];
                    $others[$second][$first] = $sections[$second]->goesOnFrom($sections[$first]) || $sections[$first]->goesOnFrom($sections[$second]);
                    $rest[$first] = true;
                }
            }

            $open[] = $at;
        }

        return [$others, $rest];
    }

    /**
     * The number the bank gave. One that is somebody's address, or that holds the number of a card, is none.
     *
     * @param  array<string, mixed>  $said
     */
    private static function numberOf(array $said): ?string
    {
        return $said['number'] === null || str_contains($said['number'], '@') || Unwelcome::without($said['number']) !== $said['number'] ? null : $said['number'];
    }

    /**
     * By what a movement and its reversal know each other.
     *
     * @param  array<string, mixed>  $said
     * @return array{number?: string, reference?: string}
     */
    private static function namesOf(array $said): array
    {
        return array_filter(['number' => self::numberOf($said), 'reference' => $said['reference'] === null ? null : Unwelcome::without($said['reference'])], static fn (?string $one): bool => $one !== null);
    }

    /**
     * What a file says of each balance of each day: what the day ended with where that is told, and the last word of the file.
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
            $rank = [$said['when'] === 'closing' && ($said['goes_on'] ?? false) === false, $seen?->getTimestamp() ?? 0];

            // What a day ended with is not changed by what stood in the middle of it, wherever that is written.
            if (($last[$key][2] ?? $rank) <= $rank) {
                $last[$key] = [$line, new Row($key, $seen, ['at' => $at->format('Y-m-d\TH:i:s\Z'), 'kind' => $said['kind'], 'amount' => $said['amount'], 'currency' => $currency]), $rank];
            }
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
