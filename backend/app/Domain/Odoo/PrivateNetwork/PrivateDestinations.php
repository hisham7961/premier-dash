<?php

declare(strict_types=1);

namespace App\Domain\Odoo\PrivateNetwork;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Support\HostNames;
use App\Domain\Support\PublicAddress;
use App\Models\OdooConnection;
use App\Models\OdooPrivateDestination;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The way to an Odoo inside a private network: one address, for one account, in four acts.
 *
 * Somebody asks for it, naming the exact addresses. Somebody who holds a permission of its own approves.
 * The connection is tried without the key and without reading anything. Then it is opened. Each act is on
 * the audit trail with the host, the port and the addresses, and what was asked for cannot be changed
 * afterwards.
 *
 * Only {@see OdooClient} is ever let through, and only for the account the row names: the guard asks
 * {@see self::judge()} with the account it was made for, and a guard without an account does not ask. No
 * row of the authorised hosts stands in for one of these.
 *
 * Every question is answered from the row as it is now. What is closed is refused with the next request.
 */
final class PrivateDestinations
{
    /**
     * @param  \Closure(string, OdooConnection, array<string, mixed>, User|null): void  $tell  writes the audit trail
     * @param  \Closure(User): bool  $mayApprove  whether a person may give the second yes
     */
    public function __construct(
        private readonly HostNames $names,
        private readonly NeverReached $never,
        private readonly \Closure $tell,
        private readonly \Closure $mayApprove,
    ) {}

    /** The latest request of an account, whatever became of it. */
    public static function latestOf(OdooConnection $connection): ?OdooPrivateDestination
    {
        return OdooPrivateDestination::query()->where('odoo_connection_id', $connection->id)->latest('id')->first();
    }

    public static function isOpenFor(OdooConnection $connection): bool
    {
        $latest = self::latestOf($connection);

        return PrivateNetwork::isSwitchedOn() && $latest !== null
            && $latest->state() === OdooPrivateDestination::OPEN && self::isAbout($latest, (string) $connection->base_url);
    }

    /**
     * The addresses an account's request may be sent to, where its host lies inside.
     *
     * @param  bool  $onTrial  the test asks before anything is open, once it was approved
     * @return array{addresses: non-empty-list<string>, checked_against: string|true}|null null where nobody
     *                                                                                     asked for this address, and the refusal the guard already has is the answer
     *
     * @throws UnsafeOdooHostException
     */
    public function judge(OdooConnection $connection, string $url, bool $onTrial = false): ?array
    {
        $destination = self::latestOf($connection);

        if ($destination === null || ! self::isAbout($destination, $url)) {
            return null;
        }

        if (! PrivateNetwork::isSwitchedOn()) {
            throw self::refused('private_destination_off', $destination);
        }

        $state = $destination->state();

        match (true) {
            $state === OdooPrivateDestination::OPEN => null,
            $state === OdooPrivateDestination::CLOSED, $state === OdooPrivateDestination::EXPIRED => throw self::refused('private_destination_revoked', $destination),
            $onTrial && $destination->approved_at !== null => null,
            default => throw self::refused('private_destination_not_approved', $destination),
        };

        $addresses = $this->leadsTo($destination->host);

        if ($addresses === []) {
            throw new UnsafeOdooHostException("Odoo host '{$destination->host}' did not resolve.", ['category' => 'dns_failure'], messageAr: "لا يوجد عنوان للمضيف '{$destination->host}'. تأكد من كتابته.");
        }

        foreach ($addresses as $address) {
            // Never learnt by itself: another address is another server until somebody says that it is not.
            if (! in_array($address, $destination->addresses, true)) {
                throw self::refused('private_destination_changed', $destination);
            }

            if (! PrivateNetwork::covers($address) || $this->never->why($address) !== null) {
                throw self::refused('private_destination_off', $destination);
            }
        }

        return ['addresses' => $addresses, 'checked_against' => TrustedCertificate::checkedAgainst($destination)];
    }

    /**
     * Whether an account may be saved with an address that leads inside, so that a way to it can be asked
     * for. Saving it sends nothing, and until the way is open every request to it is refused.
     */
    public function mayBeAskedFor(string $url): bool
    {
        return PrivateNetwork::isSwitchedOn() && $this->problemsWithAddress($url, null) === [];
    }

    /**
     * @param  array{addresses: list<string>, certificate: string|null, reason: string, expires_at: string|null}  $asked
     * @return array{0: OdooPrivateDestination|null, 1: list<string>}
     */
    public function request(OdooConnection $connection, array $asked, User $by): array
    {
        $url = (string) $connection->base_url;
        $host = HostApprovals::hostOf($url);
        $addresses = array_values(array_unique(array_map(static fn (string $one): string => PublicAddress::plain($one) ?? trim($one), $asked['addresses'])));
        $problems = PrivateNetwork::isSwitchedOn() ? $this->problemsWithAddress($url, $addresses) : ['switched_off'];
        [$certificate, $kind] = [null, null];

        if ($asked['certificate'] !== null) {
            [$certificate, $kind, $wrong] = TrustedCertificate::read($asked['certificate'], $host);
            $problems = $wrong === null ? $problems : [...$problems, $wrong];
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $destination = DB::transaction(function () use ($connection, $url, $host, $addresses, $certificate, $kind, $asked, $by): OdooPrivateDestination {
            OdooConnection::query()->whereKey($connection->id)->lockForUpdate()->first();
            $this->closeAnyOf($connection, $by);

            return OdooPrivateDestination::query()->create([
                'odoo_connection_id' => $connection->id, 'host' => $host, 'port' => HostApprovals::portOf($url), 'addresses' => $addresses,
                'certificate' => $certificate, 'certificate_kind' => $kind, 'reason' => $asked['reason'], 'expires_at' => $asked['expires_at'],
                'requested_by' => $by->id, 'requested_at' => CarbonImmutable::now(),
            ]);
        });

        $this->tell('admin.odoo_private_requested', $connection, $destination, $by, ['certificate' => $kind ?? 'public']);

        return [$destination, []];
    }

    /** @return list<string> what stands against it, or nothing where it was done */
    public function approve(OdooConnection $connection, int $asSeen, User $by): array
    {
        return $this->act($connection, $asSeen, $by, 'approved', function (OdooPrivateDestination $destination) use ($by): array {
            if ($destination->state() !== OdooPrivateDestination::REQUESTED) {
                return ['already_approved'];
            }

            if (($alone = $this->whyNotBy($destination, $by)) !== null) {
                return [$alone];
            }

            $destination->forceFill(['approved_by' => $by->id, 'approved_at' => CarbonImmutable::now()])->save();

            return [];
        });
    }

    /**
     * Try the connection: the name, the address, the certificate, and which Odoo answers. No key, no login
     * and no name of a database is sent, and nothing is read.
     *
     * @return array{0: OdooPrivateDestination|null, 1: list<string>}
     */
    public function test(OdooConnection $connection, int $asSeen, User $by): array
    {
        $destination = self::latestOf($connection);
        $problems = self::problemsActingOn($connection, $destination, $asSeen);

        if ($problems !== [] || $destination === null || $destination->approved_at === null) {
            return [null, $problems === [] ? ['not_approved'] : $problems];
        }

        $seen = ['sha256' => null, 'until' => null];

        try {
            $answer = app(ProviderFactory::class)->clientFor($connection)->answersPrivately();
            $seen = TrustedCertificate::shownIn($answer['stats']);
            $result = $answer['version'] === null ? 'no_odoo_there' : 'passed';
        } catch (OdooException $e) {
            $result = $e->kind();
        }

        // The row as it was read. Closed or asked for anew meanwhile, the answer is about nothing.
        $kept = OdooPrivateDestination::query()->whereKey($destination->id)->whereNull('revoked_at')->update([
            'tested_by' => $by->id, 'tested_at' => CarbonImmutable::now(), 'test_passed' => $result === 'passed', 'test_result' => mb_substr($result, 0, 60),
            'certificate_seen_sha256' => $seen['sha256'], 'certificate_seen_until' => $seen['until'], 'updated_at' => CarbonImmutable::now(),
        ]);

        if ($kept === 0) {
            return [null, ['another_request']];
        }

        $this->tell('admin.odoo_private_tested', $connection, $destination, $by, ['outcome' => $result]);

        return [$destination->refresh(), []];
    }

    /** @return list<string> */
    public function activate(OdooConnection $connection, int $asSeen, User $by): array
    {
        return $this->act($connection, $asSeen, $by, 'activated', function (OdooPrivateDestination $destination) use ($connection, $by): array {
            if ($destination->state() === OdooPrivateDestination::OPEN) {
                return ['already_open'];
            }

            if (! $destination->testCounts()) {
                return [$destination->approved_at === null ? 'not_approved' : 'not_tested'];
            }

            try {
                $this->judge($connection, (string) $connection->base_url, onTrial: true);
            } catch (UnsafeOdooHostException $e) {
                return [(string) ($e->context['category'] ?? 'private_destination_off')];
            }

            $destination->forceFill(['activated_by' => $by->id, 'activated_at' => CarbonImmutable::now()])->save();
            // The stricter yes about the same host for the same account, so the other one is not asked for again.
            HostApprovals::approve($connection, $destination->host, $by);

            return [];
        });
    }

    /** Close it. The next request is refused, also one of a synchronisation that is running. */
    public function close(OdooConnection $connection, ?User $by): ?OdooPrivateDestination
    {
        $closed = DB::transaction(function () use ($connection, $by): ?OdooPrivateDestination {
            OdooConnection::query()->whereKey($connection->id)->lockForUpdate()->first();

            return $this->closeAnyOf($connection, $by);
        });

        return $closed;
    }

    /** Whether a host, as a name or as an address, is one that was let in for an account and not closed. */
    public function holds(string $host): bool
    {
        if (! PrivateNetwork::isSwitchedOn()) {
            return false;
        }

        $kept = OdooPrivateDestination::query()->whereNull('revoked_at')->whereNotNull('approved_at')->get(['host', 'addresses']);
        $literal = PublicAddress::plain($host);

        return $kept->isNotEmpty() && ($kept->contains('host', $host)
            || array_intersect($kept->flatMap->addresses->all(), $literal === null ? $this->leadsTo($host) : [$literal]) !== []);
    }

    /** Why this person cannot give the second yes, or null. */
    public function whyNotBy(OdooPrivateDestination $destination, User $by): ?string
    {
        return $destination->requested_by === $by->id && $this->somebodyElseMay($by) ? 'asked_for_it_yourself' : null;
    }

    /** @return list<string> every address a host leads to, each in its one spelling */
    public function leadsTo(string $host): array
    {
        return array_values(array_unique(array_filter(array_map(PublicAddress::plain(...), $this->names->resolve($host)))));
    }

    /**
     * What stands against an address inside, before anybody is asked to approve it.
     *
     * @param  list<string>|null  $named  the addresses somebody named, or null where they are not named yet
     * @return list<string>
     */
    private function problemsWithAddress(string $url, ?array $named): array
    {
        $parts = parse_url($url);
        $host = HostApprovals::hostOf($url);
        $port = HostApprovals::portOf($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return ['not_https'];
        }

        if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.[a-z][a-z0-9-]*[a-z0-9]$/', $host) !== 1) {
            return ['host_is_no_name'];
        }

        if (AuthorizedHosts::belongsToAnotherService($port) || NeverReached::isAManagementPort($port)) {
            return ['port_of_another_service'];
        }

        $found = $this->leadsTo($host);
        $problems = $found === [] ? ['leads_nowhere'] : [];

        foreach (array_unique([...$found, ...($named ?? [])]) as $address) {
            $why = $this->never->why($address);
            $problems[] = match (true) {
                $why !== null => $why,
                ! PrivateNetwork::covers($address) => 'outside_the_servers_ranges',
                $named !== null && ! in_array($address, $named, true) => 'leads_to_another_address',
                default => null,
            };
        }

        return array_values(array_unique(array_filter($problems)));
    }

    private static function isAbout(OdooPrivateDestination $destination, string $url): bool
    {
        return $destination->host === HostApprovals::hostOf($url) && $destination->port === HostApprovals::portOf($url)
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' && parse_url($url, PHP_URL_USER) === null;
    }

    /**
     * One act on the request a person had before them, in step with every other.
     *
     * @param  \Closure(OdooPrivateDestination): list<string>  $act
     * @return list<string>
     */
    private function act(OdooConnection $connection, int $asSeen, User $by, string $done, \Closure $act): array
    {
        return DB::transaction(function () use ($connection, $asSeen, $by, $done, $act): array {
            OdooConnection::query()->whereKey($connection->id)->lockForUpdate()->first();
            $destination = self::latestOf($connection);
            $problems = self::problemsActingOn($connection, $destination, $asSeen);

            if ($problems !== [] || $destination === null) {
                return $problems;
            }

            $problems = $act($destination);

            if ($problems === []) {
                $this->tell('admin.odoo_private_'.$done, $connection, $destination, $by);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    private static function problemsActingOn(OdooConnection $connection, ?OdooPrivateDestination $destination, int $asSeen): array
    {
        return match (true) {
            ! PrivateNetwork::isSwitchedOn() => ['switched_off'],
            $destination === null || $destination->id !== $asSeen || ! self::isAbout($destination, (string) $connection->base_url) => ['another_request'],
            in_array($destination->state(), [OdooPrivateDestination::CLOSED, OdooPrivateDestination::EXPIRED], true) => ['closed_already'],
            default => [],
        };
    }

    private function closeAnyOf(OdooConnection $connection, ?User $by): ?OdooPrivateDestination
    {
        $open = OdooPrivateDestination::query()->where('odoo_connection_id', $connection->id)->whereNull('revoked_at')->first();

        if ($open === null) {
            return null;
        }

        $open->forceFill(['revoked_by' => $by?->id, 'revoked_at' => CarbonImmutable::now()])->save();

        // Given when this was opened, and it stands for nothing else.
        if ($open->activated_at !== null) {
            HostApprovals::revoke($connection, $open->host, $by);
        }

        $this->tell('admin.odoo_private_closed', $connection, $open, $by);

        return $open;
    }

    /** Whether there is a second person who could say yes. Where there is none, one person is told that they decide alone. */
    private function somebodyElseMay(User $besides): bool
    {
        return User::query()->where('is_active', true)->whereNull('recovering_since')->whereNotNull('two_factor_confirmed_at')
            ->whereKeyNot($besides->id)->with(['role.permissions', 'permissionOverrides'])->get()
            ->contains(fn (User $one): bool => ($this->mayApprove)($one));
    }

    /** @param array<string, mixed> $more */
    private function tell(string $action, OdooConnection $connection, OdooPrivateDestination $destination, ?User $by, array $more = []): void
    {
        ($this->tell)($action, $connection, [
            'host' => $destination->host, 'port' => $destination->port, 'addresses' => $destination->addresses, 'request' => $destination->id, ...$more,
        ], $by);
    }

    private static function refused(string $why, OdooPrivateDestination $destination): UnsafeOdooHostException
    {
        $say = static fn (string $locale): string => (string) __('odoo.private.refused.'.$why, ['host' => $destination->host], $locale);

        return new UnsafeOdooHostException($say('en'), ['category' => $why], messageAr: $say('ar'));
    }
}
