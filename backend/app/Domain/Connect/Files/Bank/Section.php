<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Bank;

use Brick\Math\BigDecimal;

/** One statement of one account inside a file, held against itself: what it began with, what moved, and what it ended with. */
final class Section
{
    public ?string $from;

    public ?string $to;

    /** Whether nothing more of the same statement follows. */
    public bool $isWhole;

    /** Whether it lists everything of its days, and not only what it is about. */
    private readonly bool $speaksForItsDays;

    /** The days it says it is for, whatever stands on them. */
    private ?string $toldFrom;

    private ?string $toldTo;

    /** Whether something moved on the day of the balance it began with. */
    private bool $movedOnItsFirst = false;

    /** @var array{amount: string, on: string}|null */
    public ?array $opening = null;

    /** @var array{amount: string, on: string}|null */
    public ?array $closing = null;

    public int $booked = 0;

    public int $pending = 0;

    public int $reversals = 0;

    public int $refused = 0;

    /** Batches whose single payments do not come to the amount of the batch. */
    public int $partsOff = 0;

    private BigDecimal $moved;

    private bool $isOneCurrency = true;

    public function __construct(
        public readonly ?string $digest,
        public readonly ?string $hint,
        public ?string $currency,
        public readonly ?string $statement,
        public readonly ?string $madeAt,
        bool $isWhole,
        ?string $from,
        ?string $to,
        bool $isANotice = false,
    ) {
        [$this->from, $this->to, $this->toldFrom, $this->toldTo] = [$from, $to, $from, $to];
        [$this->isWhole, $this->speaksForItsDays] = [$isWhole, ! $isANotice];
        $this->moved = BigDecimal::zero();
    }

    /** @param  array<string, mixed>  $said  a balance or an entry as {@see Said} has it */
    public function hear(array $said): void
    {
        if ($said['what'] === Said::REFUSED) {
            $this->refused++;

            return;
        }

        if ($said['what'] === Said::BALANCE) {
            $this->currency ??= $said['currency'];
            $this->isWhole = $this->isWhole && ($said['goes_on'] ?? false) === false;
            $is = ['amount' => (string) $said['amount'], 'on' => (string) $said['on']];

            if ($said['kind'] === 'booked' && $said['when'] !== 'interim') {
                $said['when'] === 'opening' ? $this->opening ??= $is : $this->closing = $is;
                // A statement reaches to the day of its closing balance, also where nothing moved on it.
                $this->to = $said['when'] === 'opening' || ($this->to !== null && $this->to > $is['on']) ? $this->to : $is['on'];
            }

            return;
        }

        if ($said['what'] !== Said::ENTRY || $said['takes_back']) {
            return;
        }

        $this->currency ??= $said['currency'];
        $this->isOneCurrency = $this->isOneCurrency && $said['currency'] === $this->currency;
        $this->partsOff += $said['parts_fit'] === false ? 1 : 0;
        $this->reversals += $said['is_reversal'] ? 1 : 0;
        $day = (string) $said['booked_on'];
        $this->movedOnItsFirst = $this->movedOnItsFirst || $day === ($this->opening['on'] ?? null);
        $this->from = $this->from === null || $day < $this->from ? $day : $this->from;
        $this->to = $this->to === null || $day > $this->to ? $day : $this->to;

        if ($said['state'] === 'booked') {
            $this->booked++;
            $this->moved = $this->moved->plus((string) $said['amount']);
        } else {
            $this->pending++;
        }
    }

    /** Whether what it ends with is what it began with and all that moved. Null where one of the two balances is not told. */
    public function fits(): ?bool
    {
        return $this->opening === null || $this->closing === null || ! $this->isOneCurrency ? null : $this->difference()->isZero();
    }

    /** By how much it does not. It is held against the file alone and is no figure of anything. */
    public function difference(): BigDecimal
    {
        return BigDecimal::of($this->closing['amount'])->minus($this->opening['amount'])->minus($this->moved);
    }

    /** Whether another one begins where this one ended. Null where that cannot be said. */
    public function isFollowedBy(?string $opening): ?bool
    {
        return $this->closing === null || $opening === null ? null : BigDecimal::of($this->closing['amount'])->isEqualTo($opening);
    }

    /**
     * The days on which nothing is still to come but what it lists. Null where it does not say so: a notice of single
     * movements, a part of a statement, or one that names neither its days nor its balances.
     *
     * @return array{string, string}|null
     */
    public function saysAllOf(): ?array
    {
        // The balance it begins with is often that of the evening before.
        $from = $this->toldFrom ?? ($this->opening === null || $this->movedOnItsFirst ? $this->opening['on'] ?? null : date('Y-m-d', (int) strtotime($this->opening['on'].' +1 day')));
        $to = $this->toldTo ?? $this->closing['on'] ?? null;

        return $this->isWhole && $this->speaksForItsDays && $from !== null && $to !== null && $from <= $to ? [$from, $to] : null;
    }

    public function sharesDaysWith(self $other): bool
    {
        return $this->from !== null && $this->to !== null && $other->from !== null && $other->to !== null && $this->from <= $other->to && $other->from <= $this->to;
    }

    /** Whether this one goes on where another one of the file ended, so that both tell of different movements of one day. */
    public function goesOnFrom(self $other): bool
    {
        if ($this->opening === $other->opening && $this->closing === $other->closing && [$this->from, $this->to, $this->statement] === [$other->from, $other->to, $other->statement]) {
            return false;
        }

        return ($other->isFollowedBy($this->opening['amount'] ?? null) === true && $this->from >= $other->to) || (! $other->isWhole && $this->statement !== null && self::numberOf($this) === self::numberOf($other));
    }

    /** `12/1` and `12/2` are two sheets of one statement. */
    private static function numberOf(self $one): string
    {
        return explode('/', (string) $one->statement)[0];
    }

    /** @return array<string, mixed> what is told and kept of it */
    public function told(): array
    {
        return [
            'account' => $this->digest, 'hint' => $this->hint, 'currency' => $this->currency, 'statement' => $this->statement, 'from' => $this->from, 'to' => $this->to, 'made_at' => $this->madeAt,
            'opening' => $this->opening, 'closing' => $this->closing, 'booked' => $this->booked, 'pending' => $this->pending, 'reversals' => $this->reversals, 'refused' => $this->refused,
            'parts_off' => $this->partsOff, 'is_whole' => $this->isWhole, 'fits' => $this->fits(), 'difference' => $this->fits() === false ? (string) $this->difference() : null,
        ];
    }
}
