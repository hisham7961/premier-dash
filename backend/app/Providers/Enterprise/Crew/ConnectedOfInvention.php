<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Crew;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Files\FileSources;
use App\Domain\Enterprise\Assurance\Leaks;
use App\Domain\Enterprise\Terms\Drafts;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Identity\Matcher;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Workforce\Academy\Place\LaysOutTheCenter;
use App\Domain\Workforce\Academy\Place\PapersOfInvention;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Models\ConnectImport;
use App\Models\ConnectSource;
use App\Models\EnterpriseSwitchRow;
use App\Models\EnterpriseTerm;
use App\Models\FabricEntity;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * What the systems of the invented office told last month, brought in as its own tables. One thing in it is not in order
 * for each skill that looks for such a thing, and the rest is.
 *
 *   sold         O-1 100.000 and O-2 60.000 by card, O-3 40.000 in cash at the door: 200.000
 *   advertised   Practice Spring 50.000 and Practice Autumn 30.000; the platform claims 4 purchases of Spring and 3 of Autumn,
 *                the shop knows of 1 order of Spring and of none of Autumn
 *   settled      PAYOUT-1001 of 98.000 for O-1 reached the bank; PAYOUT-1002 of 58.200 for O-2 never did
 *   agreed       1 of a hundred for a payment. For O-2 the company was charged 3: 1.800 where 0.600 was agreed
 *   carried      the three parcels came; the 40.000 taken at the door for O-3 were never handed over
 *   shipped      a consignment of 100 pieces with a freight of 20.000, five days after its day
 *   hosted       one bill of 12.000, and one failure that nobody has closed
 *
 * With the neighbour everything is worse.
 */
final readonly class ConnectedOfInvention implements LaysOutTheCenter
{
    private const SOURCES = [
        'shop' => ['store', 'Practice Online Shop'], 'ads' => ['ad_account', 'Practice Advertising'], 'pay' => ['payment_account', 'Practice Payments'],
        'bank' => ['bank_account', 'Practice Bank'], 'carrier' => ['carrier', 'Practice Carrier'], 'goods' => ['table', 'Practice Consignments'], 'cloud' => ['system', 'Practice Hosting'],
    ];

    public function __construct(private LegalEntityContext $entities, private FileSources $files, private TakesFactsIn $intake, private PapersOfInvention $papers, private PlaceOfPractice $people, private Drafts $drafts, private Matcher $matcher, private Reconciling $reconciling, private Leaks $leaks) {}

    /** The center is turned on for a company of the place. Whether the installation has one at all is not for a place to say. */
    public function open(LegalEntity $company, User $by): void
    {
        $this->entities->runOnly((int) $company->id, static fn () => EnterpriseSwitchRow::query()->updateOrCreate(['legal_entity_id' => $company->id], ['is_on' => true, 'turned_at' => now(), 'turned_by' => $by->id]));
    }

    public function tell(LegalEntity $company, LegalEntity $neighbour, CarbonImmutable $today): void
    {
        $clerk = $this->people->person('Practice Clerk of Systems', [], isOwner: true);

        $this->entities->runOnly((int) $company->id, function () use ($company, $today, $clerk): void {
            $of = $this->sources($company, $clerk, 'Practice');
            $this->sells($company, $of, $today);
            $this->carries($company, $of, $today);
            $this->agrees($company, $of['pay'], $today, $clerk);
            // What else is done in turn, some minutes after a table came in.
            array_map(fn (string $kind) => $this->matcher->propose((int) $company->id, $kind), FabricEntity::KINDS);
            $this->reconciling->again((int) $company->id, 100);
            $this->leaks->look($company);
        });
        $this->entities->runOnly((int) $neighbour->id, function () use ($neighbour, $today, $clerk): void {
            $of = $this->sources($neighbour, $clerk, 'Practice Candle');
            $on = self::days($today)(9);
            $this->take($of['shop'], 'orders', [self::order($neighbour, 'C-1', $on, '7777.000', 'card', 'Practice Night Candle', 1111)]);
            $this->take($of['pay'], 'charges', [self::charge('Y-C1', 'C-1', $on, '7777.000', '777.700', 'PAYOUT-7777')]);
            $this->take($of['pay'], 'payouts', [self::payout('PAYOUT-7777', $on, '6999.300', '7777.000', '777.700', 'C-1')]);
            $this->take($of['cloud'], 'incidents', [['key' => 'F-C1', 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => $on.'T08:00:00Z', 'count' => 7777]]);
        });
    }

    /** @return array<string, ConnectSource> */
    private function sources(LegalEntity $company, User $by, string $called): array
    {
        return array_map(fn (array $one): ConnectSource => $this->files->open($company, $by, $one[0], str_replace('Practice', $called, $one[1]), 'KWD', 'Asia/Kuwait'), self::SOURCES);
    }

    /** @param  array<string, ConnectSource>  $of */
    private function sells(LegalEntity $company, array $of, CarbonImmutable $today): void
    {
        $on = self::days($today);
        $this->take($of['shop'], 'orders', [
            self::order($company, 'O-1', $on(5), '100.000', 'card', 'Practice Olive Soap', 20, ['came_source' => 'ads', 'came_medium' => 'paid', 'came_campaign' => 'Practice Spring']),
            self::order($company, 'O-2', $on(8), '60.000', 'card', 'Practice Laurel Soap', 10),
            self::order($company, 'O-3', $on(11), '40.000', 'cod', 'Practice Olive Soap', 8, ['payment_state' => 'unpaid']),
        ]);
        $this->take($of['ads'], 'campaigns', array_map(static fn (string $key, string $name): array => ['key' => $key, 'level' => 'campaign', 'name' => $name, 'state' => 'on', 'currency' => 'KWD', 'seen_at' => $on(1).'T06:00:00Z'], ['spring', 'autumn'], ['Practice Spring', 'Practice Autumn']));
        $spent = [];

        foreach (['spring' => ['10.000', 4, '120.000'], 'autumn' => ['6.000', 3, '90.000']] as $campaign => [$aDay, $claimed, $worth]) {
            foreach (range(2, 6) as $day) {
                $spent[] = [
                    'key' => $campaign.'-'.$day, 'on_day' => $on($day), 'campaign_key' => $campaign, 'currency' => 'KWD', 'spend' => $aDay, 'shown' => 1000, 'clicks' => 20, 'is_final' => true,
                    'children' => ['ad_claims' => $day === 6 ? [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'model' => 'last_click', 'is_counted' => true, 'number' => $claimed, 'value' => $worth]] : []],
                ];
            }
        }

        $this->take($of['ads'], 'ad_days', $spent);
        $this->take($of['pay'], 'charges', [self::charge('Y-1', 'O-1', $on(5), '100.000', '2.000', 'PAYOUT-1001'), self::charge('Y-2', 'O-2', $on(8), '60.000', '1.800', 'PAYOUT-1002')]);
        $this->take($of['pay'], 'payouts', [self::payout('PAYOUT-1001', $on(7), '98.000', '100.000', '2.000', 'Y-1'), self::payout('PAYOUT-1002', $on(10), '58.200', '60.000', '1.800', 'Y-2')]);
        $this->take($of['bank'], 'movements', [
            ['key' => 'B-1', 'state' => 'booked', 'booked_on' => $on(7), 'amount' => '98.000', 'currency' => 'KWD', 'kind' => 'transfer', 'reference' => 'PAYOUT-1001', 'about' => 'PAYOUT-1001', 'balance_after' => '1098.000'],
            // The statement goes on after the day of PAYOUT-1002, so that it is missing is known and not only supposed.
            ['key' => 'B-2', 'state' => 'booked', 'booked_on' => $on(26), 'amount' => '-150.000', 'currency' => 'KWD', 'kind' => 'transfer', 'about' => 'Rent', 'balance_after' => '948.000'],
        ]);
    }

    /** @param  array<string, ConnectSource>  $of */
    private function carries(LegalEntity $company, array $of, CarbonImmutable $today): void
    {
        $on = self::days($today);
        $this->take($of['carrier'], 'parcels', array_map(static fn (string $order, int $day, array $more): array => [
            'key' => 'W-'.$order, 'order_key' => $order, 'order_number' => $order, 'carrier' => 'Practice Carrier', 'direction' => 'out', 'state' => 'delivered', 'made_at' => $on($day).'T10:00:00Z', 'picked_at' => $on($day).'T12:00:00Z',
            'promised_on' => $on($day + 2), 'delivered_at' => $on($day + 2).'T09:00:00Z', 'country' => $company->country_code, 'tries' => 1, 'price' => '1.500', 'currency' => 'KWD', ...$more,
        ], ['O-1', 'O-2', 'O-3'], [5, 8, 11], [[], [], ['cod_amount' => '40.000', 'cod_currency' => 'KWD', 'cod_collected_at' => $on(13).'T09:00:00Z']]));
        $this->take($of['goods'], 'freights', [[
            'key' => 'SEA-1', 'mode' => 'sea', 'state' => 'received', 'booked_on' => $on(2), 'left_on' => $on(3), 'expected_in' => $on(10), 'arrived_on' => $on(15), 'cleared_on' => $on(16), 'received_on' => $on(17),
            'children' => [
                'freight_costs' => [['key' => 'f', 'kind' => 'freight', 'amount' => '20.000', 'currency' => 'KWD', 'by' => 'weight', 'is_in_stock_value' => false]],
                'freight_lines' => [['key' => 'a', 'sku' => 'PRC-1', 'quantity' => 100, 'received' => 100, 'unit_price' => '2.500', 'currency' => 'KWD', 'weight_kg' => '50']],
            ],
        ]]);
        $this->take($of['cloud'], 'bills', [['key' => 'H-1', 'number' => 'H-1', 'state' => 'paid', 'issued_at' => $on(3).'T08:00:00Z', 'total' => '12.000', 'paid' => '12.000', 'currency' => 'KWD', 'from_day' => $on(1), 'to_day' => $on(28)]]);
        $this->take($of['cloud'], 'incidents', [['key' => 'F-1', 'service_key' => 'practice-shop', 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => $on(9).'T08:00:00Z', 'count' => 3]]);
    }

    /** The fee was read out of a contract by its rules and verified by a second person, as anywhere. */
    private function agrees(LegalEntity $company, ConnectSource $with, CarbonImmutable $today, User $clerk): void
    {
        $paper = $this->papers->another($company, DocumentCategory::CONTRACT, 'Practice payment contract', 'The provider takes a fee of 1% of each payment.');
        $second = $this->people->person('Practice Second Reader', []);
        $this->entities->runOverThese($clerk, [(int) $company->id], function () use ($company, $paper, $clerk): void {
            $this->drafts->read($company, LegalDocument::query()->openToWhoeverAsks()->with('latestExtraction')->findOrFail($paper), $clerk);
        });
        $draft = EnterpriseTerm::query()->where('legal_document_id', $paper)->where('kind', EnterpriseTerm::FEE)->first() ?? throw new RuntimeException('The fee of the invented contract was not read.');
        $draft->forceFill([
            'connect_source_id' => $with->id, 'owes' => 'we', 'holds_from' => $today->startOfMonth()->subMonths(2)->toDateString(), 'body' => ['per' => 'payment', 'percent' => '1', 'currency' => 'KWD'],
            'state' => EnterpriseTerm::VERIFIED, 'verified_by' => $second->id, 'verified_at' => now(),
        ])->save();
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function take(ConnectSource $source, string $dataset, array $rows): void
    {
        $today = CarbonImmutable::now('Asia/Kuwait');
        // Each table is of the whole of last month, so whoever asks knows from when to when it speaks.
        ConnectImport::query()->create([
            'legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'file_name' => "practice-{$dataset}.csv", 'file_sha256' => hash('sha256', $source->id.$dataset), 'file_bytes' => 1, 'format' => 'csv',
            'dataset' => $dataset, 'kind' => $dataset, 'state' => ConnectImport::TAKEN, 'rows_read' => count($rows), 'rows_fresh' => count($rows), 'brought_by' => $source->given_by, 'looked_by' => $source->given_by, 'looked_at' => now(), 'taken_by' => $source->given_by, 'taken_at' => now(),
            'covers_from' => $today->startOfMonth()->subMonth()->toDateString(), 'covers_to' => $today->startOfMonth()->subDay()->toDateString(),
        ]);
        $taken = $this->intake->take($source->asScope(FileSources::PROVIDER), $dataset, array_map(static fn (array $row): Row => new Row(
            key: $row['key'], seenAt: isset($row['seen_at']) ? CarbonImmutable::parse($row['seen_at'])->utc() : null, values: array_diff_key($row, array_flip(['key', 'seen_at', 'children'])), children: $row['children'] ?? [],
        ), $rows), new Taking(Taking::FILE, 'practice', 1));

        if ($taken->refused !== []) {
            throw new RuntimeException("The invented {$dataset} were not taken in: ".json_encode($taken->refused));
        }
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function order(LegalEntity $of, string $key, string $day, string $total, string $by, string $what, int $pieces, array $more = []): array
    {
        return $more + [
            'key' => $key, 'number' => $key, 'placed_at' => $day.'T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => $by, 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => true, 'country' => $of->country_code,
            'children' => ['order_lines' => [['key' => 'a', 'product_key' => $what, 'sku' => str_contains($what, 'Laurel') ? 'PRC-2' : 'PRC-1', 'name' => $what, 'quantity' => $pieces, 'total' => $total]]],
        ];
    }

    /** @return array<string, mixed> */
    private static function charge(string $key, string $order, string $day, string $amount, string $fee, string $payout): array
    {
        return ['key' => $key, 'state' => 'captured', 'way' => 'card', 'amount' => $amount, 'captured' => $amount, 'currency' => 'KWD', 'fee' => $fee, 'order_key' => $order, 'order_number' => $order, 'made_at' => $day.'T09:05:00Z', 'payout_key' => $payout];
    }

    /** @return array<string, mixed> */
    private static function payout(string $key, string $day, string $amount, string $gross, string $fees, string $charge): array
    {
        return [
            'key' => $key, 'state' => 'paid', 'made_on' => $day, 'expected_on' => $day, 'amount' => $amount, 'currency' => 'KWD', 'gross' => $gross, 'fees' => $fees, 'reference' => $key,
            'children' => ['payout_items' => [['key' => 'a', 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => $charge, 'amount' => $gross, 'fee' => $fees, 'net' => $amount, 'currency' => 'KWD']]],
        ];
    }

    /** @return callable(int): string  a day of last month */
    private static function days(CarbonImmutable $today): callable
    {
        return static fn (int $day): string => $today->startOfMonth()->subMonth()->setDay($day)->toDateString();
    }
}
