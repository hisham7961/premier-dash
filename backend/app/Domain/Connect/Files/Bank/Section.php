<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Bank;

use Brick\Math\BigDecimal;

/** One statement of one account inside a file, held against itself: what it began with, what moved, and what it ended with. */
final class Section
{
    public ?string $from;

    public ?string $to;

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
        public readonly bool $isWhole,
        ?string $from,
        ?string $to,
    ) {
        [$this->from, $this->to] = [$from, $to];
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
