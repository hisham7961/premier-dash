<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use Illuminate\Support\Str;

/**
 * Whether the page a row leads to is there for whom the row is about.
 *
 * A part of the centre that is turned off has no page, so nothing on a list may lead to one. A
 * register whose records stay open keeps its pages. The clients name a page after its part:
 * `/legal/tax-ledger/credits` is one of `taxLedger`.
 */
final readonly class PagesOfParts
{
    public function __construct(private CapabilityStates $states) {}

    /** @param  string|null  $address  as `RecordPage` gives it, and null for what has no page to be missing */
    public function isOpen(?string $address, ?int $legalEntityId, ?int $companyId = null): bool
    {
        $part = self::partOf($address);

        return $part === null || $this->states->staysOpen($part->key) || match (true) {
            $legalEntityId !== null => $this->states->isOn($part->key, $legalEntityId),
            $companyId !== null => $this->states->awakeCompanies($part->key, [$companyId]) !== [],
            default => $this->states->isOnEverywhere($part->key),
        };
    }

    /** The part an address is a page of, or null for one no part answers for by itself. */
    public static function partOf(?string $address): ?Capability
    {
        $path = explode('/', trim((string) parse_url((string) $address, PHP_URL_PATH), '/'));

        return ($path[0] ?? '') === 'legal' && isset($path[1]) ? CapabilityRegister::find(Str::camel($path[1])) : null;
    }
}
