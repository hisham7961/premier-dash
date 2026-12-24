<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Support\RefusedInBoth;
use App\Jobs\Strategy\FollowJoinedParty;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Everybody outside that the center knows for one company, in one book, whichever piece found them.
 *
 * Two finds are one party by the same site, the same page on a network, or the same public number, and never by
 * a name. Where only the names agree both stay, and {@see self::mayBeTheSame()} lays them before a person.
 */
final readonly class PartyBook
{
    /** Numbers that mean something only inside a country. */
    private const OF_A_COUNTRY = ['register'];

    /** More reasons for one role would not be read. */
    private const MOST_REASONS = 12;

    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private EvidenceDesk $evidence) {}

    /**
     * Put somebody into the book as a suggestion, or give back the row that is them already, with what is new
     * about them added. What a person decided about them stays as it is.
     *
     * @return StrategyParty|null null where it is nobody outside, somebody the profile leaves out, or somebody in the book
     *                            whom whoever is asking may not read: {@see self::whyLeftOut()}
     */
    public function suggest(Knowledge $who, PartyDraft $draft): ?StrategyParty
    {
        if ($this->whyNobodyOutside($who, $draft) !== null) {
            return null;
        }

        $party = DB::transaction(function () use ($who, $draft): StrategyParty {
            self::oneAfterAnother((int) $who->company->id);
            $known = $this->samePartyAs($who, $draft);

            return $known === null ? $this->write($who, $draft) : $this->learn($known, $who, $draft);
        });

        return self::isOpen($party) ? $party : null;
    }

    /**
     * Why somebody who was found does not belong in the book, one of ours or left out by the profile, or that they
     * are in it on grounds that are not open to whoever is asking.
     */
    public function whyLeftOut(Knowledge $who, PartyDraft $draft): ?Said
    {
        $why = $this->whyNobodyOutside($who, $draft);

        if ($why !== null) {
            return $why;
        }

        $known = $this->samePartyAs($who, $draft);

        return $known === null || self::isOpen($known) || self::isKnownWithLess($known, $draft) ? null : Said::of('strategy_core.party_is_ours.withheld');
    }

    /**
     * The party of this company that a find is. Never by name alone. One that was merged is the one it was merged into.
     * It is found whatever its reader has to hold, so it is for writing and never for showing.
     */
    public function samePartyAs(Knowledge $who, PartyDraft $draft): ?StrategyParty
    {
        $place = $draft->place();
        $could = $this->book($who->company)->where(static function (Builder $any) use ($draft, $place): void {
            $any->whereRaw('lower(name) = lower(?)', [$draft->name]);

            foreach (array_filter([$place?->ownDomain() === null ? null : ['domain', $place->ownDomain()], $place === null ? null : ['address', 'https://'.$place->whole]]) as [$column, $value]) {
                $any->orWhere($column, $value);
            }

            foreach ($draft->identifiers as $kind => $number) {
                $any->orWhereRaw('jsonb_exists(identifiers, ?)', [$kind]);
            }
        })->orderBy('id')->get();

        foreach ([self::hasTheSameNumber(...), self::standsAtTheSamePlace(...), self::isTheSameFind(...)] as $isTheSame) {
            foreach ($could as $party) {
                if ($isTheSame($party, $draft)) {
                    return $this->theOneThatCounts($party);
                }
            }
        }

        return null;
    }

    /**
     * Rows of the book that may be the same party, for a person to look at: they share a name or a site, and
     * nothing proves it.
     *
     * @return list<array{party: StrategyParty, why: Said}>
     */
    public function mayBeTheSame(StrategyParty $party): array
    {
        $names = WhatIsOurs::folded([$party->name, $party->name_ar, ...$party->aliases]);

        return StrategyParty::query()->where('legal_entity_id', $party->legal_entity_id)->whereKeyNot($party->id)
            ->where('state', '!=', StrategyParty::MERGED)->orderBy('id')->get()
            ->map(static fn (StrategyParty $other): array => ['party' => $other, 'why' => match (true) {
                $party->domain !== null && $party->domain === $other->domain => Said::of('strategy_core.party_may_be.same_site'),
                array_intersect($names, WhatIsOurs::folded([$other->name, $other->name_ar, ...$other->aliases])) !== [] => Said::of('strategy_core.party_may_be.same_name'),
                default => null,
            }])->filter(static fn (array $one): bool => $one['why'] !== null)->values()->all();
    }

    /**
     * Which parties are another company this reader holds, by its registered name or number. Asked when they are
     * shown, because unattended work does not know whose the other companies are and must not tell.
     *
     * @param  iterable<StrategyParty>  $parties
     * @return array<int, LegalEntity> by the number of the party
     */
    public function companiesOf(User $reader, iterable $parties): array
    {
        $parties = collect($parties);

        return $parties->isEmpty() ? [] : $this->entities->runOverGranted($reader, static function () use ($parties): array {
            $found = [];

            foreach (LegalEntity::query()->orderBy('id')->get() as $company) {
                $its = WhatIsOurs::ofTheRegister($company);

                foreach ($parties as $party) {
                    if ((int) $party->legal_entity_id !== (int) $company->id && $its->isTheParty($party)) {
                        $found[(int) $party->id] ??= $company;
                    }
                }
            }

            return $found;
        });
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

    /**
     * Whom the approved profile leaves out, or calls its own, is followed no more, and is what they were before
     * once it no longer does. What a person decided about them stays written beside it.
     */
    public function goBy(Knowledge $who): void
    {
        DB::transaction(function () use ($who): void {
            self::oneAfterAnother((int) $who->company->id);
            $ours = WhatIsOurs::of($who);

            StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)
                ->where(static fn (Builder $any): Builder => $any->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED])->orWhereNotNull('left_out_from'))
                ->chunkById(500, function (iterable $parties) use ($who, $ours): void {
                    foreach ($parties as $party) {
                        $as = new PartyDraft($party->name, 'profile', [PartyRole::COMPETITOR => []], Confidence::fromKept($party->confidence), $party->name_ar, $party->address, $party->aliases, $party->identifiers, $party->markets);
                        $isLeftOut = $ours->whichIs($as) !== null || self::isExcluded($who, $as);

                        if ($isLeftOut === ($party->left_out_from !== null)) {
                            continue;
                        }

                        [$was, $is] = [$party->state, $isLeftOut ? StrategyParty::EXCLUDED : $party->left_out_from];
                        $party->forceFill(['state' => $is, 'left_out_from' => $isLeftOut ? $was : null])->save();
                        $this->audit->log('strategy.party.decided', $party, ['state' => ['from' => $was, 'to' => $is], 'profile_version' => $who->version]);
                    }
                });
        });
    }

    /** They are not what they were taken for. */
    public function reject(StrategyParty $party, User $by, string $reason): StrategyParty
    {
        return $this->decide($party, StrategyParty::REJECTED, $by, $reason);
    }

    /**
     * Two rows are one party. The second one stays, points at the first, and is not counted any more. What it is to
     * the company and the evidence of it are of the first from then on. What other pieces keep of it goes over in
     * the queue, all of it or nothing, and only then a {@see Change::PARTY} is told.
     */
    public function merge(StrategyParty $stays, StrategyParty $goes, User $by, string $reason): StrategyParty
    {
        if ((int) $stays->legal_entity_id !== (int) $goes->legal_entity_id || $stays->is($goes)) {
            throw new LogicException('Two parties of one company become one.');
        }

        return DB::transaction(function () use ($stays, $goes, $by, $reason): StrategyParty {
            self::oneAfterAnother((int) $stays->legal_entity_id);

            foreach (StrategyParty::query()->orderBy('id')->lockForUpdate()->findOrFail([$stays->id, $goes->id]) as $held) {
                self::countsStill($held);
            }

            $this->decide($goes, StrategyParty::MERGED, $by, $reason, $stays);
            $goes = $goes->fresh();
            $this->carryRolesOver($goes, $stays);
            $this->evidence->carryOver($goes, $stays);
            FollowJoinedParty::dispatch((int) $stays->legal_entity_id, (int) $goes->id);

            $names = array_filter([$goes->name, $goes->name_ar, ...$goes->aliases]);
            $stays->refresh()->fill([
                'aliases' => array_values(array_diff(array_unique([...$stays->aliases, ...$names]), [$stays->name, $stays->name_ar])),
                'identifiers' => $stays->identifiers + $goes->identifiers,
                'markets' => self::markets([...$stays->markets, ...$goes->markets]),
                // What the names and numbers of the other rested on still has to be held to read them.
                'needs' => array_values(array_unique([...$stays->needs, ...$goes->needs])),
            ])->save();
            self::askOfThoseThatWent($stays);

            return $stays;
        });
    }

    /** Whoever may not read the one there is reads of none of those it was made of, so that nothing says that there were two. */
    private static function askOfThoseThatWent(StrategyParty $stays): void
    {
        $into = [(int) $stays->id];

        while ($into !== []) {
            $went = StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $stays->legal_entity_id)->where('state', StrategyParty::MERGED)->whereIn('merged_into_id', $into)->orderBy('id')->get();
            $went->each(static fn (StrategyParty $one): bool => $one->update(['needs' => array_values(array_unique([...$one->needs, ...$stays->needs]))]));
            $into = $went->modelKeys();
        }
    }

    private function write(Knowledge $who, PartyDraft $draft): StrategyParty
    {
        $its = ['legal_entity_id' => $who->company->id, 'needs' => $draft->needs];
        $party = StrategyParty::query()->create($its + [
            'name' => $draft->name,
            'name_ar' => $draft->nameAr,
            'address' => self::addressOf($draft),
            'domain' => $draft->domain(),
            'aliases' => array_values($draft->aliases),
            'identifiers' => $draft->identifiers,
            'markets' => self::markets($draft->markets),
            'state' => StrategyParty::SUGGESTED,
            'found_by' => $draft->foundBy,
            'confidence' => self::howSure($who, $draft, [])->toKept(),
            'profile_version_id' => $who->versionId,
        ]);

        foreach ($draft->roles as $role => $why) {
            $party->roles()->create($its + ['role' => $role, 'why' => Said::allToKept($why)]);
        }

        return $party;
    }

    /**
     * Add what a find says beside what is known, and nothing at all to somebody a person turned down.
     *
     * The row says only what a reader who holds its `needs` may know. A find that takes more adds nothing but its
     * role, which has needs of its own. One that takes less makes them, and their role, known by what it says
     * itself: their name stays, and what only the finds before it said is not told without what those took.
     */
    private function learn(StrategyParty $party, Knowledge $who, PartyDraft $draft): StrategyParty
    {
        if (in_array($party->state, [StrategyParty::EXCLUDED, StrategyParty::REJECTED], true)) {
            return $party;
        }

        if (self::isKnownWithLess($party, $draft)) {
            $party->fill(['name_ar' => null, 'address' => null, 'domain' => null, 'aliases' => [], 'identifiers' => [], 'markets' => [], 'needs' => $draft->needs,
                'confidence' => self::howSure($who, $draft, [$party->name])->toKept()]);
        }

        if (array_diff($draft->needs, $party->needs) === []) {
            $this->addTo($party, $who, $draft);
        }

        foreach ($draft->roles as $role => $why) {
            $row = StrategyPartyRole::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('role', $role)->whereNull('market')->first();

            match (true) {
                $row === null => $party->roles()->create(['legal_entity_id' => $party->legal_entity_id, 'role' => $role, 'why' => Said::allToKept($why), 'needs' => $draft->needs]),
                $party->state === StrategyParty::SUGGESTED && self::takesLess($draft->needs, $row->needs) => $row->update(['why' => Said::allToKept($why), 'needs' => $draft->needs]),
                default => self::addReasons($row, Said::allToKept($why), $draft->needs),
            };
        }

        return $party;
    }

    private function addTo(StrategyParty $party, Knowledge $who, PartyDraft $draft): void
    {
        $known = WhatIsOurs::folded([$party->name, $party->name_ar, ...$party->aliases]);
        $names = array_filter([$draft->name, $draft->nameAr, ...$draft->aliases], static fn (?string $one): bool => array_diff(WhatIsOurs::folded([$one]), $known) !== []);
        $sure = self::howSure($who, $draft, [$party->name, $party->name_ar]);
        $isSurer = array_search($sure->level, Confidence::ALL, true) < array_search($party->confidence['level'], Confidence::ALL, true);

        $party->fill([
            'name_ar' => $party->name_ar ?? $draft->nameAr,
            'aliases' => array_values(array_unique([...$party->aliases, ...$names])),
            'identifiers' => $party->identifiers + $draft->identifiers,
            'markets' => self::markets([...$party->markets, ...$draft->markets]),
            'confidence' => $isSurer ? $sure->toKept() : $party->confidence,
            ...$party->address === null && $draft->place() !== null ? ['address' => self::addressOf($draft), 'domain' => $draft->domain()] : [],
        ])->save();
    }

    /**
     * A reason that takes a permission is not written where it would be read without one.
     *
     * @param  list<array<string, mixed>>  $why
     * @param  list<string>  $needs
     */
    private static function addReasons(StrategyPartyRole $row, array $why, array $needs): void
    {
        if (array_diff($needs, $row->needs) === []) {
            $row->update(['why' => array_slice(array_values(array_unique([...$row->why, ...$why], SORT_REGULAR)), 0, self::MOST_REASONS)]);
        }
    }

    /** What one was to the company, the other is from now on, for the same readers as before. */
    private function carryRolesOver(StrategyParty $goes, StrategyParty $stays): void
    {
        foreach (StrategyPartyRole::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->orderBy('id')->get() as $role) {
            $own = StrategyPartyRole::query()->whateverItNeeds()->where('strategy_party_id', $stays->id)->where('role', $role->role)
                ->whereRaw('market is not distinct from ?', [$role->market])->first();

            if ($own === null) {
                $own = $stays->roles()->create($role->only(['legal_entity_id', 'role', 'market', 'why', 'fit_score_id', 'needs']));
            } else {
                self::addReasons($own, $role->why, $role->needs);
            }

            $this->evidence->carryOver($role, $own);
        }
    }

    /**
     * Our name at an address or with a number of its own is a question for a person, however sure the find was.
     *
     * @param  list<string|null>  $names  by which they are known already
     */
    private static function howSure(Knowledge $who, PartyDraft $draft, array $names): Confidence
    {
        return WhatIsOurs::of($who)->hasTheNameOf([$draft->name, $draft->nameAr, ...$names])
            ? Confidence::of(Confidence::LOW, Said::of('strategy_core.party_is_ours.only_named_like_it'))
            : $draft->confidence;
    }

    /** Found again by a find that takes less than what they were known by, while nobody has decided about them. */
    private static function isKnownWithLess(StrategyParty $party, PartyDraft $draft): bool
    {
        return $party->state === StrategyParty::SUGGESTED && self::takesLess($draft->needs, $party->needs);
    }

    /**
     * @param  list<string>  $these
     * @param  list<string>  $those
     */
    private static function takesLess(array $these, array $those): bool
    {
        return array_diff($these, $those) === [] && array_diff($those, $these) !== [];
    }

    /** Whether whoever is asking may read them. */
    private static function isOpen(StrategyParty $party): bool
    {
        return StrategyParty::query()->whereKey($party->id)->exists();
    }

    /** Two that write into the book of one company at the same moment do it one after the other. */
    public static function oneAfterAnother(int $companyId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['strategy.parties.'.$companyId]);
    }

    /**
     * Whoever a party is at this moment, held until the transaction around it is over: nobody is joined with another in
     * between, and nothing of them goes over. To be asked first where something is about to be written of a party that
     * was looked up before. Whether its reader may see the one it leads to is asked as for any other.
     */
    public static function asItIsNow(StrategyParty $party): StrategyParty
    {
        self::oneAfterAnother((int) $party->legal_entity_id);
        $now = StrategyParty::whichCountsFor((int) $party->id);

        return $now === (int) $party->id ? $party : StrategyParty::query()->findOrFail($now);
    }

    /** What was joined to another party is decided about there. */
    private static function countsStill(StrategyParty $party): void
    {
        if ($party->state === StrategyParty::MERGED) {
            $why = Said::of('strategy_core.party_is_merged');

            throw new RefusedInBoth($why->in('en'), $why->in('ar'));
        }
    }

    private function whyNobodyOutside(Knowledge $who, PartyDraft $draft): ?Said
    {
        return WhatIsOurs::of($who)->whichIs($draft)
            ?? $this->whichOfTheReaders($who, $draft)
            ?? (self::isExcluded($who, $draft) ? Said::of('strategy_core.party_is_ours.excluded') : null);
    }

    /** One of the other companies of whoever is asking. Unattended there is nobody whose they could be. */
    private function whichOfTheReaders(Knowledge $who, PartyDraft $draft): ?Said
    {
        $reader = $this->entities->user();

        return $reader === null ? null : $this->entities->runOverGranted($reader, static function () use ($who, $draft): ?Said {
            foreach (LegalEntity::query()->whereKeyNot($who->company->id)->orderBy('id')->get() as $company) {
                if (WhatIsOurs::ofTheRegister($company)->whichIs($draft) !== null) {
                    return Said::of('strategy_core.party_is_ours.company', ['name' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]]);
                }
            }

            return null;
        });
    }

    private static function isExcluded(Knowledge $who, PartyDraft $draft): bool
    {
        $place = $draft->place();

        foreach ($who->exclusions() as $one) {
            [$kind, $name] = is_array($one->value) ? [$one->value['kind'] ?? null, (string) ($one->value['name'] ?? '')] : [null, ''];

            if (($kind === 'party' && array_intersect(WhatIsOurs::folded([$name]), WhatIsOurs::folded([$draft->name, $draft->nameAr, ...$draft->aliases])) !== [])
                || ($kind === 'domain' && $place !== null && PublicPlace::of($name)?->isTheSameAs($place) === true)) {
                return true;
            }
        }

        return false;
    }

    private static function hasTheSameNumber(StrategyParty $party, PartyDraft $draft): bool
    {
        foreach (array_intersect_key($draft->identifiers, $party->identifiers) as $kind => $number) {
            if (WhatIsOurs::number($number) === WhatIsOurs::number($party->identifiers[$kind])
                && (! in_array($kind, self::OF_A_COUNTRY, true) || array_intersect(self::markets($draft->markets), $party->markets) !== [])) {
                return true;
            }
        }

        return false;
    }

    /** Two firms may have one site between them, and their numbers tell them apart. */
    private static function standsAtTheSamePlace(StrategyParty $party, PartyDraft $draft): bool
    {
        $here = $draft->place();
        $there = PublicPlace::of($party->address);

        foreach (array_intersect_key($draft->identifiers, $party->identifiers) as $kind => $number) {
            if (WhatIsOurs::number($number) !== WhatIsOurs::number($party->identifiers[$kind])) {
                return false;
            }
        }

        return $here !== null && $there !== null && $here->isTheSameAs($there);
    }

    /** The same find a second time: it says nothing but a name and where, and says all of it as before. */
    private static function isTheSameFind(StrategyParty $party, PartyDraft $draft): bool
    {
        return $party->address === null && $draft->place() === null && $party->identifiers === [] && $draft->identifiers === []
            && WhatIsOurs::folded([$party->name]) === WhatIsOurs::folded([$draft->name])
            && self::markets($party->markets) === self::markets($draft->markets)
            && $party->found_by === $draft->foundBy;
    }

    /** The number of whoever a party is by now: its own, or that of the one it was joined with, however many steps on. */
    public function whoItIsNow(Knowledge $who, int $party): int
    {
        return (int) $this->theOneThatCounts($this->book($who->company)->findOrFail($party))->id;
    }

    private function theOneThatCounts(StrategyParty $party): StrategyParty
    {
        return $party->state !== StrategyParty::MERGED ? $party
            : StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $party->legal_entity_id)->findOrFail(StrategyParty::whichCountsFor((int) $party->id));
    }

    /** @return Builder<StrategyParty> whatever whoever finds them again may read */
    private function book(LegalEntity $company): Builder
    {
        return StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $company->id);
    }

    /** On a place many share the page is their name, so it is kept in the form it is compared in. */
    private static function addressOf(PartyDraft $draft): ?string
    {
        $place = $draft->place();

        return $place === null ? null : ($place->isShared ? 'https://'.$place->whole : trim((string) $draft->address));
    }

    /**
     * @param  list<string>  $markets
     * @return list<string>
     */
    private static function markets(array $markets): array
    {
        $markets = array_values(array_unique(array_map(strtoupper(...), $markets)));
        sort($markets);

        return $markets;
    }

    private function decide(StrategyParty $party, string $state, User $by, ?string $reason, ?StrategyParty $into = null): StrategyParty
    {
        return DB::transaction(function () use ($party, $state, $by, $reason, $into): StrategyParty {
            self::oneAfterAnother((int) $party->legal_entity_id);
            $held = StrategyParty::query()->lockForUpdate()->findOrFail($party->id);
            self::countsStill($held);
            $was = $held->state;

            $held->forceFill([
                'state' => $state, 'left_out_from' => null, 'merged_into_id' => $into?->id, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $reason,
            ])->save();

            $this->audit->log('strategy.party.decided', $held, ['state' => ['from' => $was, 'to' => $state]], actor: $by);

            return $held;
        });
    }
}
