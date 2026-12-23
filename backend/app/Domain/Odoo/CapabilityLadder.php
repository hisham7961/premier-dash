<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\CircuitOpenException;
use App\Domain\Odoo\Exceptions\OdooAuthenticationException;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Exceptions\OdooTransportException;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\RedirectDestination;
use App\Domain\Support\Redactor;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\Lang;

/**
 * What a connection has actually been shown to be able to do, rung by rung.
 *
 * The owner's second account displayed a healthy tick, a verified timestamp and the words
 * *"Connected. 0 company(ies) visible"* while every one of thirty-three field discoveries failed.
 * The reason was a client that read a login redirect as an answer, which is fixed; the reason it
 * could be *presented* that way is this: "healthy" was written from one probe whose only test was
 * that nothing threw. One reachable endpoint was being published as a working integration.
 *
 * So the question is asked in eight parts, in the order a request meets them, and each is answered
 * by a call rather than inferred:
 *
 *  1. **Server reachable** — something answered at the configured address.
 *  2. **Authentication** — and it was Odoo, accepting this key for this database.
 *  3. **Version detected** — which Odoo, in its own words.
 *  4. **API supported** — a series this platform has been tested against.
 *  5. **Field discovery** — `fields_get` returned a map for a model the sync needs.
 *  6. **Company access** — at least one company is visible to the integration user.
 *  7. **Data access** — a business model answers a read.
 *  8. **Synchronisation** — something has actually come across.
 *
 * Five of those are **required**: a connection is not healthy without them. The version and the
 * series are reported and do not block, because a server that will not name itself can still be
 * read from and this platform refuses to assume a version it did not read (V3 §10).
 * Synchronisation is a fact about history rather than about the connection, so the caller supplies
 * it — {@see self::withSynchronisation()} — and a connection that has never synchronised is not
 * thereby unhealthy; it is a connection nothing has been read through yet, which the ladder says
 * in as many words.
 *
 * A rung that was never reached is `not_attempted`, never `passed` and never `failed`: once the
 * key is refused, nothing below it has been tested, and saying so is the whole point.
 */
final class CapabilityLadder
{
    public const REACHABLE = 'server_reachable';

    public const AUTHENTICATION = 'authentication';

    public const VERSION = 'version_detected';

    public const API = 'api_supported';

    public const FIELD_DISCOVERY = 'field_discovery';

    public const COMPANY_ACCESS = 'company_access';

    public const DATA_ACCESS = 'data_access';

    public const SYNCHRONISATION = 'synchronisation';

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const NOT_ATTEMPTED = 'not_attempted';

    /** In the order a request meets them, which is the order they are shown in. */
    public const RUNGS = [
        self::REACHABLE,
        self::AUTHENTICATION,
        self::VERSION,
        self::API,
        self::FIELD_DISCOVERY,
        self::COMPANY_ACCESS,
        self::DATA_ACCESS,
        self::SYNCHRONISATION,
    ];

    /** The rungs without which a connection is not healthy, whatever else passed. */
    public const REQUIRED = [
        self::REACHABLE,
        self::AUTHENTICATION,
        self::FIELD_DISCOVERY,
        self::COMPANY_ACCESS,
        self::DATA_ACCESS,
    ];

    /**
     * The model a business read is proven against.
     *
     * A partner, because every Odoo database has the model whatever modules are installed, and
     * because this platform reads it on every account. The count is of the whole table and a
     * nought is a real answer — an empty database is not a refused one — which is sound now that
     * `searchCount` refuses a reply that is not a number instead of answering nought for it.
     */
    private const BUSINESS_MODEL = 'res.partner';

    /**
     * @param  array<string, array{state: string, detail: ?string, detail_ar: ?string, category?: string}>  $rungs
     */
    private function __construct(private readonly array $rungs) {}

    /**
     * Ask the server, rung by rung, stopping at the first required one that fails.
     *
     * Five calls at most, and only when somebody asked for a connection test: this is not run on
     * a page load. A failure classifies into reachability or authentication from the exception's
     * own type and code, never from its message — {@see Redactor} is what reaches a stored field.
     */
    public static function probe(OdooProvider $provider): self
    {
        $rungs = array_fill_keys(self::RUNGS, ['state' => self::NOT_ATTEMPTED, 'detail' => null, 'detail_ar' => null]);

        try {
            // The lightest authenticated read there is: a count of companies over a domain no
            // record can satisfy. It reads no row and it is refused exactly when reads are.
            $provider->searchCount('res.company', [['id', '=', 0]]);

            $rungs[self::REACHABLE] = self::pass('Odoo answered at the configured address.', 'أجاب أودو على العنوان المُعدّ.');
            $rungs[self::AUTHENTICATION] = self::pass(
                'The API key was accepted for this database.',
                'قُبل مفتاح الواجهة لهذه القاعدة.',
            );
        } catch (OdooException $e) {
            $e = self::orTheProtocolIsNotThere($provider, $e);

            return new self(self::stopAt($rungs, self::rungFor($e), $e));
        }

        /*
         * The series the server names NOW, not the one the connection has on file.
         *
         * `ServerIdentity::of()` reads the stored column, and on a first test there is nothing in
         * it — the controller writes it from this very probe. Reading it here would report "not
         * known" for a server that had just named itself.
         */
        $version = $provider->version();
        $series = ServerIdentity::readSeries($version)['series'];

        $rungs[self::VERSION] = $series === null
            ? self::fail(
                'The server did not say which version it is, so none is assumed. This stops nothing.',
                'لم يذكر الخادم إصداره، فلا يُفترَض أيّ إصدار. لا يوقف ذلك شيئاً.',
            )
            : self::pass('Odoo reported series '.$series.'.', 'أبلغ أودو عن الإصدار '.$series.'.');

        /*
         * Tested against, or merely answering. Neither blocks: this platform refuses to ASSUME a
         * version it did not read, and it equally refuses to refuse a server that works. What it
         * does is say which, so that "we went live on a series nothing had been tested against"
         * is answerable later from the record rather than from memory.
         */
        $verified = in_array($series, ServerIdentity::VERIFIED[$provider->name()] ?? [], true);

        $rungs[self::API] = match (true) {
            $series === null => self::fail(
                'Not known, because the version is not known.',
                'غير معروف، لأن الإصدار غير معروف.',
            ),
            $verified => self::pass(
                'Series '.$series.' is one this platform has been tested against.',
                'الإصدار '.$series.' مما اختُبرت عليه هذه المنصّة.',
            ),
            default => self::fail(
                'Series '.$series.' answers, but this platform has not been tested against it.',
                'الإصدار '.$series.' يجيب، لكن هذه المنصّة لم تُختبَر عليه.',
            ),
        };

        try {
            $model = ModelRegistry::syncOrder()[0] ?? 'res.company';
            $fields = $provider->fieldsGet($model);

            $rungs[self::FIELD_DISCOVERY] = $fields === []
                ? self::fail(
                    'Odoo answered a request for '.$model."'s fields with no field at all, so no "
                    .'request can be built for it.',
                    'أجاب أودو عن طلب حقول '.$model.' بلا أي حقل، فلا يمكن بناء أي طلب له.',
                )
                : self::pass(
                    'Odoo described '.count($fields).' fields of '.$model.'.',
                    'وصف أودو '.count($fields).' حقلاً من '.$model.'.',
                );
        } catch (OdooException $e) {
            return new self(self::stopAt($rungs, self::FIELD_DISCOVERY, $e));
        }

        try {
            $companies = $provider->searchRead('res.company', [], ['id', 'name'], 0, 20);

            $rungs[self::COMPANY_ACCESS] = $companies->records === []
                ? self::fail(
                    'The integration user can see no company at all, so nothing can be read in '
                    ."any company's context.",
                    'لا يرى مستخدم التكامل أي شركة، فلا يمكن قراءة شيء في سياق أي شركة.',
                )
                : self::pass(
                    'Companies the integration user can see: '.count($companies->records).'.',
                    'الشركات التي يراها مستخدم التكامل: '.count($companies->records).'.',
                );
        } catch (OdooException $e) {
            return new self(self::stopAt($rungs, self::COMPANY_ACCESS, $e));
        }

        if ($rungs[self::COMPANY_ACCESS]['state'] === self::FAILED) {
            return new self($rungs);
        }

        try {
            $count = $provider->searchCount(self::BUSINESS_MODEL, []);

            $rungs[self::DATA_ACCESS] = self::pass(
                'A read of '.self::BUSINESS_MODEL.' was answered. Records: '.$count.'.',
                'أُجيبت قراءة '.self::BUSINESS_MODEL.'. عدد السجلات: '.$count.'.',
            );
        } catch (OdooException $e) {
            return new self(self::stopAt($rungs, self::DATA_ACCESS, $e));
        }

        return new self($rungs);
    }

    /**
     * The synchronisation rung, which is a fact about history and not about the connection.
     *
     * `null` leaves it `not_attempted` — nobody has looked — which is different from a run that
     * failed and different again from one that has never been started.
     */
    public function withSynchronisation(?bool $succeeded, ?string $detail = null, ?string $detailAr = null): self
    {
        $rungs = $this->rungs;

        $rungs[self::SYNCHRONISATION] = match ($succeeded) {
            true => self::pass(
                $detail ?? 'Records have come across from this account.',
                $detailAr ?? 'وصلت سجلات من هذا الحساب.',
            ),
            false => self::fail(
                $detail ?? 'No synchronisation has brought anything across yet.',
                $detailAr ?? 'لم تُحضِر أي مزامنة شيئاً بعدُ.',
            ),
            null => ['state' => self::NOT_ATTEMPTED, 'detail' => $detail, 'detail_ar' => $detailAr],
        };

        return new self($rungs);
    }

    /**
     * Whether every REQUIRED rung has actually been shown to work.
     *
     * This, and nothing else, is what may write `health_state = healthy`.
     */
    public function verified(): bool
    {
        foreach (self::REQUIRED as $rung) {
            if (($this->rungs[$rung]['state'] ?? self::NOT_ATTEMPTED) !== self::PASSED) {
                return false;
            }
        }

        return true;
    }

    /** The first required rung that is not passing, or null where all of them are. */
    public function failedAt(): ?string
    {
        foreach (self::REQUIRED as $rung) {
            if (($this->rungs[$rung]['state'] ?? self::NOT_ATTEMPTED) !== self::PASSED) {
                return $rung;
            }
        }

        return null;
    }

    /** What kind of refusal stopped it, by the name `SyncFailure` has advice for, or null where nothing refused. */
    public function category(): ?string
    {
        return $this->rungs[$this->failedAt() ?? '']['category'] ?? null;
    }

    /** What was said at the first required rung that is not passing. */
    public function said(): ?string
    {
        return $this->rungs[$this->failedAt() ?? '']['detail'] ?? null;
    }

    /** Whether Odoo answered and accepted the key, whatever it withheld afterwards. */
    public function signedIn(): bool
    {
        return $this->stateOf(self::AUTHENTICATION) === self::PASSED;
    }

    /** The state of one rung, for a caller that needs to ask about one. */
    public function stateOf(string $rung): string
    {
        return $this->rungs[$rung]['state'] ?? self::NOT_ATTEMPTED;
    }

    /**
     * The ladder on the wire: one entry per rung, in order, each saying what it is.
     *
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        $out = [];

        foreach (self::RUNGS as $rung) {
            $out[] = [
                'capability' => $rung,
                'state' => $this->rungs[$rung]['state'],
                'required' => in_array($rung, self::REQUIRED, true),
                'title' => self::titleOf($rung),
                'detail' => $this->rungs[$rung]['detail'],
                'detail_ar' => $this->rungs[$rung]['detail_ar'],
                // What to look up the advice by. Only a refusal has one.
                'category' => $this->rungs[$rung]['category'] ?? null,
            ];
        }

        return $out;
    }

    /** @return array{en: string, ar: string} */
    public static function titleOf(string $rung): array
    {
        return match ($rung) {
            self::REACHABLE => ['en' => 'Server reachable', 'ar' => 'الخادم قابل للوصول'],
            self::AUTHENTICATION => ['en' => 'Authentication successful', 'ar' => 'نجحت المصادقة'],
            self::VERSION => ['en' => 'Version detected', 'ar' => 'اكتُشف الإصدار'],
            self::API => ['en' => 'API supported', 'ar' => 'الواجهة مدعومة'],
            self::FIELD_DISCOVERY => ['en' => 'Field discovery successful', 'ar' => 'نجح اكتشاف الحقول'],
            self::COMPANY_ACCESS => ['en' => 'Company access verified', 'ar' => 'تحقَّق الوصول إلى الشركات'],
            self::DATA_ACCESS => ['en' => 'Data access verified', 'ar' => 'تحقَّق الوصول إلى البيانات'],
            self::SYNCHRONISATION => ['en' => 'Synchronisation successful', 'ar' => 'نجحت المزامنة'],
            default => ['en' => $rung, 'ar' => $rung],
        };
    }

    /**
     * Whether an account's STORED ladder shows every required rung passed.
     *
     * Read from the column rather than probed, because the callers are a preflight and a screen: a
     * check that reached Odoo to find out whether Odoo can be reached would fail for the reason it
     * exists to report, and would do it thirty times a cycle.
     *
     * **False when there is no ladder at all.** A connection nobody has probed has not been shown
     * able to do anything, and treating silence as a pass is the direction that ends with an
     * account being handed thirty datasets it cannot read one record for.
     */
    public static function storedIsVerified(OdooConnection $connection): bool
    {
        $stored = $connection->capability_ladder;

        if (! is_array($stored) || $stored === []) {
            return false;
        }

        $passed = [];

        foreach ($stored as $rung) {
            if (! is_array($rung)) {
                continue;
            }

            $capability = (string) ($rung['capability'] ?? '');

            if (in_array($capability, self::REQUIRED, true) && ($rung['state'] ?? null) === self::PASSED) {
                $passed[] = $capability;
            }
        }

        // Present as well as passed: a ladder carrying only the two rungs that passed would
        // otherwise read as a complete one.
        return array_diff(self::REQUIRED, $passed) === [];
    }

    /**
     * The first required rung an account's stored ladder did not pass, or null.
     *
     * The reason a preflight gives, so an owner is sent to the step that failed rather than to the
     * end of a list. Null where the ladder is whole, and null also where there is none — the caller
     * says "not probed" in that case, which is a different sentence from "failed at X".
     */
    public static function storedFailedAt(OdooConnection $connection): ?string
    {
        $stored = $connection->capability_ladder;

        if (! is_array($stored) || $stored === []) {
            return null;
        }

        $states = [];

        foreach ($stored as $rung) {
            if (is_array($rung) && isset($rung['capability'])) {
                $states[(string) $rung['capability']] = $rung['state'] ?? null;
            }
        }

        foreach (self::REQUIRED as $required) {
            if (($states[$required] ?? null) !== self::PASSED) {
                return $required;
            }
        }

        return null;
    }

    /**
     * Which rung an exception belongs to.
     *
     * Reachability and authentication are told apart by what failed, not by what the message
     * says. A transport error, an unsafe host or an open breaker means nothing answered; anything
     * else here means something did, and refused.
     */
    private static function rungFor(OdooException $e): string
    {
        if ($e instanceof OdooTransportException
            || $e instanceof UnsafeOdooHostException
            || $e instanceof CircuitOpenException) {
            return self::REACHABLE;
        }

        if ($e instanceof OdooAuthenticationException || $e instanceof OdooPermissionException) {
            return self::AUTHENTICATION;
        }

        /*
         * A redirect is Odoo declining to serve the request, and every kind of it fails here, at
         * authentication — including the database selector. That one is not a *credential* problem
         * and its advice says so, but the rung it fails at is the same: the request was never
         * authenticated, so nothing below this rung has been established and the ladder must not
         * claim otherwise. Where the fix lies is `SyncFailure`'s business, not this ladder's.
         *
         * `redirect_to_another_host` too. Something answered at the address, which is why
         * `REACHABLE` is still marked passed below — but what answered was not Odoo, and an
         * authentication nobody performed is not an authentication that succeeded.
         *
         * `not_configured` is this platform having nothing to send.
         */
        $authentication = [
            'auth', 'permission', 'not_configured', 'database_unknown', 'protocol_not_there',
            ...RedirectDestination::ALL,
            // Rows written before the destination was read.
            'redirected',
        ];

        return in_array($e->errorCode, $authentication, true)
            ? self::AUTHENTICATION
            : self::REACHABLE;
    }

    /**
     * What stopped the first question, or what is behind it where the server has not got the protocol.
     *
     * An Odoo 17 does not know the address JSON-2 asks at, and answers as a server would that is no Odoo
     * at all. It says to anybody which version it is, and that tells the two apart.
     */
    private static function orTheProtocolIsNotThere(OdooProvider $provider, OdooException $e): OdooException
    {
        if ($e->kind() !== 'endpoint_missing') {
            return $e;
        }

        $series = ServerIdentity::readSeries($provider->version())['series'];

        return OdooProtocol::existsIn($provider->name(), $series) ? $e : new OdooRequestException(
            "This server says it is Odoo {$series}, and that version does not have the protocol it was asked in. "
            .'Nothing was read.',
            'protocol_not_there',
            ['protocol' => $provider->name(), 'series' => $series, 'category' => 'protocol_not_there'],
        );
    }

    /**
     * Mark the rung that failed, and leave everything after it untested.
     *
     * Rungs BEFORE the failure keep whatever they had: a key refused at `field_discovery` was
     * still accepted at `authentication`, and saying otherwise would send the owner to the wrong
     * setting.
     *
     * @param  array<string, array{state: string, detail: ?string, detail_ar: ?string}>  $rungs
     * @return array<string, array{state: string, detail: ?string, detail_ar: ?string, category?: string}>
     */
    private static function stopAt(array $rungs, string $failed, OdooException $e): array
    {
        $message = Redactor::string($e->getMessage());

        /*
         * A refusal is itself an answer, so the address was fine.
         *
         * Only a transport failure says nothing answered. Everything else — a key refused, a
         * redirect to a login page, a model forbidden — reached Odoo, and reporting "server
         * unreachable" for it would send the owner to check an address that is correct. The rung
         * is therefore marked passed here rather than left untested.
         */
        if ($failed !== self::REACHABLE && $rungs[self::REACHABLE]['state'] === self::NOT_ATTEMPTED) {
            $rungs[self::REACHABLE] = self::pass(
                'Odoo answered at the configured address, and refused the request.',
                'أجاب أودو على العنوان المُعدّ، ورفض الطلب.',
            );
        }

        // Odoo's own words come in one language. An Arabic reader is given the name this platform has
        // for the refusal, and the words only where it has none.
        $named = 'odoo.failure.'.$e->kind().'.title';

        $rungs[$failed] = [
            ...self::fail($message, Lang::hasForLocale($named, 'ar') ? (string) __($named, [], 'ar') : $message),
            'category' => $e->kind(),
        ];

        return $rungs;
    }

    /** @return array{state: string, detail: string, detail_ar: string} */
    private static function pass(string $detail, string $detailAr): array
    {
        return self::state(self::PASSED, $detail, $detailAr);
    }

    /** @return array{state: string, detail: string, detail_ar: string} */
    private static function fail(string $detail, string $detailAr): array
    {
        return self::state(self::FAILED, $detail, $detailAr);
    }

    /** @return array{state: string, detail: string, detail_ar: string} */
    private static function state(string $state, string $detail, string $detailAr): array
    {
        return ['state' => $state, 'detail' => $detail, 'detail_ar' => $detailAr];
    }
}
