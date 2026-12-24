<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Everybody outside that the center knows for one company, in one book, whichever piece found them.
 *
 * Whether two finds are one party is not judged yet: {@see self::samePartyAs()} knows nobody again, and
 * each find becomes a suggestion of its own that a person decides on.
 */
final readonly class PartyBook
{
    public function __construct(private AuditLogger $audit) {}

    /** Put somebody into the book as a suggestion, or give back the row that is them already. */
    public function suggest(Knowledge $who, PartyDraft $draft): StrategyParty
    {
        return $this->samePartyAs($who, $draft) ?? DB::transaction(static function () use ($who, $draft): StrategyParty {
            $party = StrategyParty::query()->create([
                'legal_entity_id' => $who->company->id,
                'name' => $draft->name,
                'name_ar' => $draft->nameAr,
                'address' => $draft->address,
                'domain' => $draft->domain(),
                'aliases' => $draft->aliases,
                'identifiers' => $draft->identifiers,
                'markets' => $draft->markets,
                'state' => StrategyParty::SUGGESTED,
                'found_by' => $draft->foundBy,
                'confidence' => $draft->confidence->toKept(),
                'profile_version_id' => $who->versionId,
                'needs' => $draft->needs,
            ]);

            foreach ($draft->roles as $role => $why) {
                $party->roles()->create([
                    'legal_entity_id' => $who->company->id, 'role' => $role, 'why' => Said::allToKept($why), 'needs' => $draft->needs,
                ]);
            }

            return $party;
        });
    }

    /** The party of this company that a find is, by address, domain, identifier, alias and market together. Never by name alone. */
    public function samePartyAs(Knowledge $who, PartyDraft $draft): ?StrategyParty
    {
        return null;
    }

    public function confirm(StrategyParty $party, User $by, ?string $reason = null): StrategyParty
    {
        return $this->decide($party, StrategyParty::CONFIRMED, $by, $reason);
    }

    /** They are who they seem to be, and this company does not want to follow them. */
    public function exclude(StrategyParty $party, User $by, string $reason): StrategyParty
    {
        return $this->decide($party, StrategyParty::EXCLUDED, $by, $reason);
    }

    /** They are not what they were taken for. */
    public function reject(StrategyParty $party, User $by, string $reason): StrategyParty
    {
        return $this->decide($party, StrategyParty::REJECTED, $by, $reason);
    }

    /** Two rows are one party. The second one stays, points at the first, and is not counted any more. */
    public function merge(StrategyParty $stays, StrategyParty $goes, User $by, string $reason): StrategyParty
    {
        if ((int) $stays->legal_entity_id !== (int) $goes->legal_entity_id || $stays->is($goes) || $stays->state === StrategyParty::MERGED) {
            throw new LogicException('Two parties of one company become one, and the one that stays is a party.');
        }

        $this->decide($goes, StrategyParty::MERGED, $by, $reason, $stays);

        return $stays->refresh();
    }

    private function decide(StrategyParty $party, string $state, User $by, ?string $reason, ?StrategyParty $into = null): StrategyParty
    {
        return DB::transaction(function () use ($party, $state, $by, $reason, $into): StrategyParty {
            $held = StrategyParty::query()->lockForUpdate()->findOrFail($party->id);
            $was = $held->state;

            $held->forceFill([
                'state' => $state, 'merged_into_id' => $into?->id, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $reason,
            ])->save();

            $this->audit->log('strategy.party.decided', $held, ['state' => ['from' => $was, 'to' => $state]], actor: $by);

            return $held;
        });
    }
}
