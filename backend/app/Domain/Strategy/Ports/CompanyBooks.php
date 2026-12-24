<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** Which books speak for a company, and why they cannot be read or added where they cannot. */
final readonly class CompanyBooks implements JsonSerializable
{
    /**
     * @param  list<array{company_id: int, name: string, connection_id: int, currency: string}>  $inOdoo
     * @param  bool  $keptHere  it has no company in Odoo and its books are kept on this platform
     * @param  string|null  $currency  the one its figures are told in, or null where nobody settled it
     * @param  Said|null  $whyNotRead  nothing can be read at all
     * @param  Said|null  $whyNotAdded  each can be read and there is no one figure over them
     */
    public function __construct(
        public array $inOdoo,
        public bool $keptHere,
        public ?string $currency,
        public ?Said $whyNotRead = null,
        public ?Said $whyNotAdded = null,
    ) {}

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_column($this->inOdoo, 'company_id');
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
