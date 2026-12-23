<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\Dealings;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a rule that is not in force is told about a company, for the one person who asks.
 *
 * A rule in force is answered from the whole record and the same for everybody, because it says one
 * thing and two people agreed to it. A draft says whatever its writer has it say. Put to a company
 * whose books its reader may not open, its limit could be moved until the answer turns, and that
 * spells the turnover out. A draft that asks after a name would tell whether a shareholder bears it.
 * So a draft is told what its reader may read for themselves, and the rest is named as kept from them.
 */
final readonly class DraftEvidence
{
    /** Gaps that are the reader's and not the record's. */
    private const KEPT = ['not_every_company_of_this_entity_is_open_to_the_reader', Dealings::NOT_OPEN];

    public function __construct(private User $reader) {}

    /**
     * @param  array<string, mixed>  $declared  the version's `inputs`, as stored
     * @return array{0: array<string, mixed>, 1: list<string>} what it is told, and the inputs kept from this reader
     */
    public function for(LegalEntity $entity, array $declared, CarbonImmutable $asOf, LegalRuleVersion $asking): array
    {
        $open = array_filter($declared, fn (mixed $input): bool => ! is_array($input) || $this->mayRead($input, $entity));
        [$evidence, $gaps] = FactEvidence::gather($entity, $open, $asOf, derived: new DerivedFigures, place: $asking);

        return [$evidence, array_map(strval(...), [
            ...array_keys(array_diff_key($declared, $open)),
            ...array_keys(array_intersect($gaps, self::KEPT)),
        ])];
    }

    /**
     * Whether what an input asks is open to this reader where it is shown by itself.
     *
     * Who holds every company behind a figure, and who may see which side of the dealings, is asked
     * where those figures are worked out. Which tax it is registered for is told as its own register
     * tells it.
     *
     * @param  array<string, mixed>  $input
     */
    private function mayRead(array $input, LegalEntity $entity): bool
    {
        if (EntityAttribute::isProtected($input)) {
            return RegistrationDisclosure::visibleTo($this->reader)->opens((int) $entity->id, (string) ($input['registration'] ?? ''));
        }

        $figure = (string) ($input['derived_key'] ?? '');

        $costs = match (true) {
            ($input['source'] ?? null) === RuleInputs::FROM_FACT => LegalFactKey::isSensitive((string) ($input['fact_key'] ?? '')) ? Permissions::LEGAL_VIEW_SENSITIVE_PARTIES : null,
            ($input['source'] ?? null) !== RuleInputs::FROM_DERIVED, isset(DealingFigure::catalogue()[$figure]) => null,
            OwnershipFigure::exists($figure) => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            default => Permissions::FINANCE_VIEW,
        };

        return $costs === null || $this->reader->hasPermission($costs);
    }
}
