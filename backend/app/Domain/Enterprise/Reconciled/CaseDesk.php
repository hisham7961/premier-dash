<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Reconciled;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Reconcile\ByHand;
use App\Domain\Fabric\Reconcile\MayRead;
use App\Domain\Fabric\Reconcile\SaidByASecond;
use App\Domain\Fabric\Reconcile\Side;
use App\Domain\Fabric\Reconcile\Sides;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\FabricCase;
use App\Models\FabricCaseStep;
use App\Models\FabricTie;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The cases of a company as somebody reads them, and one of them with both sides, its steps, what would close it and what rests on it. */
final readonly class CaseDesk
{
    /** What of the other side a person may still tie, as many as one can look through. */
    private const TO_CHOOSE = 8;

    private const SHOWN = 50;

    /** Which side is looked for by the kind of case and what it is about: its kind, and which end of the tie it would be. */
    private const LOOKS_FOR = [
        'payout_bank|payout' => ['movement', 'to'], 'payout_bank|movement' => ['payout', 'from'], 'invoice_payment|order' => ['charge', 'to'], 'invoice_payment|invoice' => ['charge', 'to'], 'cod|parcel' => ['payout', 'to'],
    ];

    /** The tables of what is looked for, with what of them is still money that came in or went out. */
    private const FREE = [
        'movement' => ['fabric_movements', "f.state = 'booked' and f.amount > 0"], 'payout' => ['fabric_payouts', "f.state not in ('failed', 'cancelled', 'planned')"], 'charge' => ['fabric_charges', "f.state in ('captured', 'partly_captured') and f.is_test is not true"],
    ];

    public function __construct(private EntityClock $clock, private ApprovalGate $gate, private DecisionRules $rules) {}

    /**
     * @param  array{kind?: string, state?: string, source?: int, currency?: string, least?: string, sort?: string}  $asked
     * @return Builder<FabricCase>
     */
    public function cases(User $reader, int $company, array $asked = []): Builder
    {
        $of = MayRead::among(FabricCase::query()->where('legal_entity_id', $company), $reader);
        $state = $asked['state'] ?? 'unsettled';
        $of->whereIn('state', $state === 'unsettled' ? FabricCase::UNSETTLED : ($state === 'open' ? [FabricCase::OPEN, FabricCase::REOPENED] : [$state]));

        foreach (['kind' => 'kind', 'source' => 'connect_source_id', 'currency' => 'currency'] as $key => $column) {
            isset($asked[$key]) && $of->where($column, $asked[$key]);
        }

        isset($asked['least']) && $of->whereRaw('abs(difference) >= ?::numeric', [$asked['least']]);

        return match ($asked['sort'] ?? 'amount') {
            'age' => $of->orderBy('on_day')->orderBy('id'),
            'moved' => $of->orderByDesc('moved_at')->orderByDesc('id'),
            default => $of->orderByRaw('abs(difference) desc')->orderBy('id'),
        };
    }

    /** @return array<string, mixed> how many of each kind there are, and what is open in each currency, which are never added */
    public function counts(User $reader, int $company): array
    {
        $rows = $this->cases($reader, $company)->reorder()->toBase()->groupBy('kind', 'currency')->selectRaw("kind, currency, count(*) as counted, count(*) filter (where state <> 'explained') as open, coalesce(sum(abs(difference)) filter (where state <> 'explained'), 0) as amount")->get();

        return [
            'kinds' => array_map(static fn (string $kind): array => MoneySaid::word('kinds', $kind) + ['count' => (int) $rows->where('kind', $kind)->sum('counted'), 'open' => (int) $rows->where('kind', $kind)->sum('open')], MayRead::kinds($reader)),
            'open' => $rows->where('open', '>', 0)->groupBy('currency')->sortKeys()->map(static fn ($some, string $currency): array => ['count' => (int) $some->sum('open'), 'amount' => MoneySaid::amount($some->reduce(static fn (string $sum, object $one): string => (string) BigDecimal::of($sum)->plus($one->amount), '0'), $currency)])->values()->all(),
            'explained' => (int) $rows->sum('counted') - (int) $rows->sum('open'),
        ];
    }

    /**
     * @param  list<FabricCase>  $cases
     * @return list<array<string, mixed>>
     */
    public function told(LegalEntity $company, array $cases): array
    {
        $about = array_map(static fn (FabricCase $one): Reference => $one->about(), $cases);
        [$sides, $places, $today] = [Sides::read((int) $company->id, array_filter($about, static fn (Reference $one): bool => ! str_starts_with($one->key, FabricCase::OF_A_DAY))), MoneySaid::places((int) $company->id, $about), $this->clock->today($company)];
        $waiting = Approval::query()->pending()->where('subject_type', ByHand::CASES)->whereIn('subject_id', array_column($cases, 'id'))->pluck('id', 'subject_id');

        return array_map(static function (FabricCase $one) use ($sides, $places, $today, $waiting): array {
            $day = substr((string) $one->getRawOriginal('on_day'), 0, 10);

            return [
                'id' => (int) $one->id, 'lock_version' => (int) $one->lock_version, 'kind' => MoneySaid::word('kinds', $one->kind), 'state' => MoneySaid::word('states', $one->state), 'reason' => MoneySaid::word('reasons', $one->reason),
                'about' => ['kind' => MoneySaid::word('sides', $one->about_kind), 'place' => $places[$one->about_origin] ?? null, 'name' => $one->isOfADay() ? null : $sides[MoneySaid::ref($one->about())]->name ?? $one->about_key, 'origin' => $one->about_origin, 'key' => $one->isOfADay() ? null : $one->about_key, 'day' => $day, 'number' => (int) $one->counted],
                'expected' => MoneySaid::amount($one->expected, $one->currency), 'observed' => MoneySaid::amount($one->observed, $one->currency), 'difference' => MoneySaid::amount($one->difference, $one->currency),
                'days' => (int) CarbonImmutable::parse($day)->diffInDays($today->toDateString()), 'due_on' => $one->due_on?->toDateString(), 'waits_for_a_second' => $waiting->has($one->id),
            ];
        }, $cases);
    }

    /** @return array<string, mixed> */
    public function one(User $reader, LegalEntity $company, FabricCase $case): array
    {
        $about = $case->about();
        $ties = $case->isOfADay() ? [] : $this->ties($case, self::SHOWN + 1);
        $sides = Sides::read((int) $company->id, [$about, ...array_merge(...array_map(static fn (FabricTie $one): array => [$one->from(), $one->to()], $ties))]);
        $choices = $this->toChoose($reader, $case, $sides[MoneySaid::ref($about)] ?? null);
        $places = MoneySaid::places((int) $company->id, [$about, ...array_merge(...array_map(static fn (FabricTie $one): array => [$one->from(), $one->to()], $ties)), ...array_column($choices, 'of')]);
        $request = $this->request($reader, $case, $ties);
        $steps = $case->steps()->with(['madeBy' => static fn ($by) => $by->withTrashed()])->orderByDesc('id')->limit(self::SHOWN)->get();
        $evidence = $case->evidence ?? [];

        return $this->told($company, [$case])[0] + [
            'side' => $case->isOfADay() ? null : MoneySaid::side($reader, $about, $sides[MoneySaid::ref($about)] ?? null, $places),
            'tolerance' => MoneySaid::amount($case->tolerance, $case->currency), 'tolerance_version' => $case->caseRule?->version,
            'parts' => array_map(static fn (array $one): array => MoneySaid::word('parts', $one['code']) + ['amount' => MoneySaid::amount((string) $one['amount'], $case->currency)], $case->parts ?? []),
            'way' => array_map(static fn (array $one): array => MoneySaid::word('parts', $one['code']) + ['amount' => MoneySaid::amount((string) $one['amount'], $case->currency)], $evidence['way'] ?? []),
            'gross' => MoneySaid::amount(isset($evidence['gross']) ? (string) $evidence['gross'] : null, $case->currency),
            'notes' => $this->notes($evidence), 'closes' => $this->whatCloses($case, $evidence),
            'ties' => array_map(static fn (FabricTie $one): array => MoneySaid::tie($reader, $one, $sides, $places), array_slice($ties, 0, self::SHOWN)), 'more_ties' => count($ties) > self::SHOWN,
            'rests' => $this->rests($case),
            'choices' => array_map(static fn (array $one): array => MoneySaid::side($reader, $one['of'], $one['side'], $places) + ['end' => $one['end']], $choices),
            'steps' => $steps->map(static fn (FabricCaseStep $one): array => [
                'id' => (int) $one->id, 'what' => MoneySaid::word('steps', $one->what), 'reason' => $one->reason === null ? null : MoneySaid::word('reasons', $one->reason), 'at' => $one->made_at?->toIso8601String(), 'by' => $one->madeBy?->name, 'why' => $one->why,
                'expected' => MoneySaid::amount($one->expected, $case->currency), 'observed' => MoneySaid::amount($one->observed, $case->currency),
            ])->all(),
            'accepted' => $case->state === FabricCase::ACCEPTED ? ['by' => $case->acceptedBy()->withTrashed()->first()?->name, 'at' => $case->closed_at?->toIso8601String(), 'why' => $case->why] : null,
            'request' => $request === null ? null : $this->requestTold($reader, $request),
            'may' => ['decide' => $reader->hasPermission(Permissions::ENTERPRISE_RECONCILE)],
        ];
    }

    /** Whether somebody is told that this waits for a yes: a request about a case or a tie is read by whoever may read its money. */
    public function isToldTo(User $reader, Approval $one): bool
    {
        return $this->rules->toldOnlyToSome((string) $one->operation)?->isKeptFrom($one, $reader) !== true;
    }

    /** @return array<string, mixed> what waits for a second person, for whoever may read it */
    public function requestTold(User $reader, Approval $one): array
    {
        $mayAnswer = $this->gate->mayAnswer($reader, $one);

        return [
            'id' => (int) $one->id, 'what' => MoneySaid::word('asks', str_replace(['enterprise.', '.'], ['', '_'], (string) $one->operation)), 'status' => $one->status, 'by' => $one->requester()->withTrashed()->first()?->name, 'at' => $one->requested_at?->toIso8601String(), 'why' => $one->payload['why'] ?? null,
            'yes' => $one->payload['is_so'] ?? true, 'digest' => $mayAnswer ? $one->payload_digest : null, 'may_answer' => $mayAnswer, 'is_mine' => (int) $one->requested_by === (int) $reader->id,
        ];
    }

    /** @return list<FabricTie> what stands or is asked at the side the case is about */
    private function ties(FabricCase $case, int $most): array
    {
        $others = match ($case->kind) {
            FabricCase::ORDER_INVOICE => ['invoice', 'refund'], FabricCase::INVOICE_PAYMENT => ['charge', 'order'], FabricCase::PAYOUT_BANK => ['movement', 'payout'], FabricCase::PAYMENT_PAYOUT, FabricCase::FEE => ['charge', 'refund', 'dispute', 'parcel', 'order'],
            FabricCase::REFUND => ['charge', 'return', 'refund'], FabricCase::COD => ['payout', 'order'], default => ['freight', 'supply'],
        };

        return FabricTie::query()->where('legal_entity_id', $case->legal_entity_id)->whereNull('valid_to')->whereIn('state', [FabricTie::TIED, FabricTie::PROPOSED])->where(static function (Builder $either) use ($case, $others): void {
            foreach ([['from', 'to'], ['to', 'from']] as [$here, $there]) {
                $either->orWhere(static fn (Builder $one): Builder => $one->where($here.'_kind', $case->about_kind)->where($here.'_origin', $case->about_origin)->where($here.'_key', $case->about_key)->whereIn($there.'_kind', $others));
            }
        })->with(['decidedBy' => static fn ($by) => $by->withTrashed()])->orderByRaw("state = 'proposed' desc, abs(amount) desc nulls last")->orderBy('id')->limit($most)->get()->all();
    }

    /**
     * What nothing is tied to and could be the other side: of the same currency, not long before and not long after,
     * those closest by amount first. Offered to look at, and nothing says it is one of them.
     *
     * @return list<array{of: Reference, side: Side, end: string}>
     */
    private function toChoose(User $reader, FabricCase $case, ?Side $about): array
    {
        [$kind, $end] = self::LOOKS_FOR[$case->kind.'|'.$case->about_kind] ?? [null, null];

        if ($kind === null || $case->isOfADay() || $about === null || ! in_array($case->state, FabricCase::UNSETTLED, true) || ! $reader->hasPermission(Permissions::ENTERPRISE_RECONCILE) || ! MayRead::side($reader, new Reference($kind, 'source:1', '-'))) {
            return [];
        }

        [$table, $counts] = self::FREE[$kind];
        [$from, $to] = $end === 'to' ? [10, 60] : [60, 10];
        $rows = DB::select("select f.connect_source_id, f.key from {$table} f where f.legal_entity_id = :c and f.currency = :currency and f.gone_at is null and {$counts} and f.on_day between :day::date - {$from} and :day::date + {$to}
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = :c and t.{$end}_kind = '{$kind}' and t.{$end}_origin = 'source:' || f.connect_source_id and t.{$end}_key = f.key and t.valid_to is null and t.state = 'tied' and t.".($end === 'to' ? 'from' : 'to').'_kind = :about)
            order by abs(abs(f.amount) - abs(:amount::numeric)), abs(f.on_day - :day::date), f.id limit '.self::TO_CHOOSE, ['c' => $case->legal_entity_id, 'currency' => trim($case->currency), 'day' => $about->day, 'about' => $case->about_kind, 'amount' => $case->difference]);
        $refs = array_map(static fn (object $one): Reference => new Reference($kind, 'source:'.$one->connect_source_id, $one->key), $rows);
        $sides = Sides::read((int) $case->legal_entity_id, $refs);

        return array_values(array_filter(array_map(static fn (Reference $one): ?array => isset($sides[MoneySaid::ref($one)]) ? ['of' => $one, 'side' => $sides[MoneySaid::ref($one)], 'end' => $end] : null, $refs)));
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return list<Said>
     */
    private function notes(array $evidence): array
    {
        $said = array_map(static fn (string $one): Said => Said::of(MoneySaid::WORDS.'limits.'.$one), $evidence['limits'] ?? []);

        foreach (['usual_days', 'pending', 'reversed', 'asked', 'not_here', 'payments', 'movements'] as $key) {
            if (isset($evidence[$key]) && (int) $evidence[$key] > 0) {
                $said[] = Said::of(MoneySaid::WORDS.'notes.'.$key, ['count' => (int) $evidence[$key]]);
            }
        }

        return $said;
    }

    /** @param  array<string, mixed>  $evidence */
    private function whatCloses(FabricCase $case, array $evidence): ?Said
    {
        if (! in_array($case->state, FabricCase::UNSETTLED, true)) {
            return null;
        }

        $limit = $evidence['limits'][0] ?? null;

        return match (true) {
            $limit === 'not_read_that_far' || $limit === 'no_bank_is_connected' => Said::of(MoneySaid::WORDS.'closes.'.$limit),
            ($evidence['asked'] ?? 0) > 0 => Said::of(MoneySaid::WORDS.'closes.asked'),
            default => Said::of(MoneySaid::WORDS.'closes.'.$case->kind),
        };
    }

    /** @return list<Said> which orders and payments hang on it */
    private function rests(FabricCase $case): array
    {
        if ($case->isOfADay()) {
            return $case->counted > 1 ? [Said::of(MoneySaid::WORDS.'rests.facts', ['count' => (int) $case->counted])] : [];
        }

        $up = DB::select("with recursive up (kind, origin, key, depth) as (
                select ?::varchar, ?::varchar, ?::varchar, 0
                union select t.from_kind, t.from_origin, t.from_key, up.depth + 1 from up join fabric_ties t on t.legal_entity_id = ? and t.to_origin = up.origin and t.to_key = up.key and t.to_kind = up.kind and t.state = 'tied' and t.valid_to is null where up.depth < 4
            ) select kind, count(distinct (origin, key)) as counted from up where depth > 0 group by kind", [$case->about_kind, $case->about_origin, $case->about_key, $case->legal_entity_id]);

        return array_values(array_map(static fn (object $one): Said => Said::of(MoneySaid::WORDS.'rests.'.$one->kind, ['count' => (int) $one->counted]), array_filter($up, static fn (object $one): bool => in_array($one->kind, ['order', 'charge', 'payout', 'parcel'], true))));
    }

    /** @param  list<FabricTie>  $ties */
    private function request(User $reader, FabricCase $case, array $ties): ?Approval
    {
        return Approval::query()->pending()->whereIn('operation', SaidByASecond::OPERATIONS)->where(static fn ($either) => $either->where(static fn ($one) => $one->where('subject_type', ByHand::CASES)->where('subject_id', $case->id))
            ->orWhere(static fn ($one) => $one->where('subject_type', ByHand::TIES)->whereIn('subject_id', array_column($ties, 'id'))))->where('legal_entity_id', $case->legal_entity_id)->orderBy('id')->get()->first(fn (Approval $one): bool => $this->isToldTo($reader, $one));
    }
}
