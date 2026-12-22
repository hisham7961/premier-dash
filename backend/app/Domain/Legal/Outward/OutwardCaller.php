<?php

declare(strict_types=1);

namespace App\Domain\Legal\Outward;

use App\Models\LegalOutwardAttempt;
use App\Models\User;

/**
 * Who is at the door: somebody at a screen, a schedule, or the assistant while it talks to somebody.
 *
 * A queued job that carries out what a person asked for comes as that person, looked up again. A
 * schedule and the assistant come as themselves, and neither is ever let through.
 */
final readonly class OutwardCaller
{
    private function __construct(
        public string $as,
        public ?User $user,
    ) {}

    public static function person(User $user): self
    {
        return new self(LegalOutwardAttempt::BY_A_PERSON, $user);
    }

    public static function schedule(): self
    {
        return new self(LegalOutwardAttempt::BY_A_SCHEDULE, null);
    }

    /** The assistant, on behalf of whoever it is answering. Whatever they may do, it may not do this. */
    public static function assistant(?User $user): self
    {
        return new self(LegalOutwardAttempt::BY_THE_ASSISTANT, $user);
    }

    public function isAPerson(): bool
    {
        return $this->as === LegalOutwardAttempt::BY_A_PERSON && $this->user !== null;
    }
}
