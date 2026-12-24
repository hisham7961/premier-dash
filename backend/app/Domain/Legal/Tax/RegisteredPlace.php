<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * A place outside its own country where an entity is registered for a tax, and the days that covers.
 */
final readonly class RegisteredPlace
{
    /**
     * @param  string|null  $currency  the currency the register names for the place or its country
     * @param  bool  $sharesItsCountry  another part of the same country is registered for this tax as well, so
     *                                  a record that names the country alone does not say which of them it means
     */
    public function __construct(
        public Jurisdiction $jurisdiction,
        public string $tax,
        public string $from,
        public string $to,
        public ?string $currency = null,
        public bool $sharesItsCountry = false,
        /** @var list<array{id: int, from: ?string, to: ?string}> what is on the register for it, with its own days */
        public array $registrations = [],
    ) {}

    /** Whether a registration there covers this day, which may lie before the days asked about. */
    public function covers(string $day): bool
    {
        foreach ($this->registrations as ['from' => $from, 'to' => $to]) {
            if (($from === null || $from <= $day) && ($to === null || $to >= $day)) {
                return true;
            }
        }

        return false;
    }

    public function id(): int
    {
        return (int) $this->jurisdiction->id;
    }

    /**
     * Whether a record that names the country leaves open which registration it means. A sales tax is
     * charged by the part of the country the customer is in, so there the address says which.
     */
    public function isOneOfSeveral(): bool
    {
        return $this->sharesItsCountry && $this->tax !== TaxType::SALES;
    }

    /** In capital letters. */
    public function country(): string
    {
        return strtoupper((string) $this->jurisdiction->country_code);
    }

    /** @return array{0: string, 1: string} */
    public function names(): array
    {
        return [(string) $this->jurisdiction->name, (string) ($this->jurisdiction->name_ar ?? $this->jurisdiction->name)];
    }

    /** @return array{id: int, name: string, name_ar: string, country_code: string, registered: array{from: string, to: string}} */
    public function told(): array
    {
        [$name, $nameAr] = $this->names();

        return [
            'id' => $this->id(), 'name' => $name, 'name_ar' => $nameAr, 'country_code' => $this->country(),
            // The days of the period the registration covers.
            'registered' => ['from' => $this->from, 'to' => $this->to],
        ];
    }

    /**
     * The same business with the law of this place where its own country's stands, for whoever asks the
     * rules about it. The record and everything recorded about it stay the same, and this is never saved.
     */
    public function seen(LegalEntity $entity): LegalEntity
    {
        $there = clone $entity;
        $there->setRawAttributes([
            ...$entity->getAttributes(), 'jurisdiction_id' => $this->id(), 'country_code' => $this->country(),
        ], sync: true);

        return $there->setRelation('jurisdiction', $this->jurisdiction);
    }
}
