<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Fabric\Reconcile\Cases;
use App\Domain\Fabric\Reconcile\Tied;
use App\Domain\Fabric\Reconcile\Tying;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\FabricTie;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Orders, payments, payouts and movements of the companies of {@see EnterpriseWorld}, and what follows from them. All of it is invented. */
trait MoneyOnItsWay
{
    /** @param  array<string, mixed>  $as */
    private function ordered(ConnectSource $source, string $key, string $total, string $day, array $as = []): void
    {
        $this->takeIn($source, 'orders', [['key' => $key, 'number' => $key, 'placed_at' => $day.'T08:00:00Z', 'seen_at' => $day.'T08:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, ...$as]]);
    }

    /** @param  array<string, mixed>  $as */
    private function charged(ConnectSource $source, string $key, string $amount, string $day, array $as = []): void
    {
        $this->takeIn($source, 'charges', [['key' => $key, 'made_at' => $day.'T08:05:00Z', 'seen_at' => $day.'T08:05:00Z', 'state' => 'captured', 'amount' => $amount, 'captured' => $amount, 'currency' => 'KWD', ...$as]]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $items  kind, for what, amount and fee
     * @param  array<string, mixed>  $as
     */
    private function paidOut(ConnectSource $source, string $key, string $amount, string $day, array $items = [], array $as = []): void
    {
        $rows = array_map(static fn (array $one, int $at): array => ['key' => 'i'.$at, 'kind' => $one[0], 'for_key' => $one[1], 'amount' => $one[2], ...isset($one[3]) ? ['fee' => $one[3]] : []], $items, array_keys($items));
        $this->takeIn($source, 'payouts', [['key' => $key, 'state' => 'paid', 'made_on' => $day, 'seen_at' => $day.'T10:00:00Z', 'amount' => $amount, 'currency' => 'KWD', ...$as, ...$rows === [] ? [] : ['children' => ['payout_items' => $rows]]]]);
    }

    /** @param  array<string, mixed>  $as */
    private function moved(ConnectSource $bank, string $key, string $amount, string $day, ?string $says = null, array $as = []): void
    {
        $this->takeIn($bank, 'movements', [['key' => $key, 'state' => 'booked', 'booked_on' => $day, 'seen_at' => $day.'T12:00:00Z', 'amount' => $amount, 'currency' => 'KWD', 'kind' => 'transfer', 'about' => $says, ...$as]]);
    }

    private function tied(LegalEntity $company, string $from, string $to): Tied
    {
        return $this->unattended($company, fn (): Tied => app(Tying::class)->work((int) $company->id, new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to))));
    }

    /** Every source was asked for everything up to this moment, or up to a day. */
    private function allWasRead(?string $upTo = null, string $what = '*'): void
    {
        $until = $upTo === null ? CarbonImmutable::now() : CarbonImmutable::parse($upTo);
        $this->app->instance(TellsHowFarASourceGoes::class, new readonly class($until, $what) implements TellsHowFarASourceGoes
        {
            public function __construct(private CarbonImmutable $until, private string $what) {}

            public function of(int $source, string $dataset): Covered
            {
                return new Covered($source, $dataset, Covered::WHOLE, null, in_array($this->what, ['*', $dataset], true) ? $this->until : CarbonImmutable::now());
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                return ConnectSource::query()->withoutLegalEntityScope()->whereIn('legal_entity_id', $companies)->pluck('id')->map(fn (int $id): Covered => $this->of($id, (string) $dataset))->all();
            }
        });
    }

    /** The ties are worked out and then what does not agree. */
    private function reconciled(LegalEntity $company, string $from, string $to): void
    {
        $this->tied($company, $from, $to);
        $this->unattended($company, fn () => app(Cases::class)->look((int) $company->id, new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to))));
    }

    /**
     * What stands, in short: `order 1001 > charge p-1 | 300 KWD | tied`.
     *
     * @return list<string>
     */
    private function ties(LegalEntity $company, ?string $to = null): array
    {
        return FabricTie::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->whereNull('valid_to')->when($to !== null, static fn ($some) => $some->where('to_kind', $to))->orderBy('from_kind')->orderBy('from_origin')->orderBy('from_key')->orderBy('to_origin')->orderBy('to_key')->get()
            ->map(static fn (FabricTie $one): string => "{$one->from_kind} {$one->from_key} > {$one->to_kind} {$one->to_key} | ".($one->amount === null ? '-' : self::inPlain($one->amount).' '.$one->currency)." | {$one->state}")->all();
    }

    private function caseOf(LegalEntity $company, string $kind, string $key): ?FabricCase
    {
        return FabricCase::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->where('kind', $kind)->where('about_key', $key)->first();
    }

    /**
     * The cases of a company, in short: `payout_bank po-1 | 294 - 0 | explained: timing`.
     *
     * @return list<string>
     */
    private function cases(LegalEntity $company, ?string $kind = null): array
    {
        return FabricCase::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->when($kind !== null, static fn ($some) => $some->where('kind', $kind))->orderBy('kind')->orderBy('about_key')->orderBy('currency')->get()
            ->map(static fn (FabricCase $one): string => "{$one->kind} {$one->about_key} | ".($one->expected === null ? '-' : self::inPlain($one->expected)).' - '.($one->observed === null ? 'none' : self::inPlain($one->observed))." | {$one->state}: {$one->reason}")->all();
    }

    private static function inPlain(string $amount): string
    {
        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }

    private function countTies(LegalEntity $company): int
    {
        return DB::table('fabric_ties')->where('legal_entity_id', $company->id)->count();
    }
}
