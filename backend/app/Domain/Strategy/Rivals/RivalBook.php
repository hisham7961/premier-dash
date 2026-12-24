<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalResponse;
use App\Models\StrategyRivalSighting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The competitors of one company: who is one, of which kind, and which of their public pages are looked at. */
final readonly class RivalBook
{
    /** More pages of one competitor would leave none for the others. */
    public const MOST_PAGES = 80;

    public function __construct(private PartyBook $parties, private AuditLogger $audit) {}

    /** @return Builder<StrategyParty> everybody who stands as a competitor in the book of the company in view */
    public static function all(): Builder
    {
        return StrategyParty::query()->whereHas('roles', static fn (Builder $role): Builder => $role->where('role', PartyRole::COMPETITOR));
    }

    /** @return Builder<StrategyParty> those that are looked at: neither turned down nor joined to another */
    public static function followed(): Builder
    {
        return self::all()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]);
    }

    /**
     * Somebody a person names. They are confirmed at once, because the person who names them has looked.
     *
     * @param  array{name: string, name_ar?: ?string, address?: ?string, markets?: list<string>, kind?: ?string, scope?: ?string, because?: ?string}  $says
     * @return StrategyParty|Said the party, or why it is none of the outside
     */
    public function name(Knowledge $who, array $says, User $by): StrategyParty|Said
    {
        $draft = new PartyDraft(
            $says['name'], 'person', [PartyRole::COMPETITOR => [Said::of('strategy_rivals.fit.named_by_a_person')]],
            Confidence::of(Confidence::HIGH, Said::of('strategy_rivals.fit.named_by_a_person')), $says['name_ar'] ?? null, $says['address'] ?? null, markets: $says['markets'] ?? [],
        );

        return DB::transaction(function () use ($who, $says, $by, $draft): StrategyParty|Said {
            $party = $this->parties->suggest($who, $draft);

            if ($party === null) {
                return $this->parties->whyLeftOut($who, $draft) ?? Said::of('strategy_core.party_is_ours.excluded');
            }

            if ($party->state !== StrategyParty::CONFIRMED) {
                $party = $this->parties->confirm($party, $by, $says['because'] ?? null);
            }

            $rival = $this->rival($who, $party);
            $rival->update(['scope' => $says['scope'] ?? $rival->scope]);

            if (($says['kind'] ?? null) !== null) {
                $this->sayKind($who, $party, $says['kind'], $says['because'] ?? null, $by);
            }

            if ($party->address !== null) {
                $this->follow($who, $party, $party->address, 'site', StrategyRivalPage::PERSON, $by);
            }

            return $party->refresh();
        });
    }

    public function rival(Knowledge $who, StrategyParty $party): StrategyRival
    {
        return StrategyRival::query()->whateverItNeeds()->createOrFirst(['strategy_party_id' => $party->id], ['legal_entity_id' => $who->company->id, 'needs' => $party->needs]);
    }

    /** What a person says of the kind of competitor stands until they say something else; null leaves it to what is worked out. */
    public function sayKind(Knowledge $who, StrategyParty $party, ?string $kind, ?string $because, User $by): StrategyRival
    {
        $rival = $this->rival($who, $party);
        $was = $rival->said_kind;
        $rival->update($kind === null
            ? ['said_kind' => null, 'said_because' => null, 'said_by' => null, 'said_at' => null]
            : ['said_kind' => $kind, 'said_because' => $because, 'said_by' => $by->id, 'said_at' => now()]);
        $this->audit->log('strategy.rival.kind_said', $rival, ['said_kind' => ['from' => $was, 'to' => $kind]], actor: $by);

        return $rival;
    }

    /** @param  array{tax?: string, shipping?: string, scope?: ?string}  $terms  on what terms their prices are shown, from now on */
    public function sayTerms(Knowledge $who, StrategyParty $party, array $terms, User $by): StrategyRival
    {
        $rival = $this->rival($who, $party);
        $was = $rival->only(['tax', 'shipping']);
        $rival->update($terms);
        $this->audit->log('strategy.rival.terms_said', $rival, ['tax' => ['from' => $was['tax'], 'to' => $rival->tax], 'shipping' => ['from' => $was['shipping'], 'to' => $rival->shipping]], actor: $by);

        return $rival;
    }

    /** @return StrategyRivalPage|null null where there are as many as are looked at */
    public function follow(Knowledge $who, StrategyParty $party, string $address, string $kind, string $foundBy, ?User $by = null): ?StrategyRivalPage
    {
        $address = self::written($address);
        $digest = hash('sha256', $address);
        $known = StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('address_digest', $digest)->first();

        if ($known !== null) {
            // A page a person stopped is not taken up again by a link that leads there.
            if ($by !== null) {
                $known->update(['is_followed' => true, 'kind' => $kind]);
            }

            return $known;
        }

        if (StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('is_followed', true)->count() >= self::MOST_PAGES) {
            return null;
        }

        return StrategyRivalPage::query()->createOrFirst(['strategy_party_id' => $party->id, 'address_digest' => $digest], [
            'legal_entity_id' => $who->company->id, 'address' => $address, 'kind' => $kind, 'found_by' => $foundBy, 'added_by' => $by?->id, 'needs' => $party->needs,
        ]);
    }

    /** Whether an address is one of the competitor's own, or a page of theirs on a network. */
    public static function isTheirs(StrategyParty $party, string $address): bool
    {
        $here = PublicPlace::of($address);
        $there = PublicPlace::of($party->address);

        return $here !== null && $there !== null && ($here->isTheSameAs($there) || (! $there->isShared && str_ends_with($here->host, '.'.$there->host)));
    }

    /** @param  'confirm'|'exclude'|'reject'|'merge'  $what */
    public function decide(StrategyParty $party, string $what, ?string $reason, User $by, ?StrategyParty $into = null): StrategyParty
    {
        return match ($what) {
            'confirm' => $this->parties->confirm($party, $by, $reason),
            'exclude' => $this->parties->exclude($party, $by, (string) $reason),
            'reject' => $this->parties->reject($party, $by, (string) $reason),
            'merge' => $this->join($party, $into ?? throw new LogicException('Joined to nobody.'), $by, (string) $reason),
        };
    }

    /** What was seen of the one that goes is from now on seen of the one that stays. */
    private function join(StrategyParty $goes, StrategyParty $stays, User $by, string $reason): StrategyParty
    {
        return DB::transaction(function () use ($goes, $stays, $by, $reason): StrategyParty {
            $joined = $this->parties->merge($stays, $goes, $by, $reason);
            $known = StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $stays->id)->pluck('address_digest');
            StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->whereIn('address_digest', $known)->update(['is_followed' => false]);
            StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->whereNotIn('address_digest', $known)->update(['strategy_party_id' => $stays->id]);

            foreach ([StrategyRivalItem::class, StrategyRivalSighting::class, StrategyRivalChange::class, StrategyRivalOutlook::class, StrategyRivalResponse::class] as $kept) {
                $kept::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->update(['strategy_party_id' => $stays->id]);
            }

            return $joined;
        });
    }

    private static function written(string $address): string
    {
        $address = trim($address);

        return preg_match('#^https?://#i', $address) === 1 ? (string) preg_replace('#^http://#i', 'https://', $address) : 'https://'.$address;
    }
}
