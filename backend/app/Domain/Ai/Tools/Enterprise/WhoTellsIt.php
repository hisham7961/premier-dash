<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Enterprise;

use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Fabric\Contracts\Covered as Read;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\FabricCase;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * Who would have told it, and until when each was heard. Under a list with nothing in it that is the whole difference
 * between nothing that happened and nobody who listened.
 */
final readonly class WhoTellsIt
{
    private const BOOKS = 'books';

    /** The books are read more than once a day. */
    private const BOOKS_ARE_OLD_AFTER_HOURS = 26;

    /** By the beginning of an event: any of these tells it. What the center says of its own sources is told by nobody. */
    private const EVENTS = [
        'order' => ['orders'], 'payment' => ['charges'], 'payout' => ['payouts'], 'chargeback' => ['disputes'], 'cod' => ['parcels', 'payouts'], 'parcel' => ['parcels'], 'stock' => ['stock'],
        'campaign' => ['campaigns'], 'spend' => ['ad_days'], 'subscription' => ['subscriptions'], 'service' => ['service_checks', 'incidents'], 'cost' => ['cost_lines'], 'alert' => ['incidents'],
        'case' => ['charges', 'payouts', 'orders', 'parcels', 'refunds'],
    ];

    /** Both sides, each told by any of these: with one of them silent nothing can disagree. */
    private const CASES = [
        FabricCase::ORDER_INVOICE => [['orders'], [self::BOOKS]], FabricCase::INVOICE_PAYMENT => [['orders', self::BOOKS], ['charges']], FabricCase::PAYMENT_PAYOUT => [['charges'], ['payouts']],
        FabricCase::PAYOUT_BANK => [['payouts'], ['movements', self::BOOKS]], FabricCase::REFUND => [['returns', 'orders'], ['refunds']], FabricCase::COD => [['parcels'], ['payouts']],
        FabricCase::STOCK => [['stock'], [self::BOOKS]], FabricCase::FEE => [['charges', 'payouts']],
    ];

    private const THINGS = [
        'product' => ['listings', 'stock', self::BOOKS], 'customer' => ['orders', 'charges', 'subscriptions', self::BOOKS], 'supplier' => ['supplies', self::BOOKS], 'order' => ['orders', self::BOOKS],
        'campaign' => ['campaigns', 'ad_days'], 'project' => ['service_checks', 'incidents', 'cost_lines', 'usage_days', 'resources', 'work_items', 'subscriptions'], 'place' => ['stock', self::BOOKS],
    ];

    public function __construct(private SaysHowFarItIsRead $reach, private TellsHowFarASourceGoes $runs, private ProvenanceLine $books) {}

    /** @param  array<int, string>  $types  those that are open to whoever asks */
    public function ofEvents(EnterpriseLines $lines, LegalEntity $company, array $types, bool $isOneAsked, bool $isAnythingThere): void
    {
        $this->under($lines, $company, array_values(array_filter(array_map(static fn (string $one): ?array => self::EVENTS[explode('.', $one)[0]] ?? null, $types))), $isOneAsked, $isAnythingThere);
    }

    /** @param  array<int, string>  $kinds  those that are open to whoever asks */
    public function ofCases(EnterpriseLines $lines, LegalEntity $company, array $kinds, bool $isOneAsked, bool $isAnythingThere): void
    {
        $this->under($lines, $company, array_merge(...array_map(static fn (string $one): array => self::CASES[$one], array_values($kinds))), $isOneAsked, $isAnythingThere);
    }

    public function ofThings(EnterpriseLines $lines, LegalEntity $company, string $kind, bool $isAnythingThere): void
    {
        $this->under($lines, $company, [self::THINGS[$kind]], true, $isAnythingThere);
    }

    /** @param  list<list<string>>  $sides  each told by any of its datasets */
    private function under(EnterpriseLines $lines, LegalEntity $company, array $sides, bool $isOneAsked, bool $isAnythingThere): void
    {
        $id = (int) $company->id;
        $datasets = array_values(array_unique(array_merge(...$sides)));
        $told = in_array(self::BOOKS, $datasets, true) ? $this->ofTheBooks($company) : [];
        $datasets = array_values(array_diff($datasets, [self::BOOKS]));
        $datasets === [] || $this->reach->ahead([$id], $datasets);

        foreach ($datasets as $dataset) {
            $read = [];

            foreach ($this->runs->among([$id], $dataset) as $one) {
                $read[$one->source] = $one;
            }

            foreach ($this->reach->of([$id], $dataset) as $one) {
                $told[] = self::ofASource($one, $dataset, $read[$one->source] ?? null);
            }
        }

        $isHeard = array_fill_keys(array_map(static fn (Covered $one): string => $one->source === null ? self::BOOKS : $one->dataset, array_filter($told, static fn (Covered $one): bool => $one->state !== Covered::UNAVAILABLE)), true);
        $silent = array_values(array_filter($sides, static fn (array $side): bool => ! array_any($side, static fn (string $one): bool => isset($isHeard[$one]))));
        array_walk($told, $lines->covered(...));

        ConnectSource::query()->where('legal_entity_id', $id)->where('state', ConnectSource::GIVEN)->exists() || $lines->beside('nothing_connected', EnterpriseLines::word('nothing_connected'));

        if ($silent !== []) {
            $names = array_values(array_unique(array_column($silent, 0)));
            $in = static fn (string $language): string => implode($language === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => ($one === self::BOOKS ? EnterpriseLines::word('books') : EnterpriseLines::dataset($one))[$language], $names));
            $lines->beside('nobody_tells', ['en' => __('enterprise_tools.nobody_tells', ['what' => $in('en')], 'en'), 'ar' => __('enterprise_tools.nobody_tells', ['what' => $in('ar')], 'ar')], 'notable');
        }

        $states = array_column($told, 'state');

        $lines->state(match (true) {
            $sides !== [] && $isHeard === [] && ! $isAnythingThere => Answer::UNAVAILABLE,
            $sides !== [] && $isHeard === [], $isOneAsked && $silent !== [], in_array(Covered::PARTIAL, $states, true), in_array(Covered::UNAVAILABLE, $states, true) => Answer::PARTIAL,
            in_array(Covered::STALE, $states, true) => Answer::STALE,
            default => $isAnythingThere ? Answer::READY : Answer::EMPTY,
        });
    }

    /** @return list<Covered> */
    private function ofTheBooks(LegalEntity $company): array
    {
        $books = EntityBooks::verifiedCompanies($company);
        $at = $books === [] ? null : $this->books->iso($books);

        if ($at === null) {
            return [];
        }

        $seen = CarbonImmutable::parse($at);
        $isOld = $seen->lessThan(CarbonImmutable::now()->subHours(self::BOOKS_ARE_OLD_AFTER_HOURS));

        return [new Covered((int) $company->id, 'odoo:books', null, Said::of('enterprise_tools.books'), $isOld ? Covered::STALE : Covered::COMPLETE, seenAt: $seen, why: $isOld ? self::why('late', EnterpriseLines::word('books')) : null)];
    }

    private static function ofASource(Reach $one, string $dataset, ?Read $its): Covered
    {
        $isNothing = $one->isNothingYet();
        $why = match (true) {
            $isNothing => 'never',
            // It came by hand: until when is known, and whether that is all is not.
            $its === null || in_array($its->state, [Read::NOT_READ, Read::NEVER], true) => 'by_hand',
            $its->state === Read::WHOLE => null,
            default => $its->state,
        };
        $state = match ($why) {
            null => Covered::COMPLETE, 'never' => Covered::UNAVAILABLE, Read::LATE, Read::HALTED => Covered::STALE, default => Covered::PARTIAL
        };

        return new Covered($one->company, $dataset, $one->source, Said::of('enterprise_commerce.as_told', ['words' => $one->name]), $state,
            $isNothing || $one->from < '1980-01-01' ? null : $one->from, $isNothing ? null : $one->to, $its?->wholeAt, why: $why === null ? null : self::why($why, $one->name));
    }

    /** @param  array{en: string, ar: string}|string  $name */
    private static function why(string $state, array|string $name): Said
    {
        return Said::of('enterprise_tools.told_so_far.'.$state, ['source' => $name]);
    }
}
