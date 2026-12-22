<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\LedgerCheck;
use Closure;

/** A real check with something happening just before it looks. */
final readonly class InterruptedCheck implements LedgerCheck
{
    public function __construct(private LedgerCheck $real, private Closure $happening) {}

    public function key(): string
    {
        return $this->real->key();
    }

    public function title(): array
    {
        return $this->real->title();
    }

    public function method(): array
    {
        return $this->real->method();
    }

    public function severity(): string
    {
        return $this->real->severity();
    }

    public function confidence(): string
    {
        return $this->real->confidence();
    }

    public function remediation(): array
    {
        return $this->real->remediation();
    }

    public function permission(): ?string
    {
        return $this->real->permission();
    }

    public function examine(AuditScope $scope): CheckResult
    {
        ($this->happening)();

        return $this->real->examine($scope);
    }
}
