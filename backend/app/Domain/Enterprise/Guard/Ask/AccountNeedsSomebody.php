<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Connect\Runs\AccountState;
use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;

/**
 * A connected account does not tell what it should: it stands still, it was refused, its right ends, it costs and has no
 * budget. One account is one matter, whatever number of figures rests on it: those are held back and say so. That a
 * source is silent is no word about the business behind it.
 */
final class AccountNeedsSomebody extends OverACompany
{
    /** A provider that does not answer for some hours comes back by itself. */
    protected const USUAL = ['hours' => '6', 'at_most' => '5'];

    public function __construct(string $key, string $right, private readonly Health $health)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $accounts = ConnectAccount::query()->where('legal_entity_id', $company->id)->where('origin', '<>', ConnectAccount::FILE)->orderBy('id')->get();

        if ($accounts->isEmpty()) {
            return self::cannot('no_accounts');
        }

        $given = ConnectSource::query()->where('legal_entity_id', $company->id)->where('state', ConnectSource::GIVEN)->whereIn('connect_account_id', $accounts->modelKeys())->get();
        $found = [];

        foreach ($this->health->ofAll($accounts, $given, (int) $company->id) as $id => $does) {
            $account = $accounts->find($id);

            // Halted is stopped on purpose, and unknown is on its way: nobody has to be told of either, and only a right that ends is.
            if ($account === null || $does->why === null || $does->state === AccountState::HALTED || ($does->state === AccountState::UNKNOWN && $does->next !== 'renew_the_right')) {
                continue;
            }

            if ($does->next === 'wait' && ($does->evidence['failing_since'] ?? now())->greaterThan(now()->subHours((int) $this->at('hours')))) {
                continue;
            }

            // What is well and only has something to be decided is told as that, and not as an illness.
            $isIll = $does->state === AccountState::FAILING;
            $rests = array_values(array_unique(array_map(static fn (Covered $one): string => $one->dataset, array_filter($does->covered, static fn (Covered $one): bool => ! in_array($one->state, [Covered::NOT_READ, Covered::WHOLE], true)))));
            $why = InWords::why($does->why);
            $since = $does->evidence['failing_since'] ?? $does->evidence['whole_at'] ?? null;
            $found[] = $this->found('account', ['name' => $account->name, 'why' => ['en' => (string) $why['en'], 'ar' => (string) $why['ar']], 'n' => count($rests)], $isIll ? Insight::URGENT : Insight::NOTABLE,
                ['state' => $does->state, 'why' => $does->why, 'next' => $does->next, 'since' => $since?->toIso8601String(), 'datasets' => count($rests)], $isIll ? 100 + count($rests) : 1 + count($rests), ['/enterprise/integrations/accounts/'.$id, []], 'account:'.$id, Insight::DOWN, happened: [['id' => 'account:'.$does->why, 'on' => null]]);
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }
}
