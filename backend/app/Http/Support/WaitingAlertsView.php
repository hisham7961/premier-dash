<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\AccountInWords;
use App\Domain\Analytics\Support\FirstReading;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\RuleResolver;
use App\Domain\Notifications\WaitingAlerts;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The alerts a person does not get yet, one Odoo account at a time, and what they wait for.
 *
 * An alert that is held back says nothing by itself, so an empty list would read as nothing having
 * happened. Only what this person would have been told is named: an alert they may not receive, or have
 * switched off, is not waiting for them.
 */
final readonly class WaitingAlertsView
{
    public function __construct(private RuleResolver $rules) {}

    /**
     * @param  list<int>  $companyIds  the companies the reader may see
     * @return list<array<string, mixed>>
     */
    public function for(User $user, array $companyIds): array
    {
        $waiting = WaitingAlerts::now();

        // Whoever comes from outside is told of nothing that is worked out of Odoo, so nothing of it waits for them.
        if ($companyIds === [] || $user->isFromOutside() || ! $waiting->any()) {
            return [];
        }

        $companies = Company::query()
            ->whereIn('id', $companyIds)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'name', 'odoo_connection_id'])
            ->groupBy('odoo_connection_id');

        // Where the page about the account answers them. Its name is of no use to anybody else.
        $opens = $user->hasPermission(Permissions::ADMIN_VIEW_SYNC_HEALTH) ? CompanyContext::accountsKnownTo($user) : [];

        return OdooConnection::query()
            ->whereIn('id', $companies->keys())
            ->orderBy('id')
            ->get()
            ->map(fn (OdooConnection $account): ?array => $this->from(
                $account, $companies[$account->id], $waiting, $user, in_array($account->id, $opens, true),
            ))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Company>  $companies
     * @return array<string, mixed>|null
     */
    private function from(OdooConnection $account, Collection $companies, WaitingAlerts $waiting, User $user, bool $opens): ?array
    {
        $ids = $companies->pluck('id')->all();
        $alerts = array_values(array_filter(
            $waiting->typesFor($ids),
            fn (string $type): bool => $this->wouldBeTold($user, $type, array_values(array_intersect($waiting->companiesFor($type), $ids))),
        ));

        if ($alerts === []) {
            return null;
        }

        $reading = FirstReading::of($account);
        $lacking = array_column($reading['missing'], 'name');
        $arriving = $reading['state'] !== FirstReading::ENDED;
        $names = AccountInWords::few($companies->map(static fn (Company $company): array => array_fill_keys(
            ['en', 'ar'], "\u{2068}{$company->name}\u{2069}",
        ))->all());

        $say = static fn (string $locale): string => (string) trans('odoo.waiting.'.($arriving ? 'arriving' : 'lacking'), [
            'companies' => $names[$locale],
            'arrived' => $reading['arrived'],
            'datasets' => $reading['datasets'],
            'lacking' => AccountInWords::few($lacking)[$locale],
        ], $locale);

        return [
            'account' => $opens ? ['id' => $account->id, 'name' => $account->name] : null,
            'companies' => $companies->map(static fn (Company $company): array => ['id' => $company->id, 'name' => $company->name])->all(),
            'state' => $arriving ? 'arriving' : 'lacking',
            'arrived' => $reading['arrived'],
            'datasets' => $reading['datasets'],
            'message' => $say('en'),
            'message_ar' => $say('ar'),
            'alerts' => self::named($alerts),
        ];
    }

    /**
     * These alerts by their names, in the order of the catalogue.
     *
     * @param  list<string>  $types
     * @return list<array{type: string, name: string, name_ar: string}>
     */
    public static function named(array $types): array
    {
        $catalogue = array_intersect_key(NotificationTypes::catalogue(), array_flip($types));

        return array_map(
            static fn (string $type, array $of): array => ['type' => $type, 'name' => $of['name'], 'name_ar' => $of['name_ar']],
            array_keys($catalogue),
            $catalogue,
        );
    }

    /** @param  list<int>  $companies  the ones it waits for */
    private function wouldBeTold(User $user, string $type, array $companies): bool
    {
        $permission = NotificationTypes::catalogue()[$type]['permission'];
        $holding = $permission === null ? $companies : array_intersect($companies, CompanyAuthority::companyIdsHolding($user, $permission));

        foreach ($holding as $company) {
            if ($this->rules->for((int) $user->id, $company, $type)->enabled) {
                return true;
            }
        }

        return false;
    }
}
