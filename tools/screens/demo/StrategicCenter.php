<?php

declare(strict_types=1);

/*
 * What the sections `s_*.php` have in common: the companies of the strategic center, its people, the
 * days it has lived through, and a world outside that is answered on this machine.
 *
 * A section says on which day somebody does what, and the days are lived in their order once all of them
 * have spoken. After what people did, the work nobody has to ask for is done as the clock would have it
 * done, by the same command. So a price has a history, and a decision an outcome that was measured.
 *
 * NOTHING LEAVES THIS MACHINE. Every public page is read over a way out that ends at a program here,
 * which knows the invented sites of `site()` and answers 404 for any other. A search is answered with
 * their addresses, and a model by a script.
 */

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Support\HostNames;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\LegalEntity;
use App\Models\ResearchHost;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\InventedWeb;

final class StrategicCenter
{
    use InventedWeb;

    private static ?self $one = null;

    /** The company that has everything, and the one whose center was turned on yesterday. */
    public LegalEntity $ours;

    public LegalEntity $new;

    /** Somebody who writes and may not approve. */
    public User $preparer;

    /** Somebody who only looks, and sees no margins, no law and no people. */
    public User $onlooker;

    /** Somebody who may do everything but ask the assistant. */
    public User $silent;

    /** What a section keeps for another: `rival.tirazel`, `plan.growth`. @var array<string, mixed> */
    public array $kept = [];

    /** @var array<int, list<Closure(): void>> days ago => what is done on that day */
    private array $days = [];

    /** @var array<string, array<string, mixed>> host and path => what is there */
    private array $pages = [];

    /** @var array<string, list<string>> a word of a search => the addresses it finds */
    private array $found = [];

    /** @var array<string, string> a word of what a model is asked => what it answers */
    private array $answers = [];

    private readonly CarbonImmutable $today;

    public static function in(LegalDemoWorld $world): self
    {
        return self::$one ??= new self($world);
    }

    private function __construct(public readonly LegalDemoWorld $world)
    {
        $this->today = CarbonImmutable::now('Asia/Kuwait')->startOfDay();
        $this->ours = $world->entities['trading'];
        $this->new = $world->entities['emirates'];
        $world->afterwards[] = fn () => $this->live();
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
    public function say(User $who, string $how, string $where, array $body = [], ?LegalEntity $company = null): array
    {
        $token = PersonalAccessToken::findToken($who->createToken('demo', ['*'])->plainTextToken);
        $token?->forceFill(['reauth_confirmed_at' => now()])->save();
        $at = str_starts_with($where, '/') ? $where : '/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where;

        try {
            return $this->world->call($who->withAccessToken($token), $how, $at, $body)['data'] ?? [];
        } finally {
            $token?->delete();
        }
    }

    /** Work about one company that a job does, with nobody at the screen. */
    public function unattended(Closure $work, ?LegalEntity $company = null): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) ($company ?? $this->ours)->id, $work);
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

    private function live(): void
    {
        $before = ['queue.default' => config('queue.default')];
        // A job is done where it is asked for, and the clock of the day it was asked on holds in it.
        // The sources of the law were read with one public body named. What follows walks others too.
        config(['queue.default' => 'sync', 'premier.legal.fetch.allowed_hosts' => []]);
        $this->nothingLeaves();
        krsort($this->days);

        try {
            $this->people();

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
        DB::table('sync_checkpoints')->update(['last_success_at' => now()->subMinutes(10), 'last_attempt_at' => now()->subMinutes(10)]);
    }

    private function workNobodyAsksFor(): void
    {
        app()->forgetScopedInstances();
        Artisan::call('premier:strategy-turns');
    }

    private function people(): void
    {
        $all = array_keys(P::catalogue());
        $but = static fn (string ...$not): array => array_values(array_diff($all, $not));
        $companies = [(int) $this->ours->id, (int) $this->new->id];
        $this->preparer = $this->world->person('Example analyst who prepares', 'strategy.analyst@example.test', $but(P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER));
        $this->silent = $this->world->person('Example buyer without the assistant', 'strategy.buyer@example.test', $but(P::STRATEGY_USE_AI, P::AI_USE));
        $this->onlooker = $this->world->person('Example onlooker', 'strategy.onlooker@example.test', [
            P::DASHBOARD_VIEW, P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::SALES_VIEW, P::PRODUCTS_VIEW, P::INVENTORY_VIEW,
        ]);

        foreach (['preparer', 'silent', 'onlooker'] as $who) {
            $this->{$who}->legalEntities()->sync($companies);
            $this->world->tokens[$who] = $this->world->token($this->{$who});
        }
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
        Http::fake(['127.0.0.1:4000/*' => fn (Request $asked) => Http::response($this->answerTo($asked), 200, ['x-litellm-response-cost' => '0.0150'])]);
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
        $this->captureModel();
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

    private function captureModel(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-example-capture-model', true);
        AiSettings::put(AiSettings::ENABLED, true);
        $provider = AiProvider::query()->create([
            'key' => 'capture', 'name' => 'Capture provider', 'name_ar' => 'مزوّد تجريبي', 'kind' => 'openai', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'capture-model', 'name' => 'Capture model', 'name_ar' => 'نموذج تجريبي', 'generation_ok' => true, 'generation_at' => now(),
            'is_enabled' => true, 'cost_input_per_million' => '3.0000', 'cost_output_per_million' => '15.0000', 'supports_tools' => true, 'supports_web_search' => false,
        ]);

        foreach (AiRoutingProfile::PURPOSES as $purpose) {
            $profile = AiRoutingProfile::query()->create([
                'key' => $purpose, 'name' => ucfirst($purpose), 'name_ar' => 'نموذج واحد', 'purpose' => $purpose, 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
            ]);
            AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
        }

        AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '25', 'is_enabled' => true]);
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
