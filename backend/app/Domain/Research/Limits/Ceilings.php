<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\LegalEntityContext;
use App\Models\ResearchCeiling;
use App\Models\ResearchCeilingCompany;
use Illuminate\Support\Collection;

/**
 * Which ceilings over several companies bind one of them, and which companies stand under each.
 *
 * It is asked in the middle of the work of one company, so both answers go no further than the sum they are
 * for: a company that is refused learns that a common ceiling is reached, and not who else stands under it.
 */
final class Ceilings
{
    /** @return Collection<int, ResearchCeiling> in the order they are locked in, everywhere */
    public function over(int $legalEntityId): Collection
    {
        $under = app(LegalEntityContext::class)->runUnscoped(static fn () => ResearchCeilingCompany::query()->where('legal_entity_id', $legalEntityId)->pluck('research_ceiling_id'));

        return ResearchCeiling::query()->where('is_on', true)
            ->where(static fn ($ceilings) => $ceilings->where('reaches_all', true)->orWhereIn('id', $under))
            ->orderBy('id')->get();
    }

    /** @return list<int>|null null for one over every company */
    public function companiesUnder(ResearchCeiling $ceiling): ?array
    {
        return $ceiling->reaches_all ? null : app(LegalEntityContext::class)->runUnscoped(static fn (): array => ResearchCeilingCompany::query()
            ->where('research_ceiling_id', $ceiling->id)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all());
    }
}
