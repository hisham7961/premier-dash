<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Identity\Matcher;
use App\Models\AppSetting;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\EnterpriseSwitchRow;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * The one invented company whose connectivity center is on, which the cases named `connected-*` are asked of.
 *
 * Small on purpose, and still of two minds: a shop that was read whole and a bank that has said one thing, so that
 * an answer of the center has both something measured and something nobody has told it yet. That is what the nine
 * tools of the center are there to tell apart, and a company where everything is known would show neither.
 *
 * It is a company of the center with books of its own in the mirror, so nothing here turns on whether Odoo has it.
 */
trait SeedsTheConnectedCorpus
{
    /** The day the shop sold, and the bank moved money: inside the thirty days a case asks about by default. */
    private const CONNECTED_DAYS_AGO = 5;

    /** @var array<string, ConnectSource> the systems of that company, by the name a case calls them */
    private array $connectedSources = [];

    private function seedTheConnectedCorpus(): void
    {
        $by = $this->ruleCurator();
        $this->aLegalPerson('connected', Jurisdiction::query()->where('code', 'XB')->firstOrFail());
        $company = $this->legalPersons['connected'];

        AppSetting::set('enterprise.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $by->id, 'reason' => null], 'enterprise');
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->updateOrCreate(
            ['legal_entity_id' => $company->id],
            ['is_on' => true, 'turned_at' => now(), 'turned_by' => $by->id],
        );

        foreach (['store' => ['invented_shop', 'store', 'store-1'], 'bank' => ['invented_bank', 'bank_account', 'acc-1']] as $name => [$provider, $kind, $key]) {
            $this->connectedSources[$name] = $this->aConnectedSource($company, $provider, $kind, $key);
        }

        $day = CarbonImmutable::now()->subDays(self::CONNECTED_DAYS_AGO);
        $this->tookIn($this->connectedSources['store'], 'orders', [
            self::connectedOrder('C-1001', '120.000', $day, 'Brass desk lamp', 'LAMP-1'),
            self::connectedOrder('C-1002', '45.000', $day->addDay(), 'Linen shade', 'SHADE-1'),
        ]);

        // One side of the money and not the other: the payout of the shop is nobody's to tell here.
        $this->tookIn($this->connectedSources['bank'], 'movements', [[
            'key' => 'B-1', 'seen_at' => $day->addDays(2)->toIso8601ZuluString(), 'state' => 'booked', 'booked_on' => $day->addDays(2)->toDateString(),
            'amount' => '120.000', 'currency' => 'KWD', 'kind' => 'transfer', 'reference' => 'INV-1001',
        ]]);

        app(LegalEntityContext::class)->runOnly((int) $company->id, static fn (): mixed => app(Matcher::class)->propose((int) $company->id, 'product'));
    }

    /** One order of the shop with a single line, worth what it says. @return array<string, mixed> */
    private static function connectedOrder(string $key, string $total, CarbonImmutable $on, string $article, string $sku): array
    {
        return [
            'key' => $key, 'number' => $key, 'seen_at' => $on->toIso8601ZuluString(), 'placed_at' => $on->toIso8601ZuluString(), 'state' => 'completed', 'payment_state' => 'paid',
            'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => true, 'country' => 'KW',
            'children' => ['order_lines' => [[
                'key' => $key.'-1', 'product_key' => $sku, 'sku' => $sku, 'name' => $article, 'quantity' => 1, 'unit_price' => $total, 'total' => $total,
            ]]],
        ];
    }

    /** An account at an invented provider, and what it found given to the company by the owner. */
    private function aConnectedSource(LegalEntity $company, string $provider, string $kind, string $key): ConnectSource
    {
        $by = $this->ruleCurator();
        $account = ConnectAccount::query()->create([
            'legal_entity_id' => $company->id, 'provider' => $provider, 'name' => 'Invented '.$provider, 'state' => ConnectAccount::ACTIVE, 'manifest_version' => 1,
            'created_by' => $by->id, 'state_by' => $by->id,
        ])->refresh();

        return ConnectSource::query()->create([
            'connect_account_id' => $account->id, 'held_by' => $company->id, 'legal_entity_id' => $company->id, 'kind' => $kind, 'key' => $key, 'name' => 'Invented '.$key,
            'currency' => 'KWD', 'zone' => 'Asia/Kuwait', 'is_tax_inside' => false, 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'given_by' => $by->id,
        ])->refresh();
    }

    /**
     * Rows of a dataset, by the one way a fact gets in.
     *
     * @param  list<array<string, mixed>>  $rows  the fields of the dataset beside `key`, `seen_at` and `children`
     */
    private function tookIn(ConnectSource $source, string $dataset, array $rows): void
    {
        $provider = (string) ConnectAccount::query()->withoutLegalEntityScope()->whereKey($source->connect_account_id)->value('provider');

        app(LegalEntityContext::class)->runOnly((int) $source->legal_entity_id, static fn (): mixed => app(TakesFactsIn::class)->take(
            $source->asScope($provider),
            $dataset,
            array_map(static fn (array $row): Row => new Row(
                key: (string) $row['key'],
                seenAt: isset($row['seen_at']) ? CarbonImmutable::parse($row['seen_at'])->utc() : null,
                values: array_diff_key($row, array_flip(['key', 'seen_at', 'children'])),
                children: $row['children'] ?? [],
            ), $rows),
            new Taking(Taking::FULL, 'invented', 1),
        ));
    }
}
