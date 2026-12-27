<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Money\Money;

/** One movement of a bank, with what it settles and what a person said it was. */
final readonly class Movement
{
    /** Kinds that say by themselves what a movement was. A payout does not: it says from what kind of sender, and not for what. */
    public const SAY_IT = ['fee', 'interest', 'exchange', 'tax', 'cash'];

    /**
     * @param  ?string  $is  what a person said it was, of `EnterpriseMovementWord::KINDS`
     * @param  ?array{kind: string, source: int, key: string}  $settles  what is tied to it
     */
    public function __construct(
        public int $id, public int $company, public int $source, public string $account, public string $key, public string $day, public Money $amount, public string $kind, public string $state,
        public ?string $reference, public ?string $side, public ?string $is, public ?array $settles, public bool $isTakenBack,
    ) {}

    public function isExplained(): bool
    {
        return $this->is !== null || $this->settles !== null || $this->isTakenBack || in_array($this->kind, self::SAY_IT, true);
    }

    public function standing(): string
    {
        return match (true) {
            $this->isTakenBack => 'reversed',
            $this->state === 'pending' => 'pending',
            $this->isExplained() => 'explained',
            default => 'open',
        };
    }
}
