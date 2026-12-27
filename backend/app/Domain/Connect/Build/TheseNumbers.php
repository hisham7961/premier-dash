<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Contracts\KnowsTheNumbers;
use App\Domain\Connect\Contracts\WhichNumbers;
use App\Models\ConnectSource;

/**
 * The numbers a preview is asked about: those somebody typed for it, and none of the company.
 *
 * @internal
 */
final readonly class TheseNumbers implements KnowsTheNumbers
{
    /** @param  list<string>  $numbers */
    public function __construct(private array $numbers) {}

    public function toAsk(ConnectSource $source, WhichNumbers $which, ?string $after, int $most): array
    {
        return $after === null ? array_slice($this->numbers, 0, $most) : [];
    }

    public function hasAny(ConnectSource $source, WhichNumbers $which): bool
    {
        return $this->numbers !== [];
    }
}
