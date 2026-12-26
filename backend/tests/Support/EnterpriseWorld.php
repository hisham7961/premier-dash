<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taken;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Strategy\Center\InTurn;
use App\Models\AppSetting;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The companies the connectivity center is tried on, over those of {@see StrategyWorld}. All of it is invented.
 *
 * On: `$ours` (in Odoo, KWD), `$ownBooks` (not in Odoo) and `$theirs` (another owner's, with the name of ours). Off, and
 * of the same owner as ours: `$twoBooks` and `$planned`.
 *
 * People: `$owner` holds everything. `$insider` holds the four companies of the owner whole, may see several together
 * and holds what is named in `openTheEnterprise()`. `$ofOne` is the same for ours alone, `$stranger` for theirs alone.
 * `$half` holds ours and one of the two books of `$twoBooks`. `$adviser` is from outside and engaged for ours.
 *
 * Ours and own books have the same nine sources with the same keys: `sources()`. An order `1001`, an article `ABC` and a
 * customer that are equal in both mean nothing to each other.
 */
trait EnterpriseWorld
{
    use EngagesAnAdviser;
    use StrategyWorld;

    private User $ofOne;

    private User $stranger;

    private User $half;

    private User $adviser;

    /** The number of an order, an article and a customer that every company has. */
    private const string SAME_ORDER = '1001';

    private const string SAME_ARTICLE = 'ABC';

    private const string SAME_CUSTOMER = 'noor@customer.example';

    /** Every source a company of this world has, by the name a test calls it: provider, kind and key. */
    private const array SOURCES = [
        'store' => ['invented_shop', 'store', 'store-1'],
        'storeTwo' => ['invented_shop', 'store', 'store-2'],
        'ads' => ['invented_ads', 'ad_account', 'act-1'],
        'adsTwo' => ['invented_social', 'ad_account', 'act-1'],
        'gateway' => ['invented_pay', 'payment_account', 'pay-1'],
        'bank' => ['invented_bank', 'bank_account', 'acc-1'],
        'carrier' => ['invented_carrier', 'carrier', 'car-1'],
        'project' => ['invented_cloud', 'project', 'prj-1'],
        'table' => ['file', 'table', 'tab-1'],
    ];

    /** @param  list<string>  $permissions  what insider, one, half and stranger hold beside viewing the center */
    private function openTheEnterprise(array $permissions = []): void
    {
        $all = [P::ENTERPRISE_VIEW, ...$permissions];
        $this->openTheStrategy([...$all, P::REPORTS_VIEW_COMBINED]);
        // A role is shared by the people of a test; what each holds beside it is theirs.
        $this->ofOne = $this->userWith([P::STRATEGY_VIEW, ...$all, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]);
        $this->stranger = $this->userWith([P::STRATEGY_VIEW, ...$all, P::REPORTS_VIEW_COMBINED], [$this->books['theirs']->id]);
        $this->half = $this->userWith([P::STRATEGY_VIEW, ...$all, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id, $this->books['gulf']->id]);
        $this->adviser = $this->adviserFromOutside();
        $this->engage($this->adviser, $this->ours);

        $this->turnTheEnterprise(true);

        foreach ([$this->ours, $this->ownBooks, $this->theirs] as $company) {
            $this->turnTheEnterprise(true, $company);
        }
    }

    /** On or off, for the installation or for one company, without asking who may. */
    private function turnTheEnterprise(bool $on, ?LegalEntity $company = null): void
    {
        if ($company === null) {
            AppSetting::set('enterprise.center', ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'enterprise');

            return;
        }

        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->updateOrCreate(
            ['legal_entity_id' => $company->id],
            ['is_on' => $on, 'turned_at' => now(), 'turned_by' => $this->owner->id],
        );
    }

    /**
     * Everything a company of this world has, given to it. Asked again, it is the same.
     *
     * @return array<string, ConnectSource> by the names of `SOURCES`
     */
    private function sources(LegalEntity $company): array
    {
        $found = [];

        foreach (self::SOURCES as $name => [$provider, $kind, $key]) {
            $account = ConnectAccount::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->where('provider', $provider)->first() ?? $this->accountOf($company, $provider);
            $found[$name] = ConnectSource::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->where('key', $key)->where('state', ConnectSource::GIVEN)->first()
                ?? $this->giveSource($account, $company, $kind, $key);
        }

        return $found;
    }

    /**
     * An account at a provider that is held by a company and reads.
     *
     * @param  array<string, mixed>  $as  columns of it
     */
    private function accountOf(LegalEntity $company, string $provider = 'invented_shop', array $as = []): ConnectAccount
    {
        return ConnectAccount::query()->create($as + [
            'legal_entity_id' => $company->id, 'provider' => $provider, 'name' => 'Invented '.$provider, 'state' => ConnectAccount::ACTIVE, 'manifest_version' => 1,
            'created_by' => $this->owner->id, 'state_by' => $this->owner->id,
        ])->refresh();
    }

    /**
     * What was found in an account, given to a company by a person: the one that holds the account or another.
     *
     * @param  array<string, mixed>  $as  columns of it
     */
    private function giveSource(ConnectAccount $account, LegalEntity $to, string $kind = 'store', string $key = 'store-1', array $as = []): ConnectSource
    {
        return ConnectSource::query()->create($as + [
            'connect_account_id' => $account->id, 'held_by' => $account->legal_entity_id, 'legal_entity_id' => $to->id, 'kind' => $kind, 'key' => $key, 'name' => 'Invented '.$key,
            'currency' => 'KWD', 'zone' => 'Asia/Kuwait', 'is_tax_inside' => false, 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'given_by' => $this->owner->id,
        ])->refresh();
    }

    /**
     * Rows of a dataset, by the one way a fact gets in.
     *
     * @param  list<Row|array<string, mixed>>  $rows  as they are, or the fields of the dataset beside `key`, `seen_at`, `is_gone` and `children`
     */
    private function takeIn(ConnectSource $source, string $dataset, array $rows, ?Taking $how = null): Taken
    {
        $provider = (string) ConnectAccount::query()->withoutLegalEntityScope()->whereKey($source->connect_account_id)->value('provider');

        return app(LegalEntityContext::class)->runOnly((int) $source->legal_entity_id, static fn (): Taken => app(TakesFactsIn::class)->take(
            $source->asScope($provider),
            $dataset,
            array_map(static fn (Row|array $row): Row => $row instanceof Row ? $row : new Row(
                key: (string) $row['key'],
                seenAt: isset($row['seen_at']) ? CarbonImmutable::parse($row['seen_at'])->utc() : null,
                values: array_diff_key($row, array_flip(['key', 'seen_at', 'is_gone', 'children'])),
                children: $row['children'] ?? [],
                isGone: $row['is_gone'] ?? false,
            ), $rows),
            $how ?? new Taking(Taking::INCREMENTAL, 'invented', 1),
        ));
    }

    /** What somebody does or reads with one company in view, as behind the door of the center. */
    private function inCompany(LegalEntity $company, User $person, Closure $work): mixed
    {
        return app(InTurn::class)->in($company, $person, $work);
    }
}
