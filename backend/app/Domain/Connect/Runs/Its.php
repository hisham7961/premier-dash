<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Reads;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Illuminate\Support\Collection;

/** What a source is read with, looked up in the company it stands in, and why it may not be read now. */
final readonly class Its
{
    public function __construct(private LegalEntityContext $entities, private Manifests $manifests, private SaysWhetherToRead $switch, private Stops $stops) {}

    /** The account may be held by another company than the one the source belongs to. */
    public function account(ConnectSource $source): ConnectAccount
    {
        return $this->entities->runOnly((int) $source->held_by, static fn (): ConnectAccount => ConnectAccount::query()->findOrFail($source->connect_account_id));
    }

    /**
     * Those of many, asked once for each company that holds some of them.
     *
     * @param  Collection<int, ConnectSource>  $sources
     * @return array<int, ConnectAccount> by their number
     */
    public function accounts(Collection $sources): array
    {
        $found = [];

        foreach ($sources->groupBy('held_by') as $holder => $its) {
            $found += $this->entities->runOnly((int) $holder, static fn (): array => ConnectAccount::query()->whereKey($its->pluck('connect_account_id')->unique()->all())->get()->keyBy('id')->all());
        }

        return $found;
    }

    /** @throws Refused where the manifest of the account does not have it */
    public function reads(ConnectAccount $account, string $dataset): Reads
    {
        return $this->manifests->of($account)->dataset($dataset);
    }

    /** @return list<string> the datasets its manifest reads; none for one that files are brought to */
    public function datasets(ConnectAccount $account): array
    {
        return $account->origin === ConnectAccount::FILE ? [] : array_keys($this->manifests->of($account)->datasets);
    }

    /** A code of `enterprise_runs.why`, or null where it may be read. */
    public function whyNot(ConnectSource $source, ConnectAccount $account): ?string
    {
        return match (true) {
            $account->origin === ConnectAccount::FILE => 'brought_by_hand',
            $source->state !== ConnectSource::GIVEN => 'source_of_no_company',
            $source->held_back_at !== null => 'source_held_back',
            default => $this->switch->whyNot((int) $source->legal_entity_id) ?? $this->switch->whyNot((int) $source->held_by)
                ?? ($this->stops->holds($account, (int) $source->legal_entity_id) ? 'stopped' : null)
                ?? ($account->state === ConnectAccount::ACTIVE ? null : 'state_'.$account->state),
        };
    }
}
