<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

/**
 * What something has cost so far. Money stands by its currency and is not added over two. Where nobody measured,
 * `unknown` says why, and there are no amounts.
 */
final readonly class Bill
{
    /**
     * @param  list<array{currency: string, amount: string}>  $actual  what a provider charged
     * @param  list<array{currency: string, amount: string}>  $estimated  what is reserved or not billed yet
     */
    public function __construct(public array $actual = [], public array $estimated = [], public ?Amounts $used = null, public ?string $unknown = null) {}
}
