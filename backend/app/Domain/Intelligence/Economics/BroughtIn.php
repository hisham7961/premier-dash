<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Money\Money;

/** One cost of bringing a consignment in: freight, duty, insurance, clearing. */
final readonly class BroughtIn
{
    public const BY_VALUE = 'value';

    public const BY_WEIGHT = 'weight';

    public const BY_VOLUME = 'volume';

    public const BY_QUANTITY = 'quantity';

    /** By shares somebody gave for this cost. */
    public const BY_SHARE = 'share';

    /**
     * @param  ?Money  $amount  null where nobody told it: then every line is before this cost
     * @param  ?string  $driver  one of `BY_…`; null where nobody approved one, and the cost stays outside of the lines
     * @param  array<string, string>  $shares  for `BY_SHARE`, by the key of the goods
     */
    public function __construct(public string $key, public string $en, public string $ar, public ?Money $amount, public ?string $driver, public array $shares = []) {}
}
