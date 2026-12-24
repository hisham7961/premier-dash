<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Domain\Support\Reading\Folded;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\StrategyParty;
use Illuminate\Support\Collection;

/**
 * Whether somebody who was found outside is the company itself: its site, its brand, its number.
 *
 * A brand the company only trades in is not its own, and its maker is somebody outside. A name alone says
 * that somebody is ours only where nothing else is known of them; with an address of its own it is a question
 * for a person.
 */
final readonly class WhatIsOurs
{
    /** What a person said or a record proves. What was only guessed calls nobody ours. */
    private const SURE = [Standing::VERIFIED_INTERNAL, Standing::OWNER_STATED];

    /**
     * @param  list<string>  $names  folded
     * @param  list<PublicPlace>  $places
     * @param  list<string>  $numbers  as {@see self::number()} writes them
     */
    private function __construct(private array $names, private array $places, private array $numbers) {}

    public static function of(Knowledge $who): self
    {
        $own = [
            ...array_filter($who->identity(), static fn (Statement $one): bool => str_ends_with($one->key, 'legal_name') || $one->key === 'name'),
            ...array_filter($who->brands(), static fn (Statement $one): bool => is_array($one->value) && in_array($one->value['role'] ?? null, ['owner', 'own_label'], true)),
        ];
        $keys = array_map(static fn (Statement $one): string => $one->key, $own);
        $own = [...$own, ...array_filter($who->aliases(), static fn (Statement $one): bool => is_array($one->value) && in_array($one->value['of'] ?? null, $keys, true))];

        return self::with(
            $who->company,
            array_merge(...array_map(self::namesIn(...), self::sure($own))),
            array_map(static fn (Statement $one): string => (string) ($one->value['address'] ?? ''), array_filter(self::sure($who->section(Section::ASSETS)), static fn (Statement $one): bool => is_array($one->value))),
        );
    }

    /** What the register of companies says of one, without its profile. */
    public static function ofTheRegister(LegalEntity $company): self
    {
        return self::with($company, [], []);
    }

    /** Which of ours a find is, or null where it is somebody else. */
    public function whichIs(PartyDraft $find): ?Said
    {
        $place = $find->place();

        return match (true) {
            $place !== null && array_filter($this->places, static fn (PublicPlace $ours): bool => $ours->isTheSameAs($place)) !== [] => Said::of('strategy_core.party_is_ours.address'),
            array_intersect(array_map(self::number(...), array_values($find->identifiers)), $this->numbers) !== [] => Said::of('strategy_core.party_is_ours.number'),
            $place === null && $find->identifiers === [] && $this->hasTheNameOf([$find->name, $find->nameAr]) => Said::of('strategy_core.party_is_ours.name'),
            default => null,
        };
    }

    /** @param  list<string|null>  $names */
    public function hasTheNameOf(array $names): bool
    {
        return array_intersect(self::folded($names), $this->names) !== [];
    }

    public function isTheParty(StrategyParty $party): bool
    {
        return array_intersect(array_map(self::number(...), array_values($party->identifiers)), $this->numbers) !== [] || $this->hasTheNameOf([$party->name, $party->name_ar]);
    }

    /**
     * @param  list<string|null>  $names
     * @return list<string>
     */
    public static function folded(array $names): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (?string $one): string => trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text((string) $one)))), $names,
        ))));
    }

    public static function number(string $number): string
    {
        return mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', Folded::text($number)));
    }

    /**
     * @param  list<string|null>  $names
     * @param  list<string>  $addresses
     */
    private static function with(LegalEntity $company, array $names, array $addresses): self
    {
        /** @var Collection<int, string> $numbers */
        $numbers = LegalEntityRegistration::query()->where('legal_entity_id', $company->id)->whereNotNull('number')->pluck('number')
            ->push($company->registration_number, $company->tax_identification_number)->filter();

        return new self(
            self::folded([$company->name, $company->name_ar, $company->short_name, ...$names]),
            array_values(array_filter(array_map(PublicPlace::of(...), $addresses))),
            $numbers->map(static fn (mixed $one): string => self::number((string) $one))->filter()->unique()->values()->all(),
        );
    }

    /**
     * @param  list<Statement>  $statements
     * @return list<Statement>
     */
    private static function sure(array $statements): array
    {
        return array_values(array_filter($statements, static fn (Statement $one): bool => in_array($one->standing, self::SURE, true)));
    }

    /** @return list<string|null> */
    private static function namesIn(Statement $one): array
    {
        return is_array($one->value) ? [$one->value['name'] ?? null, $one->value['name_ar'] ?? null] : [is_string($one->value) ? $one->value : null];
    }
}
