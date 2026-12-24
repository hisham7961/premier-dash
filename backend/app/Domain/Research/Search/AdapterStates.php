<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\PageRead;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Statistics\WorldBank;
use App\Domain\Research\Way\BrowserService;
use App\Domain\Research\Why;
use App\Models\ResearchAdapter;
use App\Models\ResearchList;
use App\Models\ResearchPage;
use App\Models\ResearchVisit;
use Carbon\CarbonImmutable;

/** What each way to the web can do, whom it asks, what it costs, and how it stands at this moment. */
final class AdapterStates
{
    public const READY = 'ready';

    public const OFF = 'off';

    /** It is on, and something it needs is missing. */
    public const NOT_READY = 'not_ready';

    public const PLAIN = 'plain';

    /** @param  list<FindsPages>  $searches */
    public function __construct(
        private readonly KillSwitch $switch,
        private readonly AdapterDesk $desk,
        private readonly BrowserService $browser,
        private readonly array $searches,
    ) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $off = $this->switch->whyNot();
        $all = [$this->reader(), $this->browser(), ...array_map($this->search(...), $this->searches), $this->statistics()];

        // The state of each stays readable beside the pause, so that it is seen what will run again.
        return array_map(static fn (array $one): array => [...$one, 'is_held' => $off !== null], $all);
    }

    /** @return array<string, mixed> */
    private function reader(): array
    {
        $last = ResearchVisit::query()->where('what', ResearchVisit::PAGE)->whereIn('state', [PageRead::READ, PageRead::UNCHANGED])->max('at');
        $error = ResearchVisit::query()->where('what', ResearchVisit::PAGE)->where('state', PageRead::FAILED)->orderByDesc('id')->first();

        return $this->row(self::PLAIN, 'read', null, null, [
            'last_success_at' => $last === null ? null : CarbonImmutable::parse($last),
            'last_error_at' => $error?->at, 'last_error' => $error?->reason,
            'limits' => ['bytes' => (int) config('premier.research.max_bytes'), 'seconds' => (int) config('premier.research.timeout_seconds'),
                'seconds_between' => (int) config('premier.research.seconds_between'), 'pages_a_day' => (int) config('premier.research.pages_a_day')],
            // What was read by an older reading is read again at its next visit.
            'read_by_an_older_version' => ResearchPage::query()->whereIn('state', [PageRead::READ, PageRead::UNCHANGED])
                ->whereHas('versions', static fn ($query) => $query->where('extraction', Extractor::VERSION), '=', 0)->count(),
        ]);
    }

    /** @return array<string, mixed> */
    private function browser(): array
    {
        $one = $this->desk->of(ResearchAdapter::BROWSER);
        // What was wrong at the last look is wrong until a later one went well.
        $isDown = in_array($one->last_error, [Why::BROWSER_DOWN, Why::BROWSER_OPEN], true) && ($one->last_success_at === null || $one->last_error_at?->isAfter($one->last_success_at) === true);
        $why = match (true) {
            ! $one->is_on => SearchWhy::TURNED_OFF,
            ! BrowserService::isSetUp() => SearchWhy::NOT_SET_UP,
            default => $isDown ? $one->last_error : null,
        };

        return $this->row($one->key, 'render', null, $why, [
            'limits' => ['seconds' => (int) config('premier.research.render_seconds'), 'requests' => (int) config('premier.research.render_requests')],
        ], $one);
    }

    /** @return array<string, mixed> */
    private function search(FindsPages $way): array
    {
        $one = $this->desk->of($way->key());
        $service = SearchService::SERVICES[$one->service] ?? null;

        return $this->row($way->key(), 'search', $way->provider(), $way->whyNot(), match ($way->key()) {
            ResearchAdapter::LISTS => ['lists' => ResearchList::query()->where('is_on', true)->count(),
                'languages' => array_values(ResearchList::query()->where('is_on', true)->whereNotNull('language')->distinct()->orderBy('language')->pluck('language')->all())],
            ResearchAdapter::SERVICE => ['service' => $one->service, 'has_key' => $one->getRawOriginal('secret') !== null, 'terms' => $service['terms'] ?? null, 'finds' => $service['finds'] ?? []],
            default => [],
        } + [
            'is_paid' => in_array($way->key(), [ResearchAdapter::SERVICE, ResearchAdapter::MODEL], true),
            'price' => $one->price === null ? null : rtrim(rtrim((string) $one->price, '0'), '.'), 'currency' => 'USD',
            'searches_a_day' => $one->searches_a_day,
            'asked_today' => $one->day?->toDateString() === now()->toDateString() ? $one->asked_that_day : 0,
            'answers_for_it' => $one->payer?->name,
        ], $one);
    }

    /** @return array<string, mixed> */
    private function statistics(): array
    {
        $one = $this->desk->of(ResearchAdapter::STATISTICS);

        return $this->row($one->key, 'statistics', WorldBank::NAME, $one->is_on ? null : SearchWhy::TURNED_OFF, [
            'terms' => WorldBank::TERMS, 'limits' => ['series' => count(WorldBank::SERIES), 'seconds_between' => (int) config('premier.research.seconds_between')],
        ], $one);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function row(string $key, string $does, ?string $provider, ?string $why, array $more, ?ResearchAdapter $one = null): array
    {
        return [
            'key' => $key, 'does' => $does, 'provider' => $provider,
            'state' => $why === null ? self::READY : ($why === SearchWhy::TURNED_OFF ? self::OFF : self::NOT_READY),
            'reason' => $why, 'is_on' => $one->is_on ?? true,
            'last_success_at' => $one?->last_success_at, 'last_error_at' => $one?->last_error_at, 'last_error' => $one?->last_error,
            'is_paid' => false, ...$more,
        ];
    }
}
