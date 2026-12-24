<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\WayForResearch;
use App\Domain\Support\CappedBody;
use App\Models\ResearchAdapter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A search service on the web, asked with a key an administrator entered. Off until then.
 *
 * It is a paid service like any other: it is told the words, the language and the country, and never who asks.
 * What it costs is what the administrator wrote down from its price list, and without that nothing is asked.
 */
final class SearchService implements FindsPages
{
    public const BRAVE = 'brave';

    public const TAVILY = 'tavily';

    /** name, what it can look for, and its own page about prices and terms */
    public const SERVICES = [
        self::BRAVE => ['name' => 'Brave Search', 'host' => 'api.search.brave.com', 'finds' => [SearchRequest::PAGES, SearchRequest::NEWS], 'terms' => 'https://brave.com/search/api/'],
        self::TAVILY => ['name' => 'Tavily', 'host' => 'api.tavily.com', 'finds' => [SearchRequest::PAGES, SearchRequest::NEWS], 'terms' => 'https://www.tavily.com/'],
    ];

    /** The countries Brave takes. For any other it is asked without one, and refuses the search otherwise. */
    private const BRAVE_COUNTRIES = ['AR', 'AU', 'AT', 'BE', 'BR', 'CA', 'CL', 'DK', 'FI', 'FR', 'DE', 'HK', 'IN', 'ID', 'IT', 'JP', 'KR', 'MY', 'MX', 'NL', 'NZ', 'NO', 'CN', 'PL', 'PT', 'PH', 'RU', 'SA', 'ZA', 'ES', 'SE', 'CH', 'TW', 'TR', 'GB', 'US'];

    private const CEILING = 2_097_152;

    public function __construct(private readonly AdapterDesk $desk) {}

    public function key(): string
    {
        return ResearchAdapter::SERVICE;
    }

    public function provider(): ?string
    {
        return self::SERVICES[$this->desk->of($this->key())->service]['name'] ?? null;
    }

    public function whyNot(): ?string
    {
        $one = $this->desk->of($this->key());

        return match (true) {
            ! $one->is_on => SearchWhy::TURNED_OFF,
            $one->service === null, self::secretOf($one) === null => SearchWhy::NO_KEY,
            $one->price === null => SearchWhy::NO_PRICE,
            $one->searches_a_day !== null && $one->day?->toDateString() === now()->toDateString() && $one->asked_that_day >= $one->searches_a_day => SearchWhy::DAY_IS_FULL,
            default => null,
        };
    }

    public function price(): int
    {
        return BigDecimal::of((string) ($this->desk->of($this->key())->price ?? '0'))->multipliedBy(1_000_000)->toScale(0, RoundingMode::Up)->toInt();
    }

    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        $one = $this->desk->of($this->key());

        if (! in_array($request->kind, self::SERVICES[$one->service]['finds'] ?? [], true)) {
            return new SearchAnswer(SearchAnswer::NO_PROVIDER, adapter: $this->key(), reason: SearchWhy::NO_LIST_FOR_THIS);
        }

        if (! $this->desk->counts($this->key())) {
            return new SearchAnswer(SearchAnswer::OVER_BUDGET, adapter: $this->key(), reason: SearchWhy::DAY_IS_FULL);
        }

        $body = new CappedBody(self::CEILING);

        try {
            $answer = $one->service === self::BRAVE ? $this->brave($request, $one, $body) : $this->tavily($request, $one, $body);
            $said = json_decode((string) $body->of($answer), true, 32);
        } catch (Throwable) {
            return $this->failed(SearchWhy::SERVICE_FAILED);
        }

        if (! $answer->successful() || ! is_array($said)) {
            return $this->failed(match (true) {
                in_array($answer->status(), [401, 403], true) => SearchWhy::KEY_REFUSED,
                in_array($answer->status(), [402, 429, 432, 433], true) => SearchWhy::SERVICE_FULL,
                default => SearchWhy::SERVICE_FAILED,
            });
        }

        $this->desk->wentWell($this->key());
        $rows = $one->service === self::BRAVE ? ($request->kind === SearchRequest::NEWS ? $said['results'] ?? [] : $said['web']['results'] ?? []) : $said['results'] ?? [];

        return new SearchAnswer(SearchAnswer::ANSWERED, array_values(array_map(
            static fn (array $row): SearchHit => new SearchHit((string) $row['url'], (string) ($row['title'] ?? ''), (string) ($row['description'] ?? $row['content'] ?? '')),
            array_filter((array) $rows, static fn (mixed $row): bool => is_array($row) && is_string($row['url'] ?? null)),
        )), $this->key(), (string) $one->price, 'USD');
    }

    private function brave(SearchRequest $request, ResearchAdapter $one, CappedBody $body): Response
    {
        $url = 'https://api.search.brave.com/res/v1/'.($request->kind === SearchRequest::NEWS ? 'news' : 'web').'/search';

        return $this->to($url, $body)->withHeaders(['X-Subscription-Token' => (string) self::secretOf($one)])->get($url, array_filter([
            'q' => $request->words, 'count' => min(20, $request->most), 'search_lang' => $request->language, 'text_decorations' => 'false',
            'country' => in_array($request->country, self::BRAVE_COUNTRIES, true) ? $request->country : null,
        ]));
    }

    private function tavily(SearchRequest $request, ResearchAdapter $one, CappedBody $body): Response
    {
        $url = 'https://api.tavily.com/search';

        return $this->to($url, $body)->withToken((string) self::secretOf($one))->post($url, [
            'query' => $request->words, 'max_results' => min(20, $request->most), 'search_depth' => 'basic',
            'topic' => $request->kind === SearchRequest::NEWS ? 'news' : 'general',
        ]);
    }

    private function to(string $url, CappedBody $body): PendingRequest
    {
        return Http::withOptions([...WayForResearch::to($url), ...$body->options()])->asJson()->acceptJson()->connectTimeout(10)->timeout(20);
    }

    private function failed(string $why): SearchAnswer
    {
        $this->desk->wentWrong($this->key(), $why);

        return new SearchAnswer(SearchAnswer::FAILED, adapter: $this->key(), reason: $why);
    }

    /** Null where there is none, and where it was kept under a key this server no longer has. */
    private static function secretOf(ResearchAdapter $one): ?string
    {
        try {
            return $one->secret;
        } catch (DecryptException) {
            return null;
        }
    }
}
