<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Way\Destinations;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Servers a person named, asked for by one and let through by another. Until then nothing goes there. */
final readonly class HostDesk
{
    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities, private Destinations $destinations) {}

    public function ask(LegalEntity $company, string $host, string $why, User $by): ConnectHost
    {
        $host = strtolower(trim($host));
        ManifestCheck::isAName($host) || throw NotSo::because('host_unfit');

        return $this->entities->runOnly((int) $company->id, fn (): ConnectHost => DB::transaction(function () use ($company, $host, $why, $by): ConnectHost {
            ConnectHost::query()->where('host', $host)->whereIn('state', [ConnectHost::ASKED, ConnectHost::APPROVED])->exists() && throw NotSo::because('host_twice');
            $row = ConnectHost::query()->create(['legal_entity_id' => $company->id, 'host' => $host, 'why' => mb_substr($why, 0, 500), 'asked_by' => $by->id, 'asked_at' => now()]);
            $this->audit->log('enterprise.host.asked', $row, actor: $by);

            return $row;
        }));
    }

    /** The servers a new account needs somebody to approve are asked for with it, so nobody has to know that first. */
    public function askForThoseOf(ConnectAccount $account, Manifest $manifest, User $by): void
    {
        $settings = Destinations::settings($account, $manifest);

        foreach ($manifest->hostsFor($settings) as $written => $host) {
            if ($this->destinations->needsApproval($account, $written) && ManifestCheck::isAName($host)
                && ! ConnectHost::query()->where('host', $host)->whereIn('state', [ConnectHost::ASKED, ConnectHost::APPROVED])->exists()) {
                $row = ConnectHost::query()->create(['legal_entity_id' => $account->legal_entity_id, 'host' => $host, 'why' => $account->name, 'asked_by' => $by->id, 'asked_at' => now()]);
                $this->audit->log('enterprise.host.asked', $row, actor: $by);
            }
        }
    }

    /** By somebody else than whoever asked for it: a server of one's own is where a right could be led away. */
    public function decide(ConnectHost $host, bool $isApproved, User $by): ConnectHost
    {
        return $this->turned($host, [ConnectHost::ASKED], $isApproved ? ConnectHost::APPROVED : ConnectHost::REFUSED, $by, static function (ConnectHost $now) use ($isApproved, $by): void {
            $isApproved && $now->asked_by === $by->id && throw NotSo::because('not_your_own');
        });
    }

    public function takeBack(ConnectHost $host, User $by): ConnectHost
    {
        return $this->turned($host, [ConnectHost::ASKED, ConnectHost::APPROVED], ConnectHost::TAKEN_BACK, $by);
    }

    /** @param  list<string>  $from */
    private function turned(ConnectHost $host, array $from, string $to, User $by, ?callable $held = null): ConnectHost
    {
        return $this->entities->runOnly((int) $host->legal_entity_id, fn (): ConnectHost => DB::transaction(function () use ($host, $from, $to, $by, $held): ConnectHost {
            $now = ConnectHost::query()->lockForUpdate()->findOrFail($host->id);
            in_array($now->state, $from, true) || throw NotSo::because('already_decided');
            $held === null || $held($now);
            $now->update(['state' => $to, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit->log('enterprise.host.'.$to, $now, actor: $by);

            return $now;
        }));
    }

    /** How the server stands that somebody named themselves, as the worst of them, or null where the connector names its own. */
    public function standingOf(ConnectAccount $account, Manifest $manifest): ?string
    {
        $hosts = array_filter($manifest->hostsFor(Destinations::settings($account, $manifest)), fn (string $written): bool => $this->destinations->needsApproval($account, $written), ARRAY_FILTER_USE_KEY);

        if ($hosts === []) {
            return null;
        }

        $states = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): array => ConnectHost::query()->whereIn('host', $hosts)->whereIn('state', [ConnectHost::ASKED, ConnectHost::APPROVED])->pluck('state', 'host')->all());

        return array_all($hosts, static fn (string $host): bool => ($states[$host] ?? null) === ConnectHost::APPROVED) ? ConnectHost::APPROVED : (count(array_intersect_key($states, array_flip($hosts))) < count(array_unique($hosts)) ? ConnectHost::REFUSED : ConnectHost::ASKED);
    }
}
