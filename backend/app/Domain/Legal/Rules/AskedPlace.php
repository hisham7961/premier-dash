<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;

/**
 * Where a rule asks whether a company is registered or keeps a place, or where somebody said that it
 * is not and does not.
 *
 * "Here" is the place whose law is asking and everything inside it. What is on record for the whole
 * country says nothing certain about one emirate of it, so it is neither here nor elsewhere.
 */
final readonly class AskedPlace
{
    private function __construct(
        private string $where,
        private ?RulePlace $at,
        private ?string $country,
        /** Where the company was formed, which is what "abroad" is measured from. */
        private ?string $home,
    ) {}

    /** @param  array<string, mixed>  $input  the declaration of what is read */
    public static function of(array $input, LegalEntity $entity, Jurisdiction|LegalRuleVersion|null $asking): self
    {
        $where = (string) ($input['where'] ?? '');

        return self::at($where, match ($where) {
            // Nobody's law is asking where a reader asks for himself, and then it is the company's own place.
            EntityAttribute::HERE => $asking ?? $entity->jurisdiction()->first() ?? self::onTheRegister($entity->country_code),
            EntityAttribute::IN_A_STATE => self::onTheRegister($input['state'] ?? null),
            EntityAttribute::IN_A_COUNTRY => self::onTheRegister($input['country'] ?? null),
            default => null,
        }, $input['country'] ?? null, $entity);
    }

    /**
     * The same of a statement that the company has none of something.
     *
     * @param  array<string, mixed>  $value  a recorded fact of the kind that says so
     */
    public static function stated(array $value, LegalEntity $entity): self
    {
        $where = match ($value['where'] ?? null) {
            EntityAttribute::ANYWHERE => EntityAttribute::ANYWHERE,
            EntityAttribute::ABROAD => EntityAttribute::ABROAD,
            default => ($value['jurisdiction_code'] ?? null) === null ? EntityAttribute::IN_A_COUNTRY : EntityAttribute::IN_A_STATE,
        };

        return self::at($where, match ($where) {
            EntityAttribute::IN_A_STATE => self::onTheRegister($value['jurisdiction_code'] ?? null),
            EntityAttribute::IN_A_COUNTRY => self::onTheRegister($value['country'] ?? null),
            default => null,
        }, $value['country'] ?? null, $entity);
    }

    /**
     * Whether something recorded for this place lies where it is asked about. Null where the record
     * names only what lies around it, or no place at all.
     */
    public function holds(?string $code, ?string $country): ?bool
    {
        $country = self::letters($country);
        $code = $code ?? $country;

        return match (true) {
            $this->where === EntityAttribute::ANYWHERE => true,
            $code === null => null,
            $this->where === EntityAttribute::ABROAD => $country === null || $this->home === null ? null : $country !== $this->home,
            $this->where === EntityAttribute::IN_A_COUNTRY => $country === null ? null : $country === $this->country,
            $this->at === null => null,
            $this->at->stepsUpTo($code) === 0, $this->at->contains($code) => true,
            $this->at->stepsUpTo($code) !== null => null,
            default => false,
        };
    }

    /** Whether everything that is asked lies inside this, so that what is said of all of it answers. */
    public function covers(self $asked): bool
    {
        return match ($this->where) {
            EntityAttribute::ANYWHERE => true,
            EntityAttribute::ABROAD => $asked->where === EntityAttribute::ABROAD
                || ($asked->country !== null && $this->home !== null && $asked->country !== $this->home),
            EntityAttribute::IN_A_COUNTRY => $this->country !== null && $asked->country === $this->country,
            default => $this->at !== null && $asked->where !== EntityAttribute::IN_A_COUNTRY
                && $asked->at?->stepsUpTo($this->at->code()) !== null,
        };
    }

    private static function at(string $where, Jurisdiction|LegalRuleVersion|null $place, mixed $country, LegalEntity $entity): self
    {
        $at = $place === null ? null : RulePlace::of($place);

        return new self($where, $at, self::letters($at->country ?? $country), self::letters($entity->country_code));
    }

    private static function onTheRegister(mixed $code): ?Jurisdiction
    {
        return is_string($code) && trim($code) !== '' ? Jurisdiction::query()->where('code', mb_strtoupper(trim($code)))->first() : null;
    }

    private static function letters(mixed $country): ?string
    {
        return is_string($country) && trim($country) !== '' ? mb_strtoupper(trim($country)) : null;
    }
}
