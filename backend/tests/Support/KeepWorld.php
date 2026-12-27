<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Continuity\Proposals;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Models\ConnectSource;
use App\Models\EnterpriseEssential;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** What companies hang on, their plans and how things are done there, over {@see EnterpriseWorld}. All of it is invented. */
trait KeepWorld
{
    /** @var array<string, ConnectSource> */
    private array $at;

    /** @var list<Covered> */
    private array $reaching = [];

    /** @param  list<string>  $more */
    private function openTheKeep(array $more = []): void
    {
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_KEEP_CONTINUITY, P::ENTERPRISE_KEEP_PROCEDURES, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::LEGAL_VIEW, P::LEGAL_MANAGE_OBLIGATIONS, ...$more]);
        $this->everythingIsReadSince(now()->subYear()->toDateString());
        $this->at = $this->sources($this->ours);
    }

    private static function day(int $ago = 0): string
    {
        return now('Asia/Kuwait')->subDays($ago)->toDateString();
    }

    /** @param  array<string, mixed>  $body */
    private function on(string $method, string $what, array $body = [], ?User $by = null, ?LegalEntity $company = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->json($method, '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/'.$what, $body);
    }

    /** @return array<string, mixed> */
    private function seen(string $key, ?User $by = null, array $with = []): array
    {
        $this->app->forgetScopedInstances();

        $told = $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/excellence.{$key}?".http_build_query(['companies' => $this->ours->id] + $with))->assertOk()->json('data');
        // A part that fails leaves the page standing, and here it would leave the test standing too.
        $this->assertStringNotContainsString('enterprise_ground.block_failed', json_encode($told));

        return $told;
    }

    /** @return array<string, mixed>|null */
    private static function block(array $told, string $key): ?array
    {
        return array_find($told['blocks'], static fn (array $one): bool => $one['key'] === $key);
    }

    /** @return array<string, array<string, mixed>> what stands in the rows of a table, by what they are called */
    private static function cells(array $told, string $key): array
    {
        $rows = [];

        foreach (self::block($told, $key)['rows'] ?? [] as $row) {
            $rows[self::words(array_first($row['cells']))] = array_map(self::words(...), $row['cells']) + ['link' => $row['link']];
        }

        return $rows;
    }

    private static function words(mixed $cell): ?string
    {
        return match (true) {
            is_array($cell) && array_key_exists('value', $cell) => $cell['value'] === null ? null : (string) $cell['value'],
            is_array($cell) && isset($cell['said']) => self::words($cell['said']),
            is_array($cell) => $cell['text'] ?? null,
            default => $cell === null ? null : (string) $cell,
        };
    }

    /** @return array<string, ?string> */
    private static function tiles(array $told): array
    {
        return array_map(static fn (array $one): ?string => self::words($one['value']), array_column(self::block($told, 'at_a_glance')['tiles'], null, 'key'));
    }

    /** What the center found is said yes to, all of it. */
    private function confirmAll(?LegalEntity $company = null): void
    {
        $company ??= $this->ours;
        $this->inCompany($company, $this->owner, fn () => app(Proposals::class)->look($company));
        $its = $this->on('GET', 'continuity/things', by: $this->owner, company: $company)->assertOk()->json('data');
        $of = static fn (array $all): array => array_values(array_map(static fn (array $one): array => ['id' => $one['id'], 'lock_version' => $one['lock_version']], array_filter($all, static fn (array $one): bool => $one['state'] === 'proposed')));
        $this->on('POST', 'continuity/decide', ['is_yes' => true, 'things' => $of($its['things']), 'ties' => $of($its['ties'])], $this->owner, $company)->assertOk();
    }

    /** @param  array<string, mixed>  $as */
    private function thing(string $name, string $kind = 'service', array $as = []): int
    {
        return $this->on('POST', 'continuity/things', ['kind' => $kind, 'name' => $name] + $as)->assertCreated()->json('data.id');
    }

    private function tie(int $thing, int $on, string $how = 'needs', ?string $readiness = null): TestResponse
    {
        return $this->on('POST', 'continuity/ties', ['thing' => $thing, 'on' => $on, 'how' => $how, 'readiness' => $readiness]);
    }

    private function known(string $key, ?LegalEntity $company = null): int
    {
        return (int) EnterpriseEssential::query()->withoutGlobalScopes()->where('legal_entity_id', ($company ?? $this->ours)->id)->where('key', $key)->value('id');
    }

    /** The sources of these kinds of rows go on being read, or stopped some hours ago. */
    private function watching(bool $goesOn, int $hours = 0): void
    {
        $this->app->bind(TellsHowFarASourceGoes::class, fn (): TellsHowFarASourceGoes => new readonly class((int) $this->at['project']->id, $goesOn, CarbonImmutable::now()->subHours($hours)) implements TellsHowFarASourceGoes
        {
            public function __construct(private int $watching, private bool $goesOn, private CarbonImmutable $to) {}

            public function of(int $source, string $dataset): Covered
            {
                return new Covered($source, $dataset, $source !== $this->watching ? Covered::NOT_READ : ($this->goesOn ? Covered::WHOLE : Covered::HALTED), $this->to->subDays(30), $this->to);
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                return ConnectSource::query()->whereIn('legal_entity_id', $companies)->whereKey($this->watching)->exists() && in_array($dataset, [null, 'service_checks', 'incidents'], true) ? [$this->of($this->watching, $dataset ?? 'service_checks')] : [];
            }
        });
    }

    /** @param  list<Covered>  $all  how far each source goes, one by one */
    private function reaches(array $all): void
    {
        // An answer is kept for some minutes, and here the days go by at once.
        Cache::flush();
        $this->reaching = $all;
        $this->app->bind(TellsHowFarASourceGoes::class, fn (): TellsHowFarASourceGoes => new readonly class(fn (): array => $this->reaching) implements TellsHowFarASourceGoes
        {
            /** @param  Closure(): list<Covered>  $all */
            public function __construct(private Closure $all) {}

            public function of(int $source, string $dataset): Covered
            {
                return array_find(($this->all)(), static fn (Covered $one): bool => $one->source === $source && $one->dataset === $dataset) ?? new Covered($source, $dataset, Covered::NOT_READ);
            }

            public function among(array $companies, ?string $dataset = null): array
            {
                $ours = ConnectSource::query()->whereIn('legal_entity_id', $companies)->pluck('id')->all();

                return array_values(array_filter(($this->all)(), static fn (Covered $one): bool => in_array($one->source, $ours, true) && in_array($dataset, [null, $one->dataset], true)));
            }
        });
    }

    private function isWatched(string $service): void
    {
        $this->takeIn($this->at['project'], 'service_checks', [['key' => $service.'-1', 'on_day' => self::day(1), 'service_key' => $service, 'name' => ucfirst($service), 'seen_at' => now()->subDay()->toIso8601String()]]);
    }

    /** @param  array<string, mixed>  $as */
    private function isReportedDown(string $service, array $as = []): void
    {
        $this->takeIn($this->at['project'], 'incidents', [$as + ['key' => 'i-'.$service, 'service_key' => $service, 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => now()->subHours(2)->toIso8601String(), 'seen_at' => now()->subHours(2)->toIso8601String()]]);
    }

    /** What waits for a yes gets one. */
    private function approve(User $by): TestResponse
    {
        $waiting = DB::table('approvals')->where('status', 'pending')->orderByDesc('id')->first(['id', 'payload_digest']);
        $this->app->forgetScopedInstances();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$waiting->id}/approval", ['note' => 'Read and compared.', 'seen_digest' => $waiting->payload_digest]);
    }

    /** @return array<string, mixed> */
    private static function planSays(array $as = []): array
    {
        return $as + ['because' => 'The first one.', 'says' => 'We take orders by phone.', 'steps' => [['text' => 'Call the carrier.', 'who' => 'Store lead', 'within_minutes' => 30]], 'back_within_minutes' => 240, 'loses_at_most_minutes' => null];
    }

    /** A plan that is in force today. */
    private function planFor(int $thing, array $says = []): int
    {
        $plan = $this->on('POST', 'continuity/plans', ['name' => 'Without the gateway', 'essential_id' => $thing, 'owner_id' => $this->insider->id] + self::planSays($says))->assertCreated()->json('data.id');
        $this->agreeOn('continuity/plans/'.$plan);

        return $plan;
    }

    private function agreeOn(string $what, ?string $from = null): void
    {
        $draft = array_find($this->on('GET', $what)->json('data.versions'), static fn (array $one): bool => $one['standing'] === 'draft');
        $this->on('POST', $what.'/approval', ['lock_version' => $draft['lock_version'], 'from' => $from ?? self::day(), 'review_on' => self::day(-180)])->assertOk();
        $this->approve($this->owner)->assertOk();
    }

    /** @return array<string, mixed> */
    private function procedureSays(array $as = []): array
    {
        return $as + ['kind' => 'procedure', 'needs' => [], 'owner_id' => $this->insider->id, 'process' => null, 'title' => 'Take back an order', 'summary' => 'How a return is taken.', 'text' => 'Look at the parcel. Count what is in it. Pay back within 3 days.', 'because' => 'The first one.', 'steps' => []];
    }

    /** One that is in force today. */
    private function procedure(array $as = []): int
    {
        $its = $this->on('POST', 'procedures', $this->procedureSays($as))->assertCreated()->json('data.id');
        $this->agreeOn('procedures/'.$its);

        return $its;
    }
}
