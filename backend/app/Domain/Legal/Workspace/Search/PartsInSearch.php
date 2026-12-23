<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityStates;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which records of a part of the centre are searched while that part can be turned off.
 *
 * One that is off is not searched, as it is not in the menu. A register whose records stay open to be
 * read is searched all the same: what was filed is found whether or not anything more is filed here.
 */
final readonly class PartsInSearch
{
    /** Whose a kind of record is. A record says it by a column, and the law and the forms say it of nobody. */
    public const ENTITY = 'entity';

    public const COMPANY = 'company';

    public const NOBODY = 'nobody';

    /** A plan: about one entity, or about none. */
    public const ENTITY_OR_NOBODY = 'entity_or_nobody';

    public function __construct(
        private CapabilityStates $states,
        private LegalEntityContext $entities,
        private CompanyContext $companies,
    ) {}

    /**
     * A kind of record as it may be searched now, or null where its part of the centre is on for none
     * of those being looked at. Where it is off for some of them, theirs are not found.
     *
     * @param  array<string, mixed>  $kind
     * @return array<string, mixed>|null
     */
    public function searched(array $kind): ?array
    {
        $part = $kind['part'] ?? null;
        $of = $kind['of'] ?? self::ENTITY;
        unset($kind['part'], $kind['of']);

        if ($part === null || ! $this->states->isDecidedAnywhere($part)) {
            return $kind;
        }

        $awake = $of === self::COMPANY
            ? ($this->states->staysOpen($part) ? $this->companies->ids() : $this->states->awakeCompanies($part, $this->companies->ids()))
            : $this->entitiesOf($part);

        if ($awake === [] && ! $this->isThereForWhoeverHasNoEntity($part, $of)) {
            return null;
        }

        $asked = $kind['query'];
        $kind['query'] = static function (string $like) use ($asked, $of, $awake): ?Builder {
            $rows = $asked($like);

            return $rows === null ? null : match ($of) {
                self::NOBODY => $rows,
                self::COMPANY => $rows->whereIn('company_id', $awake),
                self::ENTITY_OR_NOBODY => $rows->where(static fn (Builder $about): Builder => $about->whereNull('legal_entity_id')->orWhereIn('legal_entity_id', $awake)),
                default => $rows->whereIn('legal_entity_id', $awake),
            };
        };

        return $kind;
    }

    /** @return list<int> the legal entities in view whose records of this part may be read */
    public function entitiesOf(string $part): array
    {
        return $this->states->readable($part, $this->entities->ids());
    }

    /** Somebody without an entity reads what is nobody's, where the part is on for the installation. */
    private function isThereForWhoeverHasNoEntity(string $part, string $of): bool
    {
        return in_array($of, [self::NOBODY, self::ENTITY_OR_NOBODY], true)
            && $this->entities->ids() === []
            && ($this->states->staysOpen($part) || $this->states->isOnEverywhere($part));
    }
}
