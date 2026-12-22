<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalRegistrationKind;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use Illuminate\Support\Collection;

/**
 * What was on record for one entity on one day, read once for everything that asks about it.
 */
final readonly class EntityOnADay
{
    /**
     * @param  Collection<int, LegalEntityFact>  $facts  in force that day, and stated or checked by a person
     * @param  Collection<int, LegalEntityFact>  $proposed  what a model read and nobody has confirmed
     * @param  list<LegalEntityEstablishment>  $places
     * @param  list<LegalEntityRegistration>  $registrations
     */
    private function __construct(
        public LegalEntity $entity,
        public string $date,
        public Collection $facts,
        public Collection $proposed,
        public array $places,
        public array $registrations,
        public int $linkedCompanies,
        public int $companiesToConfirm,
    ) {}

    public static function read(LegalEntity $entity, string $date): self
    {
        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->effectiveOn($date)
            ->whereNull('withdrawn_at')
            ->orderBy('fact_key')->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            // A plain list. What is made of these rows is often not rows any more.
            ->toBase();

        return new self(
            self::asItStood($entity, $date),
            $date,
            $facts->reject(static fn (LegalEntityFact $fact): bool => $fact->isProposal())->values(),
            $facts->filter(static fn (LegalEntityFact $fact): bool => $fact->isProposal() && $fact->superseded_by_id === null)->values(),
            PlaceRegister::openOn((int) $entity->id, $date),
            RegistrationRegister::inForceOn((int) $entity->id, $date),
            count(EntityBooks::verifiedCompanies($entity)),
            EntityBooks::proposedCompanyCount($entity),
        );
    }

    /** Who the entity was that day. A copy, so that a past name is never saved over the present one. */
    public static function asItStood(LegalEntity $entity, string $date): LegalEntity
    {
        $copy = clone $entity;
        $copy->forceFill(RecordHistory::differencesOn($entity, LegalEntityChange::IDENTITY, $date));

        return $copy->unsetRelation('jurisdiction');
    }

    /** @return Collection<int, LegalEntityFact> */
    public function ofKind(string $key): Collection
    {
        return $this->facts->where('fact_key', $key)->values();
    }

    /** @return list<LegalEntityRegistration> the ones with a tax authority */
    public function taxRegistrations(): array
    {
        return array_values(array_filter(
            $this->registrations,
            static fn (LegalEntityRegistration $row): bool => LegalRegistrationKind::isTax((string) $row->kind),
        ));
    }
}
