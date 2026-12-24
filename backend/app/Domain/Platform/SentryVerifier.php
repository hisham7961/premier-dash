<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Support\AddressRefused;
use App\Domain\Support\PublicAddress;
use App\Domain\Support\PublicRequest;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proves a monitoring connection by using it — V4-OPS.
 *
 * A key typed with a trailing space looks perfect in the form and fails on the first real call. The
 * owner has already been shown one connection that reported itself healthy while every dataset
 * under it failed, so nothing on this platform is presented as working because a field was filled
 * in.
 *
 * ## It sends a real event, and says so
 *
 * The only way to prove a DSN works is to post to it, so that is what happens — a deliberate,
 * clearly-labelled test event with no business content whatsoever: no message from a fault, no
 * trace, no route, no person. The owner is told, in the result, that one was sent, because a
 * verification that quietly created a row in their monitoring would be a surprise in somebody
 * else's system.
 *
 * ## And it reports what failed, not that something did
 *
 * `303`, `401`, `connect_failed` and `dsn_refused` are different problems with different fixes, and
 * the owner's own instruction on the Odoo connection was not to collapse them — *"Do not assume HTTP
 * 303 conclusively means an invalid API key."*
 */
final class SentryVerifier
{
    public function __construct(private readonly IntegrationVault $vault) {}

    /**
     * Try the connection.
     *
     * @return array{ok: bool, code: string|null, detail: string|null, detail_ar: string|null, test_event_sent: bool}
     */
    public function verify(?User $by = null): array
    {
        $row = PlatformIntegration::forProvider(IntegrationProvider::SENTRY);

        if (! $row->exists || ! $row->isConfigured()) {
            return $this->fail($by, 'not_configured', 'No DSN has been saved yet.', 'لم يُحفظ عنوان إرسال بعد.');
        }

        $dsn = $this->parse((string) $row->publicValue('dsn', ''));

        if ($dsn === null) {
            /*
             * Refused before any request. A DSN that does not parse, is not https, or points at a
             * private address is not a connection problem — it is a value this platform will not
             * post to, and saying "could not connect" would send the owner looking at their network.
             */
            return $this->fail(
                $by,
                'dsn_refused',
                'The DSN is not an https Sentry address with a project id, or it points at a private network.',
                'عنوان الإرسال ليس عنوان سنتري آمناً بمعرِّف مشروع، أو أنه يشير إلى شبكة خاصة.',
            );
        }

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-Sentry-Auth' => 'Sentry sentry_version=7, sentry_client=premier-dash/1, sentry_key='.$dsn['key'],
            ])
                // Before the ones below: whatever the name leads to is judged, and the report goes there.
                ->withOptions(app(PublicRequest::class)->optionsFor($dsn['store']))
                ->timeout(8)
                ->connectTimeout(4)
                ->withoutRedirecting()
                ->post($dsn['store'], [
                    'event_id' => str_replace('-', '', (string) Str::uuid()),
                    'timestamp' => now()->toIso8601String(),
                    'platform' => 'php',
                    'level' => 'info',
                    'logger' => 'premier-dash.verification',

                    /*
                     * No business content at all. Not a fault's message, not a trace, not a route,
                     * not a person — a verification event is a handshake, and a handshake that
                     * carried this platform's data would be the first leak rather than the proof
                     * that leaks are controlled.
                     */
                    'message' => 'Premier Dash connection test. No business data is included in this event.',
                    'tags' => ['verification' => 'true'],
                ]);
        } catch (AddressRefused $e) {
            return $e->reason === AddressRefused::NOT_PUBLIC
                ? $this->fail(
                    $by,
                    'dsn_refused',
                    'The name in the DSN leads to an address that is not public. Nothing was sent.',
                    'يشير الاسم الوارد في عنوان الإرسال إلى عنوان غير عام، فلم يُرسل شيء.',
                )
                : $this->fail(
                    $by,
                    'connect_failed',
                    'The name in the DSN leads to no address. Check how it is written.',
                    'لا يوجد عنوان للاسم الوارد في عنوان الإرسال. تأكد من كتابته.',
                );
        } catch (Throwable) {
            return $this->fail(
                $by,
                'connect_failed',
                'The request did not reach the monitoring service.',
                'لم يصل الطلب إلى خدمة المراقبة.',
            );
        }

        $status = $response->status();

        if ($response->successful()) {
            $this->vault->recordCheck(IntegrationProvider::SENTRY, true, null, null, $by);

            return [
                'ok' => true,
                'code' => null,
                'detail' => 'A test event was accepted. It will appear in your monitoring project.',
                'detail_ar' => 'قُبل حدث اختباري، وسيظهر في مشروع المراقبة لديك.',
                'test_event_sent' => true,
            ];
        }

        /*
         * Each status says something different, and the owner's own rule from the Odoo work applies
         * here: a redirect is not proof of a bad key.
         */
        [$code, $detail, $detailAr] = match (true) {
            $status === 401, $status === 403 => [
                'rejected',
                'The monitoring service refused the key in the DSN.',
                'رفضت خدمة المراقبة المفتاح الموجود في عنوان الإرسال.',
            ],
            $status === 404 => [
                'no_such_project',
                'The project id in the DSN does not exist on that server.',
                'معرِّف المشروع في عنوان الإرسال غير موجود على ذلك الخادم.',
            ],
            $status >= 300 && $status < 400 => [
                'redirected',
                'The address answered with a redirect, which was not followed. The DSN may point at '
                    .'a proxy or an old host rather than at the ingest endpoint.',
                'ردّ العنوان بإعادة توجيه لم تُتَّبع. قد يشير عنوان الإرسال إلى وسيط أو مضيف قديم '
                    .'بدل نقطة الاستقبال.',
            ],
            $status === 429 => [
                'rate_limited',
                'The monitoring service is rate limiting this project right now.',
                'تحدّ خدمة المراقبة من معدل هذا المشروع حالياً.',
            ],
            default => [
                'http_'.$status,
                'The monitoring service answered '.$status.'.',
                'ردّت خدمة المراقبة بالرمز '.$status.'.',
            ],
        };

        return $this->fail($by, $code, $detail, $detailAr, testEventSent: true);
    }

    /**
     * @return array{ok: bool, code: string|null, detail: string|null, detail_ar: string|null, test_event_sent: bool}
     */
    private function fail(
        ?User $by,
        string $code,
        string $detail,
        string $detailAr,
        bool $testEventSent = false,
    ): array {
        $this->vault->recordCheck(IntegrationProvider::SENTRY, false, $code, $detail, $by);

        return [
            'ok' => false,
            'code' => $code,
            'detail' => $detail,
            'detail_ar' => $detailAr,
            'test_event_sent' => $testEventSent,
        ];
    }

    /**
     * The same parse the forwarder uses, and for the same reasons.
     *
     * Duplicated deliberately rather than shared: the forwarder's copy must stay silent and the
     * verifier's must explain, and a shared parser would have to serve both — which in practice
     * means one of the two gets the behaviour that suits the other.
     *
     * @return array{key: string, store: string}|null
     */
    private function parse(string $dsn): ?array
    {
        $parts = parse_url($dsn);

        if (! is_array($parts)) {
            return null;
        }

        $host = (string) ($parts['host'] ?? '');
        $path = trim((string) ($parts['path'] ?? ''), '/');

        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || ($parts['user'] ?? '') === '') {
            return null;
        }

        if (! ctype_digit($path)) {
            return null;
        }

        $literal = trim(mb_strtolower($host), '[]');

        if (in_array($literal, ['localhost', 'localhost.localdomain', '127.0.0.1', '::1'], true)
            || str_ends_with($literal, '.localhost')
            || str_ends_with($literal, '.internal')
            || str_ends_with($literal, '.local')) {
            return null;
        }

        if (filter_var($literal, FILTER_VALIDATE_IP) !== false
            && ! PublicAddress::is($literal)) {
            return null;
        }

        return ['key' => (string) $parts['user'], 'store' => 'https://'.$host.'/api/'.$path.'/store/'];
    }
}
