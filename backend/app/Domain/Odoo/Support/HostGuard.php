<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Support\PublicAddress;
use App\Models\OdooConnection;

/**
 * SSRF guard for outbound Odoo calls.
 *
 * The Odoo base URL is owner-configurable from the admin panel, which makes it an untrusted
 * input from the application's point of view. This guard enforces, before any connection:
 *
 *   - HTTPS only (no http, no file://, no gopher://)
 *   - host must match the configured allowlist (exact host or *.suffix)
 *   - the ports the server allows for every host (443 as shipped), or one somebody allowed with this host
 *   - the resolved IP must not be private, loopback, link-local, or reserved
 *
 * The DNS check is re-run at request time, not only at save time, so a host that later
 * resolves into the private range (DNS rebinding) is still refused.
 *
 * ## One authority for the address question
 *
 * Whether an address is public is decided by {@see PublicAddress} and nowhere here, in whatever form it
 * arrives. `parse_url` leaves the brackets on an IPv6 literal, so they are taken off before anything is
 * compared, and an answer of the name service that carries no address at all is refused and not passed over.
 */
final class HostGuard
{
    /**
     * @param  list<string>|\Closure(): list<string>  $allowedHosts  exact hosts or '*.suffix' patterns, or how to read them now
     * @param  list<int>  $allowedPorts  open for every host
     * @param  (\Closure(string): list<string>)|null  $resolver  how a host name is looked up
     * @param  (\Closure(string): list<int>)|null  $portsOf  the ports open for one host alone, read now
     *
     * The resolver exists for the reason `HostResolver` gives for the Legal fetcher's: *a test
     * cannot resolve a host it invented*. Every name in this suite is a `.test` name with no A
     * record, so a guard that only ever looked a host up inline could be tested against the
     * address ranges — `HostGuardIpRangeTest` does that by putting a literal in the host position
     * — and never against what a *name* resolves to, which is where the rebinding protection
     * lives. Removing the whole return value from this class used to break nothing.
     *
     * Null is the production path and `fromConfig()` never passes one.
     */
    public function __construct(
        private readonly array|\Closure $allowedHosts,
        private readonly array $allowedPorts = [443],
        private readonly bool $resolveDns = true,
        private readonly ?\Closure $resolver = null,
        private readonly ?\Closure $portsOf = null,
    ) {}

    /**
     * The guard this deployment actually runs, from both of its sources.
     *
     * `ODOO_ALLOWED_HOSTS` is the deployment's own list, set by whoever runs the server, and it
     * keeps its wildcards and its meaning exactly. {@see AuthorizedHosts} is the list an owner can
     * change from inside the product, which is what an owner adding their second Odoo account
     * needs and did not have — the refusal below used to tell them to edit a server environment
     * variable on a machine they have no shell on.
     *
     * **Unioned, never replaced.** A deployment that lists its hosts in the environment keeps
     * working unchanged, and nothing already reachable becomes unreachable. The union widens the
     * *name* check only: every other clause of `assertSafe` — https, no embedded credentials, and
     * above all the address check that refuses a private, loopback, link-local or reserved range —
     * applies to an authorised host exactly as it does to a configured one.
     *
     * Ports are united the same way, and one that was allowed with a host is open for that host only.
     *
     * Both lists are read before every request and not when the guard is made: a worker holds one
     * guard for a whole dataset, and what is withdrawn or authorised meanwhile has to reach its
     * next request.
     */
    public static function fromConfig(): self
    {
        return new self(
            allowedHosts: static fn (): array => [...AuthorizedHosts::onTheServer(), ...AuthorizedHosts::all()],
            allowedPorts: AuthorizedHosts::portsOnTheServer(),
            resolveDns: (bool) config('odoo.resolve_dns', true),
            portsOf: AuthorizedHosts::portsOf(...),
        );
    }

    /** The account whose own way inside counts beside the public rules, or nobody. */
    private ?OdooConnection $account = null;

    private bool $onTrial = false;

    private string|bool $checkedAgainst = true;

    /**
     * This guard, for the requests of one account.
     *
     * The only one that ever lets an address inside through: the one somebody opened for this account, in
     * the four acts of {@see PrivateDestinations}. `OdooClient` asks for it and nobody else does, so a
     * guard that anything else holds refuses that address like every other.
     *
     * @param  bool  $onTrial  for the test, which asks before anything is open and asks for nothing else
     */
    public function forAccount(OdooConnection $account, bool $onTrial = false): self
    {
        $guard = clone $this;
        $guard->account = $account;
        $guard->onTrial = $onTrial;

        return $guard;
    }

    /** What the certificate of the address judged last is checked against. Never nothing. */
    public function checkedAgainst(): string|bool
    {
        return $this->checkedAgainst;
    }

    /**
     * Judge a URL, and hand back the addresses the judgement was made against.
     *
     * The return is what closes the rebinding window. A guard that resolves a host, judges the
     * answer and then hands the **name** to an HTTP client has judged one answer and fetched
     * another: a record that changes between the two lookups passes the check and reaches the
     * address the check would have refused. `HostResolver`'s docblock says this in as many words
     * about the Legal fetcher, which pins; this path did not, and that difference was the whole
     * of the gap.
     *
     * An empty list means there is nothing to pin and nothing is lost by it: either DNS checking
     * is off, or the host is a literal address, in which case the name the client resolves is the
     * address this method judged.
     *
     * @return list<string> the addresses judged public, for the caller to pin its request to
     *
     * @throws UnsafeOdooHostException
     */
    public function assertSafe(string $url): array
    {
        $this->checkedAgainst = true;

        try {
            // The test is about the way inside, so what the public rules would say is not its answer.
            if (! $this->onTrial) {
                return $this->assertPublic($url);
            }
        } catch (UnsafeOdooHostException $e) {
            if ($this->account === null) {
                throw $e;
            }
        }

        $inside = $this->account === null ? null : app(PrivateDestinations::class)->judge($this->account, $url, $this->onTrial);

        if ($inside === null) {
            throw $e ?? new UnsafeOdooHostException('No way inside was asked for.', ['category' => 'private_destination_not_approved']);
        }

        $this->checkedAgainst = $inside['checked_against'];

        return $inside['addresses'];
    }

    /**
     * The public rules alone.
     *
     * @return list<string>
     *
     * @throws UnsafeOdooHostException
     */
    private function assertPublic(string $url): array
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeOdooHostException("Odoo URL could not be parsed: {$url}", messageAr: "تعذّرت قراءة عنوان Odoo: {$url}");
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new UnsafeOdooHostException(
                "Odoo URL must use https, got '{$parts['scheme']}'.",
                messageAr: "يجب أن يبدأ عنوان Odoo بـ https، والمكتوب هو '{$parts['scheme']}'.",
            );
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeOdooHostException('Odoo URL must not embed credentials.', messageAr: 'لا تكتب اسم مستخدم ولا كلمة مرور داخل عنوان Odoo.');
        }

        // `parse_url` leaves the brackets on an IPv6 literal, so `https://[::1]/` arrives here as
        // the host `[::1]` — which matches no allowlist entry and is not a valid IP to
        // `filter_var` either, so it used to fall through to DNS and resolve nothing.
        $host = trim(strtolower($parts['host']), '[]');
        $port = $parts['port'] ?? AuthorizedHosts::USUAL_PORT;
        $portIsOpenForAll = in_array($port, $this->allowedPorts, true);

        if (! $this->hostIsAllowed($host)) {
            // Named in both languages, and pointing at a screen rather than at a file on the
            // server: the person who reads this is the owner adding an Odoo account, and the old
            // wording sent them to an environment variable on a machine they cannot log into.
            // The port with it, so that they are not sent there a second time for it.
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' is not authorised for this installation. "
                .'Authorise it '.($portIsOpenForAll ? '' : "together with its port {$port} ")
                .'under Authorised hosts on the Odoo accounts page of Administration, then try again.',
                messageAr: "مضيف أودو '{$host}' غير مُصرَّح به لهذا التثبيت. "
                    .'صرِّح به '.($portIsOpenForAll ? '' : "مع منفذه {$port} ")
                    .'من «المضيفات المُصرَّح بها» في صفحة حسابات أودو ضمن الإدارة، ثم أعد المحاولة.',
            );
        }

        if (! $portIsOpenForAll && ! in_array($port, $this->portsOf === null ? [] : ($this->portsOf)($host), true)) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' is authorised, but port {$port} is not allowed on it. "
                .'Allow the port with the host under Authorised hosts on the Odoo accounts page of Administration, then try again.',
                messageAr: "مضيف أودو '{$host}' مُصرَّح به، لكن المنفذ {$port} غير مسموح به فيه. "
                    .'اسمح بالمنفذ مع المضيف من «المضيفات المُصرَّح بها» في صفحة حسابات أودو ضمن الإدارة، ثم أعد المحاولة.',
            );
        }

        if (! $this->resolveDns) {
            return [];
        }

        return $this->assertResolvesPublicly($host);
    }

    private function hostIsAllowed(string $host): bool
    {
        return AuthorizedHosts::names($this->allowedHosts instanceof \Closure ? ($this->allowedHosts)() : $this->allowedHosts, $host);
    }

    /**
     * @return list<string> every address judged public for this host
     */
    private function assertResolvesPublicly(string $host): array
    {
        // A literal IP in the host position is checked directly. Nothing is returned to pin: the
        // name the client will resolve is already the address this judged.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->assertIpIsPublic($host, $host);

            return [];
        }

        $answer = $this->lookUp($host);

        // A host we cannot resolve is refused rather than optimistically allowed.
        if (! $answer['resolved']) {
            throw new UnsafeOdooHostException("Odoo host '{$host}' did not resolve.", ['category' => 'dns_failure'], messageAr: "لا يوجد عنوان للمضيف '{$host}'. تأكد من كتابته.");
        }

        $judged = [];

        foreach ($answer['addresses'] as $ip) {
            $this->assertIpIsPublic($ip, $host);
            $judged[] = trim($ip, '[]');
        }

        // An answer with no address in it is not an answer. `dns_get_record` returns CNAME and
        // other record types alongside, and a host whose whole answer carried no `ip` or `ipv6`
        // key used to pass this method having examined nothing at all — the same shape of
        // vacuous pass as a scanner that scans no files.
        if ($judged === []) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' resolved, but to no address this guard could examine.",
                ['category' => 'dns_failure'],
                messageAr: "المضيف '{$host}' موجود، لكن بلا عنوان يمكن فحصه.",
            );
        }

        return $judged;
    }

    /**
     * What a host name answers with, and whether it answered at all.
     *
     * The two are different and the caller refuses them differently: a name that resolves to
     * nothing is refused as unresolvable, a name whose whole answer carried no address is refused
     * as unexaminable. Collapsing them would lose the second, which was itself a fix.
     *
     * @return array{resolved: bool, addresses: list<string>}
     */
    private function lookUp(string $host): array
    {
        if ($this->resolver !== null) {
            $addresses = array_values(array_filter(
                ($this->resolver)($host),
                static fn (string $address): bool => trim($address) !== '',
            ));

            return ['resolved' => $addresses !== [], 'addresses' => $addresses];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        if ($records === []) {
            // Fall back to the system resolver.
            $ip = gethostbyname($host);

            return $ip === $host
                ? ['resolved' => false, 'addresses' => []]
                : ['resolved' => true, 'addresses' => [$ip]];
        }

        $addresses = [];

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($ip !== null) {
                $addresses[] = (string) $ip;
            }
        }

        // Records came back. Whether any of them carried an address is the caller's question.
        return ['resolved' => true, 'addresses' => $addresses];
    }

    /**
     * The `CURLOPT_RESOLVE` entry that pins a request to the addresses this guard judged.
     *
     * Handed the result of {@see self::assertSafe()} rather than resolving again, because a
     * second lookup is a second answer and the point of pinning is that the request reaches the
     * one that was examined.
     *
     * @param  list<string>  $addresses  as `assertSafe()` returned them
     * @return array<int, list<string>|bool> cURL options, empty where there is nothing to pin
     */
    public static function pinnedTo(string $url, array $addresses): array
    {
        return PublicAddress::pin($url, $addresses);
    }

    private function assertIpIsPublic(string $ip, string $host): void
    {
        $ip = trim($ip, '[]');
        $refused = PublicAddress::whyNot($ip);

        if ($refused === null) {
            return;
        }

        if ($refused['version'] === 0) {
            throw new UnsafeOdooHostException("Odoo host '{$host}' resolved to an invalid address.", messageAr: "يشير المضيف '{$host}' إلى عنوان غير صالح.");
        }

        if ($refused['version'] === 6) {
            throw new UnsafeOdooHostException(
                "Odoo host '{$host}' resolves to a non-public IPv6 address ({$ip}, {$refused['why']}).",
                ['category' => 'address_not_public'],
                messageAr: "يشير المضيف '{$host}' إلى عنوان IPv6 غير عام ({$ip}).",
            );
        }

        // Both forms, because the one the owner typed is the one they will search the
        // configuration for and the plain one is the one that says why it was refused.
        $named = $ip === $refused['address'] ? $ip : "{$ip} = {$refused['address']}";

        throw new UnsafeOdooHostException(
            "Odoo host '{$host}' resolves to a non-public address ({$named}).",
            ['category' => 'address_not_public'],
            messageAr: "يشير المضيف '{$host}' إلى عنوان غير عام ({$named}).",
        );
    }
}
