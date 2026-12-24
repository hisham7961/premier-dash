<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use App\Domain\Support\HostNames;

/**
 * What a host name actually resolves to, so the addresses can be judged before anything is fetched.
 *
 * A class rather than two calls inline, for two reasons and both of them are about being able to
 * prove the SSRF controls work.
 *
 * **A test cannot resolve a host it invented.** `tax.example.gov` has no A record, so a fetcher that
 * resolved inline could only be tested against hosts that really exist — which means the private-range
 * refusal, the case the control exists for, could never be driven at all. Bound in the container, this
 * is replaced in a test by a resolver that answers `127.0.0.1` for a name, and the refusal is then
 * asserted rather than assumed.
 *
 * **Resolution is the check, and it has to be the same resolution.** A fetcher that resolves a host to
 * judge it and then hands the *name* to an HTTP client has judged one answer and fetched another: a
 * name whose DNS record changes between the two requests — a DNS rebind — passes the check and
 * reaches the address the check would have refused. This class is where that gap is visible, and
 * {@see SourceFetcher} closes it by pinning the request to the address it judged.
 */
class HostResolver extends HostNames {}
