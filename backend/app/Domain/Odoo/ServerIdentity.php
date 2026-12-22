<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * What one Odoo server is, and whether this platform has actually been tested against it.
 *
 * V3 §10 asks for a version-aware architecture and, in the same breath, says: "Do not claim
 * support for an untested version." Those pull in opposite directions unless the platform is
 * explicit about which versions it has been tested against, so that is what this class is —
 * the registry of verified series, and the sentence a reader gets when their server is not
 * one of them.
 *
 * Only ONE series is verified: Odoo 19 over JSON-2, which is what `Odoo19SyncCompatibilityTest`
 * exercises end to end. Odoo introduced the JSON-2 endpoint (`/json/2/<model>/<method>`) in 19;
 * against 18 and earlier it does not exist, so pointing this platform at an Odoo 16 server and
 * switching to live produces a 404 on every call and an owner with no idea why. Saying so
 * before the switch is the whole point.
 *
 * The two older protocols are written, and are tried here only with invented answers. What was
 * tried over one protocol says nothing about another, so an account is asked about by the one it
 * speaks: Odoo 19 read over XML-RPC is not a verified server.
 *
 * §9's twenty per-connection fields include hosting type and edition. Neither is DETECTED,
 * and the honest reason is in the migration: `ir.module.module` — the only model that would
 * answer the edition question — is restricted to the system group by Odoo's own ACLs, so a
 * correctly minimal read-only integration user is refused. They are therefore declared by the
 * owner and labelled as declared. Nothing in the platform relies on them: what it relies on is
 * the capability probe, which asks the server itself, model by model. That is also §10's own
 * instruction — "do not assume an edition or hosting choice determines actual installed
 * modules".
 */
final class ServerIdentity
{
    /**
     * Series this codebase has been tested against, per transport.
     *
     * A series goes in here when a test in this repository exercises it, not when it is
     * believed to work. Adding one without that test is the claim §10 forbids.
     *
     * @var array<string, list<string>>
     */
    public const VERIFIED = [
        'json2' => ['19.0'],
    ];

    /**
     * The one real server any of this has read, as the owner declares it. It was read by the owner's
     * own installation: nothing in this repository ever contacts a server.
     *
     * @var array{transport: string, series: string, edition: string, hosting_type: string}
     */
    public const READ_FOR_REAL = ['transport' => 'json2', 'series' => '19.0', 'edition' => 'enterprise', 'hosting_type' => 'odoo_online'];

    /** @var list<string> */
    public const HOSTING_TYPES = ['odoo_online', 'odoo_sh', 'self_hosted', 'other'];

    /** @var list<string> */
    public const EDITIONS = ['enterprise', 'community'];

    public function __construct(
        public readonly string $transport,
        public readonly ?string $series,
        public readonly ?int $major,
        public readonly ?string $hostingType,
        public readonly ?string $edition,
        public readonly ?CarbonImmutable $detectedAt,
    ) {}

    public static function of(OdooConnection $connection): self
    {
        return new self(
            transport: self::spokenBy($connection),
            series: $connection->server_series,
            major: $connection->server_major !== null ? (int) $connection->server_major : null,
            hostingType: $connection->hosting_type,
            edition: $connection->edition,
            detectedAt: $connection->server_detected_at !== null
                ? CarbonImmutable::parse($connection->server_detected_at)
                : null,
        );
    }

    /** The protocol a live account speaks, or the demo fixtures, which speak none. */
    private static function spokenBy(OdooConnection $connection): string
    {
        return $connection->provider === 'json2'
            ? ($connection->protocol ?? OdooProtocol::DEFAULT)
            : (string) $connection->provider;
    }

    /**
     * Read the series out of whatever the version probe returned.
     *
     * Odoo reports `server_version` in several shapes depending on how it was asked —
     * "19.0", "19.0+e", "19.0-20260101", and `ir.module.module`'s `latest_version` for the
     * base module is "19.0.1.3". All of them start with the series. A probe that could not
     * answer returns nulls, and nulls stay nulls: a version this platform did not read is
     * not a version it may assume.
     *
     * @param  array<string, mixed>  $version  as returned by OdooProvider::version()
     * @return array{series: ?string, major: ?int}
     */
    public static function readSeries(array $version): array
    {
        $raw = $version['server_serie'] ?? $version['server_version'] ?? null;

        if (! is_string($raw) || $raw === '') {
            return ['series' => null, 'major' => null];
        }

        if (preg_match('/^(\d{1,2})\.(\d{1,2})/', $raw, $m) !== 1) {
            return ['series' => null, 'major' => null];
        }

        return ['series' => $m[1].'.'.$m[2], 'major' => (int) $m[1]];
    }

    /**
     * What the hostname suggests the hosting is — a SUGGESTION, for the setup wizard to
     * prefill (V3 §11 step 3, "select or automatically detect"), never written to the column
     * by the server.
     *
     * Odoo Online databases live on `*.odoo.com` and Odoo.sh ones on `*.odoo.com` too for a
     * production branch, so the two cannot be told apart from the hostname alone; `.odoo.sh`
     * is the staging and development form. Anything on the owner's own domain could be either
     * self-hosted or a custom domain pointed at Odoo Online, which is why this is a prefill
     * and the column stays the owner's answer.
     */
    public static function suggestHosting(string $baseUrl): ?string
    {
        $host = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        if (str_ends_with($host, '.odoo.sh')) {
            return 'odoo_sh';
        }

        if (str_ends_with($host, '.odoo.com')) {
            return 'odoo_online';
        }

        return null;
    }

    /**
     * Record what a connection test found. Nothing is written when it found nothing.
     *
     * @param  array<string, mixed>  $version
     */
    public static function record(OdooConnection $connection, array $version): bool
    {
        $read = self::readSeries($version);

        if ($read['series'] === null) {
            return false;
        }

        $connection->forceFill([
            'server_series' => $read['series'],
            'server_major' => $read['major'],
            'server_detected_at' => CarbonImmutable::now(),
        ])->save();

        return true;
    }

    /**
     * The same server, asked about a different transport.
     *
     * "Verified" is a claim about a transport against a series, not about a series alone, so
     * the question "may this connection go live?" has to be asked about the transport it is
     * about to use — not the one it is on. Asked of the current transport while a connection
     * is still on the demo fixtures, the answer is always `demo`, and the gate below would
     * never fire. A test caught exactly that.
     */
    public function as(string $transport): self
    {
        return new self(
            transport: $transport,
            series: $this->series,
            major: $this->major,
            hostingType: $this->hostingType,
            edition: $this->edition,
            detectedAt: $this->detectedAt,
        );
    }

    /**
     * `verified` — a test in this repository exercises this transport against this series.
     * `unverified` — the server answered, and nothing here has been tested against it.
     * `unknown` — the probe could not read a version. Not the same as unverified, and not
     *   treated as one: a server that will not say what it is may be any of them.
     * `demo` — the demo fixtures, which are not a server at all.
     */
    public function support(): string
    {
        if ($this->transport === 'mock') {
            return 'demo';
        }

        if ($this->series === null) {
            return 'unknown';
        }

        return in_array($this->series, self::VERIFIED[$this->transport] ?? [], true)
            ? 'verified'
            : 'unverified';
    }

    public function isVerified(): bool
    {
        return $this->support() === 'verified';
    }

    /**
     * One sentence a reader can act on, in both languages (V3 §11).
     *
     * @return array{en: string, ar: string}
     */
    public function describe(): array
    {
        $verified = implode(', ', self::VERIFIED['json2']);

        return match ($this->support()) {
            'demo' => [
                'en' => 'This connection serves the demo dataset. No Odoo server is contacted.',
                'ar' => 'يعرض هذا الاتصال بيانات تجريبية. لا يتم الاتصال بأي خادم أودو.',
            ],
            'verified' => [
                'en' => "Odoo {$this->series}, which this platform is tested against end to end.",
                'ar' => "أودو {$this->series}، وهي النسخة التي جرى اختبار المنصّة عليها بالكامل.",
            ],
            'unverified' => $this->transport === OdooProtocol::JSON2 ? [
                'en' => "This server reports Odoo {$this->series}. Premier has been tested against "
                    ."Odoo {$verified} only, over the JSON-2 endpoint that Odoo introduced in 19. On an "
                    .'earlier server that endpoint does not exist, so every read will fail. Nothing here '
                    .'claims to support this version.',
                'ar' => "يُبلِغ هذا الخادم أنّه أودو {$this->series}. جرى اختبار بريمير على أودو {$verified} فقط، "
                    .'عبر واجهة JSON-2 التي أضافتها أودو في الإصدار 19. لا توجد هذه الواجهة في الإصدارات الأقدم، '
                    .'فتفشل كل عمليات القراءة. لا تدّعي المنصّة دعم هذا الإصدار.',
            ] : [
                'en' => "This server reports Odoo {$this->series}, and this account reads it over an older protocol than "
                    ."JSON-2. Premier has been tested against Odoo {$verified} over JSON-2 only. The older protocols were "
                    .'tried with invented answers and never with a server. It may work, and nothing here claims that it does.',
                'ar' => "يُبلِغ هذا الخادم أنّه أودو {$this->series}، ويقرؤه هذا الحساب عبر بروتوكول أقدم من JSON-2. جرى اختبار "
                    ."بريمير على أودو {$verified} عبر JSON-2 فقط. أمّا البروتوكولات الأقدم فجُرّبت بإجابات مصطنعة ولم تُجرَّب مع "
                    .'خادم حقيقي. قد تعمل، ولا تدّعي المنصّة أنّها تعمل.',
            ],
            default => [
                'en' => 'This server did not say which version it runs. The version probe reads '
                    .'`ir.module.module`, which Odoo restricts to the system group, so a correctly '
                    .'minimal integration user is refused — that is expected and not a fault. '
                    .'Capability discovery asks the server what it exposes regardless.',
                'ar' => 'لم يُفصِح هذا الخادم عن إصداره. يقرأ فحص الإصدار النموذج `ir.module.module` الذي تقصره '
                    .'أودو على مجموعة النظام، فيُرفض المستخدم التكاملي محدود الصلاحيات — وهذا متوقّع وليس خطأ. '
                    .'يسأل اكتشاف القدرات الخادمَ عمّا يتيحه على أي حال.',
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'transport' => $this->transport,
            'series' => $this->series,
            'major' => $this->major,
            'detected_at' => $this->detectedAt?->toIso8601String(),
            'support' => $this->support(),
            // Declared by the owner, not read from Odoo. Named so on the way out, so nothing
            // downstream mistakes either for something the server said.
            'hosting_type' => $this->hostingType,
            'edition' => $this->edition,
            'declared' => ['hosting_type', 'edition'],
            'verified_series' => self::VERIFIED,
            'says' => $this->describe(),
        ];
    }
}
