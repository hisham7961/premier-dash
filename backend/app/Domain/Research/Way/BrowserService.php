<?php

declare(strict_types=1);

namespace App\Domain\Research\Way;

use App\Domain\Research\PageRead;
use App\Domain\Research\RendersPages;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Why;
use App\Domain\Support\CappedBody;
use App\Domain\Support\PrivateHost;
use App\Domain\Support\ReservedHosts;
use App\Models\ResearchAdapter;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The browser as it runs beside the platform (`infrastructure/renderer`): one address goes there, and the
 * page comes back as it stood once its script had run.
 *
 * Nothing else goes there: not who asks, not for what. The browser is another program that has met other
 * people's pages, so what it answers is read like any other answer from outside, up to a ceiling.
 */
final class BrowserService implements RendersPages
{
    /** What the service says instead of a page, and what that is here. */
    private const NO = [
        'timed_out' => [PageRead::FAILED, Why::TIMED_OUT],
        'too_large' => [PageRead::REFUSED, Why::TOO_LARGE],
        'led_elsewhere' => [PageRead::REFUSED, Why::LED_ELSEWHERE],
        'no_connection' => [PageRead::FAILED, Why::NO_CONNECTION],
        'certificate' => [PageRead::FAILED, Why::CERTIFICATE],
        'not_an_address' => [PageRead::REFUSED, Why::NOT_AN_ADDRESS],
        'closed' => [PageRead::REFUSED, Why::PATH_CLOSED],
        'robots' => [PageRead::REFUSED, Why::ROBOTS],
        'goes_round' => [PageRead::FAILED, Why::TOO_MANY_REDIRECTS],
        'busy' => [PageRead::PAUSED, Why::BROWSER_BUSY],
    ];

    /** Its own overhead: a page with every sign written out as six, and what stands round it. */
    private const ROOM = 7;

    public function __construct(private readonly AdapterDesk $desk, private readonly HostRules $rules, private readonly RobotsDesk $robots) {}

    public static function isSetUp(): bool
    {
        return self::url() !== '';
    }

    public function render(Address $address): Arrival
    {
        $arrival = $this->opened($address);
        $why = $arrival->no[1] ?? null;
        in_array($why, [Why::BROWSER_DOWN, Why::BROKEN_OFF], true) ? $this->desk->wentWrong(ResearchAdapter::BROWSER, $why) : $this->desk->wentWell(ResearchAdapter::BROWSER);

        return $arrival;
    }

    private function opened(Address $address): Arrival
    {
        $began = hrtime(true);
        $seconds = max(5, (int) config('premier.research.render_seconds'));
        $most = max(1, (int) config('premier.research.max_bytes'));
        $body = new CappedBody(self::ROOM * $most);

        try {
            $answer = $this->service($seconds + 10)->withOptions($body->options())->post('/render', [
                'address' => $address->url, 'agent' => Door::signature(), 'seconds' => $seconds,
                'bytes' => $most, 'requests' => (int) config('premier.research.render_requests'),
                // A page can ask for any address, and is given none that would not be read here either.
                'closed' => ['hosts' => $this->rules->closed(), 'robots' => $this->robots->kept($this->rules->of($address->host))->lines ?? []],
            ]);
            $told = json_decode((string) $body->of($answer), true, 8);
        } catch (Throwable) {
            $told = null;
        }

        $took = is_array($told) ? (int) ($told['milliseconds'] ?? 0) : intdiv(hrtime(true) - $began, 1_000_000);

        if (! is_array($told) || (! isset($told['no']) && ! is_string($told['html'] ?? null))) {
            return new Arrival($address, [PageRead::NEEDS_A_BROWSER, Why::BROWSER_DOWN], milliseconds: $took);
        }

        $bytes = max(0, (int) ($told['bytes'] ?? 0));

        if (isset($told['no'])) {
            return new Arrival($address, self::NO[$told['no']] ?? [PageRead::FAILED, Why::BROKEN_OFF], bytes: $bytes, milliseconds: $took);
        }

        $at = Address::of((string) ($told['address'] ?? ''));

        // It was told to stay on the site. That it did is looked at here once more.
        if ($at === null || $at->host !== $address->host) {
            return new Arrival($address, [PageRead::REFUSED, Why::LED_ELSEWHERE], bytes: $bytes, milliseconds: $took);
        }

        $headers = array_filter((array) ($told['headers'] ?? []), is_string(...));

        // What it hands over is a page that has been read, in the letters of this program.
        return new Arrival($at, null, (int) ($told['status'] ?? 0), $told['html'], ['content-type' => 'text/html; charset=utf-8'] + $headers, bytes: $bytes, milliseconds: $took, isWhole: ($told['complete'] ?? false) === true);
    }

    /** Whether it answers, and whether it keeps its pages in a cell. Asked by a job, because only the worker reaches it. */
    public function why(): ?string
    {
        try {
            $told = $this->service(5)->get('/health')->json();
        } catch (Throwable) {
            return Why::BROWSER_DOWN;
        }

        return match (true) {
            ! is_array($told) || ! array_key_exists('ready', $told) => Why::BROWSER_DOWN,
            ($told['sandbox'] ?? false) !== true => Why::BROWSER_OPEN,
            default => null,
        };
    }

    /** It stands inside, at an address the operator wrote down, and is reached without any proxy. */
    private function service(int $seconds): PendingRequest
    {
        return Http::baseUrl(self::url())->withOptions(['proxy' => '', 'allow_redirects' => false])->connectTimeout(3)->timeout($seconds)->asJson()->acceptJson();
    }

    /**
     * Inside and nowhere else, because what goes there names hosts of ours that are never to be opened. An
     * address inside that was opened for one Odoo account is that account's alone.
     */
    private static function url(): string
    {
        $url = rtrim(trim((string) config('premier.research.renderer_url')), '/');
        $host = (string) parse_url($url, PHP_URL_HOST);

        return PrivateHost::is($host) && ! app(ReservedHosts::class)->has($host) ? $url : '';
    }
}
