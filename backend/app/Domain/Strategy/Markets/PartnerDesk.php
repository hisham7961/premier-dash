<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyPartner;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Those a company could buy from, sell through or work with. They stand in the one book of everybody outside; here is
 * how far each would do. Nobody is written to, and nobody is authorised, exclusive or vetted without a paper.
 */
final readonly class PartnerDesk
{
    public const MODEL = 'markets.partner_fit';

    public const WEIGHTS = ['place' => '30', 'range' => '30', 'settled' => '40'];

    public const LEAST_COVERAGE = '40';

    public const ROLES = [PartyRole::SUPPLIER, PartyRole::MANUFACTURER, PartyRole::DISTRIBUTOR, PartyRole::PARTNER, PartyRole::RESELLER, PartyRole::MARKETPLACE];

    public const CONTACTS = ['form', 'email', 'phone', 'page'];

    public function __construct(private PartyBook $parties, private ScoreDesk $scores, private AuditLogger $audit, private EntityClock $clock) {}

    /** @return Builder<StrategyParty> everybody with one of these roles who was not merged into another */
    public static function all(): Builder
    {
        return StrategyParty::query()->where('state', '!=', StrategyParty::MERGED)->whereHas('roles', static fn (Builder $role): Builder => $role->whereIn('role', self::ROLES));
    }

    /**
     * @param  array<string, mixed>  $says  name, name_ar, role, why, address, markets
     * @return StrategyParty|Said the party, or why it is left out
     */
    public function name(Knowledge $who, array $says, User $by): StrategyParty|Said
    {
        $draft = new PartyDraft(
            $says['name'], MarketBook::BY_A_PERSON, [$says['role'] => [Said::of('strategy_markets.in_words', ['words' => $says['why']])]],
            Confidence::of(Confidence::MEDIUM, Said::of('strategy_markets.partners.named_by_a_person')), nameAr: $says['name_ar'] ?? null, address: $says['address'] ?? null, markets: $says['markets'] ?? [],
        );

        return DB::transaction(function () use ($who, $draft, $by): StrategyParty|Said {
            $party = $this->parties->suggest($who, $draft);

            if ($party === null) {
                return $this->parties->whyLeftOut($who, $draft) ?? Said::of('strategy_markets.partners.left_out');
            }

            $this->sheet($party);
            $this->audit->log('strategy.partner.named', $party, [], actor: $by);

            return $party;
        });
    }

    /** @param  array<string, mixed>  $says  handles, channels, capacity, risks, note, contact and where it was shown */
    public function describe(Knowledge $who, StrategyParty $party, array $says, User $by): void
    {
        DB::transaction(function () use ($who, $party, $says, $by): void {
            $sheet = $this->sheet($party);
            $before = $sheet->getAttributes();
            $sheet->fill([...$says, 'changed_by' => $by->id])->save();
            // That it changed is written down, and not who can be reached how.
            $this->audit->logChange('strategy.partner.described', $sheet, $before, $by, unsaid: ['contact', 'contact_page', 'note', 'capacity', 'handles', 'channels', 'risks']);
            $this->keepTheFit($who, $party);
        });
    }

    /**
     * @param  array<string, mixed>  $says  answer, note, evidence_id, valid_until
     * @return StrategyPartnerCheck|list<string>
     */
    public function answer(Knowledge $who, StrategyParty $party, string $point, array $says, User $by): StrategyPartnerCheck|array
    {
        $proof = isset($says['evidence_id']) ? StrategyEvidence::query()->find($says['evidence_id']) : null;
        $isProof = in_array($proof?->kind, [EvidenceKind::DOCUMENT, EvidenceKind::LEGAL_REFERENCE, EvidenceKind::PUBLIC_OBSERVATION], true);
        $problems = array_keys(array_filter([
            'paper_not_found' => isset($says['evidence_id']) && ! $isProof,
            'yes_needs_a_paper' => $says['answer'] === 'yes' && in_array($point, StrategyPartnerCheck::PROVEN, true) && ! isset($says['evidence_id']),
            // What a business says of itself on its own page is not an agreement with us.
            'agreement_is_a_paper' => $says['answer'] === 'yes' && $point === 'agreement' && $isProof && $proof->kind === EvidenceKind::PUBLIC_OBSERVATION,
        ]));

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($who, $party, $point, $says, $by, $proof): StrategyPartnerCheck {
            $check = StrategyPartnerCheck::query()->whateverItNeeds()->firstOrNew(['strategy_party_id' => $party->id, 'point' => $point], ['legal_entity_id' => $party->legal_entity_id]);
            $was = $check->answer;
            $check->fill([
                'answer' => $says['answer'], 'note' => $says['note'] ?? null, 'strategy_evidence_id' => $proof?->id, 'valid_until' => $says['valid_until'] ?? null, 'answered_by' => $by->id,
                'needs' => array_values(array_unique([...($party->needs ?? []), ...($proof->needs ?? [])])),
            ])->save();
            $this->audit->log('strategy.partner.checked', $check, ['point' => $point, 'answer' => ['from' => $was, 'to' => $check->answer]], actor: $by);
            $this->keepTheFit($who, $party);

            return $check;
        });
    }

    /** How far somebody would do: where they work, what they handle, and what is settled about them. */
    public function fit(Knowledge $who, StrategyParty $party): Score
    {
        $sheet = StrategyPartner::query()->where('strategy_party_id', $party->id)->first();
        $checks = StrategyPartnerCheck::query()->where('strategy_party_id', $party->id)->get()->keyBy('point');
        $wanted = StrategyMarket::query()->where('state', StrategyMarket::FOLLOWED)->whereNotNull('country')->distinct()->pluck('country')->all();
        $offers = OfferAtHand::of($who);
        $handled = array_filter($offers, static fn (OfferAtHand $one): bool => SameThing::isOneOf($one->names(), $sheet->handles ?? []));

        return $this->scores->work(self::MODEL, [
            'place' => match (true) {
                $wanted === [] => Said::of('strategy_markets.partners.no_market_followed'),
                $party->markets === [] => Said::of('strategy_markets.partners.place_not_known'),
                default => self::share(count(array_intersect($wanted, $party->markets)), count($wanted)),
            },
            'range' => match (true) {
                $offers === [] => Said::of('strategy_markets.not_compared.no_offer'),
                ($sheet->handles ?? []) === [] => Said::of('strategy_markets.partners.range_not_known'),
                default => self::share(count($handled), count($offers)),
            },
            'settled' => self::settled($checks, $this->clock->today($who->company)->toDateString()),
        ], $who->company, array_values(array_filter([
            $checks->get('authority')?->answer === 'no' ? Said::of('strategy_markets.partners.may_not_speak_for_it') : null,
            $checks->get('no_conflict')?->answer === 'no' ? Said::of('strategy_markets.partners.has_a_conflict') : null,
        ])));
    }

    /** Every point has its row on the sheet, answered or not. A paper that has run out settles nothing. */
    public static function isInForce(StrategyPartnerCheck $check, string $today): bool
    {
        return $check->valid_until === null || $check->valid_until->toDateString() >= $today;
    }

    /**
     * Two parties turned out to be one. What was written about the one that goes fills what is not known of the one
     * that stays, and where both have an answer the later one counts. What does not count is left where it stood.
     */
    public function carryOver(Knowledge $who, StrategyParty $goes, StrategyParty $stays): void
    {
        DB::transaction(function () use ($who, $goes, $stays): void {
            $theirs = StrategyPartner::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->first();
            $checks = StrategyPartnerCheck::query()->whateverItNeeds()->where('strategy_party_id', $goes->id)->get();

            if ($theirs === null && $checks->isEmpty()) {
                return;
            }

            $sheet = $this->sheet($stays);

            if ($theirs !== null) {
                foreach (['handles', 'channels', 'risks'] as $list) {
                    $sheet->{$list} = array_values(array_unique([...($sheet->{$list} ?? []), ...($theirs->{$list} ?? [])], SORT_REGULAR));
                }

                $sheet->fill(['capacity' => $sheet->capacity ?? $theirs->capacity, 'note' => $sheet->note ?? $theirs->note]);
                // A contact, its page and its day are one thing and come together.
                $sheet->contact_kind !== null || $sheet->fill($theirs->only(['contact_kind', 'contact', 'contact_page', 'contact_seen_on']));
                $sheet->fill(['needs' => self::both($sheet->needs, $theirs->needs)])->save();
            }

            foreach ($checks as $check) {
                $here = StrategyPartnerCheck::query()->whateverItNeeds()->where('strategy_party_id', $stays->id)->where('point', $check->point)->first();

                if ($here !== null && $here->answer !== 'unknown' && ($check->answer === 'unknown' || $here->updated_at->gte($check->updated_at))) {
                    continue;
                }

                ($here ?? new StrategyPartnerCheck(['legal_entity_id' => $stays->legal_entity_id, 'strategy_party_id' => $stays->id, 'point' => $check->point]))
                    ->fill([...$check->only(['answer', 'note', 'strategy_evidence_id', 'valid_until', 'answered_by']), 'needs' => self::both($here?->needs, $check->needs)])->save();
            }

            $this->keepTheFit($who, $stays);
        });
    }

    public function sheet(StrategyParty $party): StrategyPartner
    {
        return StrategyPartner::query()->whateverItNeeds()->createOrFirst(['strategy_party_id' => $party->id], ['legal_entity_id' => $party->legal_entity_id, 'needs' => $party->needs ?? []]);
    }

    /** @param  Collection<string, StrategyPartnerCheck>  $checks */
    private static function settled(Collection $checks, string $today): string|Said
    {
        $answered = $checks->filter(static fn (StrategyPartnerCheck $one): bool => $one->answer !== 'unknown' && self::isInForce($one, $today));

        // Out of every point and not of the answered ones: one yes is not a partner who was looked into.
        return $answered->isEmpty() ? Said::of('strategy_markets.partners.nothing_settled') : self::share($answered->where('answer', 'yes')->count(), count(StrategyPartnerCheck::POINTS));
    }

    private function keepTheFit(Knowledge $who, StrategyParty $party): void
    {
        $this->sheet($party)->forceFill(['score_id' => $this->scores->keep($this->fit($who, $party), $who, $party, $party->needs ?? [])->id])->save();
    }

    /**
     * @param  list<string>|null  $these
     * @param  list<string>|null  $those
     * @return list<string>
     */
    private static function both(?array $these, ?array $those): array
    {
        return array_values(array_unique([...($these ?? []), ...($those ?? [])]));
    }

    private static function share(int $of, int $all): string
    {
        return (string) BigDecimal::of(100 * $of)->dividedBy($all, 2, RoundingMode::HalfUp);
    }
}
