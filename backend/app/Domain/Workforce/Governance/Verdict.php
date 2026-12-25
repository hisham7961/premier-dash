<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

/** Whether an act is allowed now, and if not, why, by a key that `workforce_gov` says in both languages. */
final readonly class Verdict
{
    /** @param  string|null  $asks  the operation of `ApprovalOperation` that has to be granted first */
    private function __construct(public bool $allowed, public ?string $why, public ?string $asks) {}

    public static function allowed(): self
    {
        return new self(true, null, null);
    }

    public static function refused(string $why): self
    {
        return new self(false, $why, null);
    }

    /** Not before somebody approves it. */
    public static function needsApproval(string $operation, string $why): self
    {
        return new self(false, $why, $operation);
    }

    public function needsAnApproval(): bool
    {
        return $this->asks !== null;
    }
}
