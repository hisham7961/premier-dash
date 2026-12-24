<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Markets\LawOfMarkets;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketLaw;
use App\Domain\Strategy\Markets\PartnerDesk;
use App\Domain\Strategy\Markets\PlaceBook;
use App\Domain\Strategy\Markets\SameThing;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Http\Requests\Strategy\Markets\AskMarketsRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Models\LegalEntity;
use App\Models\ResearchPageVersion;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketGap;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** What every address about markets begins with: who asks, what the company says of itself, and which record it is about. */
final readonly class MarketDesk
{
    public function __construct(
        private CompanyKnowledge $knowledge, private EntityClock $clock, private LawOfMarkets $law, private MarketBook $book, private PlaceBook $places, private EvidenceDesk $evidence,
    ) {}

    public function knows(LegalEntity $company, Request $request): Knowledge
    {
        return $this->knowledge->of($company)->without(self::reader($request));
    }

    public function today(LegalEntity $company): string
    {
        return $this->clock->today($company)->toDateString();
    }

    public function market(int $id): StrategyMarket
    {
        return StrategyMarket::query()->with(['place', 'parent.place', 'decidedBy'])->findOrFail($id);
    }

    public function entry(int $id): StrategyMarketEntry
    {
        return StrategyMarketEntry::query()->with(['market.place', 'newest.madeBy', 'startedBy', 'decidedBy'])->findOrFail($id);
    }

    public function gap(int $id): StrategyMarketGap
    {
        return StrategyMarketGap::query()->with(['market.place', 'decidedBy'])->findOrFail($id);
    }

    /** An address may name one that was joined with another since. It leads to the one there is, for whoever may read that one. */
    public function partner(int $id): StrategyParty
    {
        return PartnerDesk::all()->with(['roles', 'decidedBy'])->findOrFail(StrategyParty::whichCountsFor($id));
    }

    /**
     * What the compliance center holds of the places of a market, for whoever may read it.
     *
     * @param  \ArrayObject<string, LegalStanding>|null  $read  {@see LawOfMarkets::of()}
     */
    public function lawOf(Knowledge $who, StrategyMarket $market, ?string $activity = null, ?\ArrayObject $read = null): MarketLaw
    {
        return $this->law->of($who, $market, $activity, $read);
    }

    /**
     * @param  array<string, mixed>  $by  as {@see AskMarketsRequest} takes it
     * @return Collection<int, StrategyMarket> followed ones first, then the newest suggestions
     */
    public function narrowed(Knowledge $who, array $by): Collection
    {
        $offers = $who->offers();
        $keys = isset($by['offer_kind']) ? array_values(array_map(static fn ($one): string => $one->key, array_filter($offers, static fn ($one): bool => is_array($one->value) && ($one->value['kind'] ?? null) === $by['offer_kind']))) : null;
        $isOf = static fn (string $column): \Closure => static fn (Builder $query): Builder => $query->where($column, $by[$column === 'kind' ? 'kind' : 'state']);

        return StrategyMarket::query()->with(['place', 'parent.place', 'decidedBy'])
            ->when(isset($by['kind']), $isOf('kind'))->when(isset($by['state']), $isOf('state'))
            ->when(isset($by['markets']), static fn (Builder $query): Builder => $query->whereIn('id', $by['markets']))
            ->when(isset($by['buyers']), static fn (Builder $query): Builder => $query->whereIn('buyers', [$by['buyers'], 'both']))
            ->when(isset($by['model']), static fn (Builder $query): Builder => $query->whereJsonContains('models', $by['model']))
            ->when(isset($by['offer']), static fn (Builder $query): Builder => $query->where(static fn (Builder $any): Builder => $any->whereJsonContains('offer_keys', $by['offer'])->orWhereHas('facts', static fn (Builder $fact): Builder => $fact->where('offer_key', $by['offer']))))
            ->when($keys !== null, static fn (Builder $query): Builder => $query->where(static function (Builder $any) use ($keys): Builder {
                $any->whereRaw('1 = 0');

                foreach ($keys as $key) {
                    $any->orWhereJsonContains('offer_keys', $key);
                }

                return $any;
            }))
            ->orderByRaw("case state when 'followed' then 0 when 'suggested' then 1 when 'set_aside' then 2 else 3 end")->orderBy('id')->limit(500)->get()
            ->filter(fn (StrategyMarket $one): bool => (! isset($by['relation']) || $this->book->relation($who, $one) === $by['relation'])
                && (! isset($by['region']) || ($one->country !== null && $this->places->region($one->country)?->code === $by['region']))
                && (! isset($by['words']) || $this->isNamed($one, $by['words']))
                && (! isset($by['segment']) || (in_array($one->kind, [StrategyMarket::SEGMENT, StrategyMarket::NICHE], true) && $this->isNamed($one, $by['segment']))))->values();
    }

    /** @return array{rows: list<array<string, mixed>>, withheld: bool} */
    public function evidenceOf(Model $record, Request $request): array
    {
        $read = $this->evidence->of($record, self::reader($request));
        $versions = $read->rows->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->map(static fn ($one): mixed => $one->source['version_id'] ?? null)->filter()->unique()->all();

        return EvidenceAnswer::of($read, ResearchPageVersion::query()->with('page')->whereKey($versions)->get()
            ->mapWithKeys(static fn (ResearchPageVersion $one): array => [(int) $one->id => $one->page->canonical_address ?? $one->page->address])->all());
    }

    public static function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }

    private function isNamed(StrategyMarket $market, string $words): bool
    {
        $names = $this->book->nameOf($market);
        $folded = SameThing::fold($words);

        return $folded === '' || str_contains(SameThing::fold($names['en'].' '.$names['ar']), $folded);
    }
}
