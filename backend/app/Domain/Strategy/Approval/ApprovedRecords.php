<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Domain\Approvals\ApprovalOperation;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** Which class answers for each operation of the center. A piece adds its own in its provider, on `afterResolving`. */
final class ApprovedRecords
{
    /** @var array<string, class-string<ApprovedRecord>> */
    private array $kinds = [];

    public function __construct(private readonly Container $container) {}

    /** @param  class-string<ApprovedRecord>  $kind */
    public function register(string $operation, string $kind): void
    {
        if (! in_array($operation, ApprovalOperation::OF_STRATEGY, true)) {
            throw new InvalidArgumentException("'{$operation}' is nothing the center asks approval for.");
        }

        $this->kinds[$operation] = $kind;
    }

    public function for(string $operation): ?ApprovedRecord
    {
        return isset($this->kinds[$operation]) ? $this->container->make($this->kinds[$operation]) : null;
    }
}
