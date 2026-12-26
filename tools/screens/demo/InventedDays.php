<?php

declare(strict_types=1);

/*
 * Days before today that are lived through one after the other, and a world outside that is answered on this
 * machine: what the strategic center (`StrategicCenter.php`) and the workforce (`WorkforceCenter.php`) share.
 * Whoever takes it holds `$world`, and says in `workNobodyAsksFor()` what the clock does at the end of each day.
 */

use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Support\HostNames;
use App\Models\ResearchHost;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\InventedWeb;

trait InventedDays
{
    use InventedWeb;

    /** @var array<int, list<Closure(): void>> days ago => what is done on that day */
    private array $days = [];

    /** @var array<string, array<string, mixed>> host and path => what is there */
    private array $pages = [];

    /** @var array<string, list<string>> a word of a search => the addresses it finds */
    private array $found = [];

    /** @var array<string, string> a word of what a model is asked => what it answers */
    private array $answers = [];

    /** Whether the provider says with its answer what it charged. Otherwise the ledger keeps what was expected. */
    public bool $itsPriceIsTold = true;

    private CarbonImmutable $today;

    private function theDaysBeginAt(CarbonImmutable $today): void
    {
        $this->today = $today;
    }

    /** What is done so many days ago, after what was said before for the same day. */
    public function on(int $daysAgo, Closure $act): void
    {
        $this->days[$daysAgo][] = $act;
    }

    public function day(int $daysAgo): string
    {
        return $this->today->subDays($daysAgo)->toDateString();
    }

    /**
     * Something a person does at the address they do it at, having just typed their password.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function askAt(User $who, string $how, string $at, array $body = []): array
    {
        $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
        $token?->forceFill(['reauth_confirmed_at' => now()])->save();

        try {
            return $this->world->call($who->withAccessToken($token), $how, $at, $body);
        } finally {
            $token?->delete();
        }
    }

    /** @param  array<string, array<string, mixed>>  $pages  host and path => `body`, `status`, `headers` */
    public function site(array $pages): void
    {
        $this->pages = $pages + $this->pages;
        $hosts = array_values(array_unique(array_map(static fn (string $page): string => strstr($page, '/', true) ?: $page, array_keys($pages))));
        $isNew = array_diff($hosts, $this->certificateNames) !== [];
        $this->certificateNames = array_values(array_unique([...$this->certificateNames, ...$hosts]));
        $this->web($this->pages);
        $isNew && $this->certificateIn((string) $this->webFolder);

        foreach ($hosts as $host) {
            ResearchHost::query()->updateOrCreate(['host' => $host], ['robots' => ResearchHost::ROBOTS_NONE, 'robots_read_at' => now()]);
        }
    }

    /** @param  list<string>  $addresses */
    public function searchFinds(string $word, array $addresses): void
    {
        $this->found[$word] = $addresses;
    }

    /** What the model answers where it is asked something in which these words stand. */
    public function modelSays(string $words, string $answer): void
    {
        $this->answers[$words] = $answer;
    }

    /** Lives through the days in their order. What `$first` does stands before the first of them. */
    private function liveTheDays(Closure $first): void
    {
        $before = ['queue.default' => config('queue.default')];
        // A job is done where it is asked for, and the clock of the day it was asked on holds in it.
        // The sources of the law were read with one public body named. What follows walks others too.
        config(['queue.default' => 'sync', 'premier.legal.fetch.allowed_hosts' => []]);
        $this->nothingLeaves();
        krsort($this->days);

        try {
            $first();

            // A site asked while the world was made waits its turn by the clock of today, which lies ahead of the days that follow.
            ResearchHost::query()->update(['next_at' => null, 'rests_until' => null, 'failures' => 0]);

            foreach ($this->days as $daysAgo => $acts) {
                $this->clockAt($daysAgo, 9);

                foreach ($acts as $act) {
                    $act();
                }

                $this->clockAt($daysAgo, $daysAgo === 0 ? null : 18);
                $this->workNobodyAsksFor();
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            config($before);
            $this->stopTheServers();
        }
    }

    /** From here the clock goes on by itself. Today it is what it is. */
    private function clockAt(int $daysAgo, ?int $hour): void
    {
        if ($daysAgo === 0) {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            $this->theBooksWereRead();

            return;
        }

        $from = microtime(true);
        $at = $this->today->subDays($daysAgo)->setTime((int) $hour, 0)->utc();
        $clock = static fn (): CarbonImmutable => $at->addMicroseconds((int) round(1_000_000 * (microtime(true) - $from)));
        Carbon::setTestNow($clock);
        CarbonImmutable::setTestNow($clock);
        $this->theBooksWereRead();
    }

    /** The mirror was built once. On each day of the center it was read a little before, or no guardian would trust a figure. */
    private function theBooksWereRead(): void
    {
        DB::table('sync_checkpoints')->update(['last_success_at' => now()->subMinute(), 'last_attempt_at' => now()->subMinute()]);
    }

    /** The world outside ends on this machine: its names, its pages, its search and its model. */
    private function nothingLeaves(): void
    {
        app()->instance(HostNames::class, new class extends HostNames
        {
            public function resolve(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
        Http::swap(new Factory);
        Http::fake(['127.0.0.1:4000/*' => fn (Request $asked) => Http::response($this->answerTo($asked), 200, $this->itsPriceIsTold ? ['x-litellm-response-cost' => '0.0150'] : [])]);
        app()->instance(WebSearch::class, new readonly class(fn (string $words): array => $this->addressesFor($words)) implements WebSearch
        {
            public function __construct(private Closure $finds) {}

            public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
            {
                if (! $allowance->take(Allowance::SEARCHES, 1)) {
                    return new SearchAnswer(SearchAnswer::OVER_BUDGET, reason: $allowance->why());
                }

                return new SearchAnswer(SearchAnswer::ANSWERED, array_map(static fn (string $one): SearchHit => new SearchHit($one, $one, ''), ($this->finds)($request->words)), 'invented');
            }
        });
        $this->certificateNames = [
            'www.youtube.com', 'www.instagram.com', ...array_unique(array_map(static fn (string $page): string => strstr($page, '/', true) ?: $page, array_keys($this->pages))),
        ];
        $this->web($this->pages);
    }

    /** @return list<string> */
    private function addressesFor(string $words): array
    {
        foreach ($this->found as $word => $addresses) {
            if ($word === '' || mb_stripos($words, $word) !== false) {
                return $addresses;
            }
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function answerTo(Request $asked): array
    {
        $said = json_encode($asked->data(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $words = '';

        foreach ($this->answers as $where => $answer) {
            if (str_contains($said, $where)) {
                $words = $answer;
                break;
            }
        }

        return [
            'id' => 'capture-'.substr(hash('sha256', $said), 0, 12), 'model' => 'capture-model',
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $words]]],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 200, 'total_tokens' => 1100],
        ];
    }

    /** What the invented web asks of the test case it was written for. */
    private function beforeApplicationDestroyed(callable $rest): void
    {
        register_shutdown_function($rest);
    }

    private static function assertIsResource(mixed $it): void
    {
        is_resource($it) || self::fail('A program of this world did not start.');
    }

    private static function fail(string $why): never
    {
        throw new RuntimeException($why);
    }
}
