<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Treasury;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\InTheBooks;
use App\Domain\Enterprise\Treasury\OpenCases;
use App\Domain\Enterprise\Treasury\Payout;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\ToldMoneySource;
use App\Domain\Intelligence\CashFlow\ToldReceipt;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\ToBeBilled;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Legal\EntityBooks;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** What the cash statement is told by payers, carriers, banks and people of the companies whose books stand in it. */
final readonly class ToldToTheForecast implements ToldMoneySource
{
    private const DATASETS = ['payouts', 'charges', 'parcels', 'movements', 'balances', 'subscriptions'];

    public function __construct(private LegalEntityContext $entities, private EnterpriseSwitch $center, private Payouts $payouts, private Holdings $holdings, private SaysWhoSpeaks $speaks, private Container $container) {}

    public function onItsWay(MetricContext $context, Horizon $horizon): array
    {
        $found = [];
        $hidden = 0;

        foreach ($this->booksOf($context) as $id => $books) {
            $told = $this->entities->runOnly($id, fn (): array => $this->of($id, $books, $context, $horizon));

            if ($told !== [] && ! self::sees($context, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES)) {
                $hidden++;

                continue;
            }

            array_push($found, ...$told);
        }

        usort($found, static fn (ToldReceipt $one, ToldReceipt $other): int => [$one->on === null, $one->on, $one->key] <=> [$other->on === null, $other->on, $other->key]);

        return ['receipts' => $found, 'hidden' => $hidden];
    }

    public function restricted(MetricContext $context): array
    {
        if (! self::sees($context, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES)) {
            return [];
        }

        $held = [];

        foreach ($this->booksOf($context) as $id => $books) {
            array_push($held, ...$this->entities->runOnly($id, function () use ($id, $books, $context): array {
                $entity = LegalEntity::query()->findOrFail($id);
                $found = [];

                foreach ($this->holdings->of([$id]) as $one) {
                    if (! $one->isWithAPayer && $one->position->kept->money()?->isPositive()) {
                        $found[] = [
                            'key' => "restricted-{$one->source}-{$one->position->currency}", 'account' => $one->name, 'entity' => (string) $entity->displayName('en'), 'entity_ar' => (string) $entity->displayName('ar'), 'companyId' => EntityBooks::ratesOf($books, $context->reportingCurrency),
                            'amount' => $one->position->kept, 'reasons' => array_values(array_unique(array_map(static fn (object $mark): string => (string) $mark->reason, $one->marks))), 'page' => '/enterprise/treasury/accounts?entity='.$id,
                        ];
                    }
                }

                return $found;
            }));
        }

        return $held;
    }

    public function mark(MetricContext $context): string
    {
        $companies = array_keys($this->booksOf($context));

        if ($companies === []) {
            return '-';
        }

        return $this->entities->runUnscoped(fn (): string => md5(json_encode([
            array_map(static fn (SaysWhatMoved $one): string => $one->mark($companies, self::DATASETS), iterator_to_array($this->container->tagged(SaysWhatMoved::TAG), false)),
            DB::table('fabric_cases')->whereIn('legal_entity_id', $companies)->max('moved_at'),
            DB::table('enterprise_restrictions')->whereIn('legal_entity_id', $companies)->selectRaw('count(*) as n, max(updated_at) as at')->first(),
            self::sees($context, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES),
        ], JSON_THROW_ON_ERROR)));
    }

    /**
     * @param  list<int>  $books
     * @return list<ToldReceipt>
     */
    private function of(int $id, array $books, MetricContext $context, Horizon $horizon): array
    {
        $entity = LegalEntity::query()->findOrFail($id);
        $from = $horizon->from->toDateString();
        $to = $horizon->to()->toDateString();
        $isWhole = array_diff($books, $context->companyIds) === [];
        $rates = EntityBooks::ratesOf($books, $context->reportingCurrency);
        $say = static fn (string $key, string $kind, string $whose, int $count, Metric $amount, ?string $on, string $inBooks, ?string $page): ToldReceipt => new ToldReceipt(
            $key, $kind, $whose, $count, (string) $entity->displayName('en'), (string) $entity->displayName('ar'), $rates, $amount, $on, match (true) {
                ! $isWhole => ToldReceipt::NOT_ALL_BOOKS_HERE,
                $inBooks === InTheBooks::YES => ToldReceipt::IN_THE_BOOKS,
                $on === null => ToldReceipt::NO_DAY_KNOWN,
                $on < $from => ToldReceipt::LATE,
                $inBooks === InTheBooks::UNKNOWN => ToldReceipt::NOT_TOLD_APART,
                default => ToldReceipt::EXPECTED,
            }, $page,
        );
        $soon = static fn (?string $day): bool => $day === null || $day <= $to;

        $payouts = array_values(array_filter($this->payouts->of([$id], $from, $to), static fn (Payout $one): bool => in_array($one->state, [Payout::ON_ITS_WAY, Payout::LATE, Payout::NOT_KNOWN], true) && $one->settled->link === null && $one->settled->expected->isAvailable() && $soon($one->due)));
        $inBooks = InTheBooks::payouts($id, $payouts);
        $found = array_map(static fn (Payout $one): ToldReceipt => $say('payout:'.$one->id, ToldReceipt::PAYOUT, $one->payer, 1, $one->settled->expected, $one->due, $inBooks[$one->id], '/enterprise/money/payout/'.rawurlencode('source:'.$one->source).'/'.rawurlencode($one->key).'?entity='.$id), $payouts);
        $names = ConnectSource::query()->where('legal_entity_id', $id)->pluck('name', 'id');

        foreach (['cod' => ['parcel', ToldReceipt::CASH_OF_A_CARRIER], 'payment_payout' => ['charge', ToldReceipt::PAYMENTS]] as $case => [$thing, $kind]) {
            // Only whole days that wait. One that was handed over or paid out in part is a payout above or a case to look at.
            $days = array_values(array_filter(OpenCases::of([$id], $case, areOfDays: true), static fn (array $one): bool => $one['day'] !== null && $one['observed']->money() === null && $one['expected']->isAvailable() && $soon($one['due'])));
            $of = InTheBooks::days($id, $thing, array_map(static fn (array $one): array => ['id' => $one['id'], 'source' => $one['source'], 'day' => $one['day']], $days));
            array_push($found, ...array_map(static fn (array $one): ToldReceipt => $say($case.':'.$one['id'], $kind, (string) ($names[$one['source']] ?? ''), (int) $one['counted'], $one['expected'], $one['due'], $of[$one['id']], '/enterprise/cases/'.$one['id'].'?entity='.$id), $days));
        }

        // Whoever is believed for the figures of subscriptions is believed here.
        $believed = array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, array_filter($this->speaks->of([$id], 'subscription_state', 'subscriptions'), static fn (Voice $one): bool => $one->isWithin($from, $to)))));

        foreach (ToBeBilled::of($id, $believed, $from, $to, array_filter(InTheBooks::subscriptions($id, $believed), static fn (string $one): bool => $one !== InTheBooks::NO)) as $one) {
            $found[] = $say("subscriptions:{$one['source']}:{$one['day']}:{$one['amount']->currency}".($one['word'] === null ? '' : ':'.$one['word']), ToldReceipt::SUBSCRIPTIONS, $one['name'], $one['count'], Metric::ok($one['amount']), $one['day'], $one['word'] ?? InTheBooks::NO, null);
        }

        return $found;
    }

    /** @return array<int, list<int>> the books of each company at law behind this statement for which the center works, by its number */
    private function booksOf(MetricContext $context): array
    {
        if ($context->user === null && ! $context->answersOnNobodysBehalf()) {
            return [];
        }

        $verified = static fn () => DB::table('legal_entity_companies')->where('link_state', 'verified');
        $books = [];

        foreach ($verified()->whereIn('legal_entity_id', $verified()->whereIn('company_id', $context->companyIds)->select('legal_entity_id'))->orderBy('legal_entity_id')->orderBy('company_id')->distinct()->get(['legal_entity_id', 'company_id']) as $link) {
            $books[(int) $link->legal_entity_id][] = (int) $link->company_id;
        }

        $books = $context->user === null ? $books : array_intersect_key($books, array_flip(LegalEntityContext::grantedTo($context->user)));

        return array_filter($books, $this->center->worksFor(...), ARRAY_FILTER_USE_KEY);
    }

    private static function sees(MetricContext $context, string ...$needs): bool
    {
        return array_all($needs, static fn (string $one): bool => $context->can($one));
    }
}
