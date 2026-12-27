<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Tower\Alerts;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

/** Alerts, targets and decisions of the companies of {@see EnterpriseWorld}, and the pages of the tower over them. All of it is invented. */
trait TowerOfTheWorld
{
    use ImprovementsOfTheWorld;

    /** What somebody holds who may read every part of the tower. */
    private const array SEES_THE_TOWER = [
        ...self::SEES_WORK, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_IMPROVE, P::ENTERPRISE_RECONCILE, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_PREPARE, P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_CONSOLIDATION,
    ];

    private function openTheTower(): void
    {
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise(self::SEES_THE_TOWER);
        [$this->other, $this->checker] = [$this->colleague(self::SEES_THE_TOWER), $this->colleague([...self::SEES_THE_TOWER, P::ENTERPRISE_VERIFY_VALUE])];
    }

    /** @param  list<LegalEntity>|LegalEntity  $of @param  array<string, mixed>  $with */
    private function ask(string $page, array|LegalEntity $of, array $with = [], ?User $by = null): TestResponse
    {
        Cache::flush();

        return $this->askAgain($page, $of, $with, $by);
    }

    /** The same without forgetting what was kept. */
    private function askAgain(string $page, array|LegalEntity $of, array $with = [], ?User $by = null): TestResponse
    {
        // A browser asks one at a time: what one request found out is not known to the next.
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/views/tower.'.$page.'?'.http_build_query(['companies' => implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of])), ...$with]));
    }

    /** @return array<string, mixed> with its blocks by their keys */
    private function page(string $page, array|LegalEntity $of, array $with = [], ?User $by = null): array
    {
        $told = $this->ask($page, $of, $with, $by)->assertOk()->json('data');
        self::assertNotContains('enterprise_ground.block_failed', array_column($told['gaps'], 'key'), 'A block failed: '.json_encode($told['gaps']));
        $told['blocks'] = array_column($told['blocks'], null, 'key');

        return $told;
    }

    private function alertsAt(string $key, LegalEntity $company, string $act = '', array $with = [], ?User $by = null): TestResponse
    {
        Cache::flush();
        $this->app->forgetScopedInstances();
        $at = "/api/v1/enterprise/companies/{$company->id}/tower/alerts/".str_replace(':', '-', $key);

        return $act === '' ? $this->actingAs($by ?? $this->insider)->getJson($at) : $this->actingAs($by ?? $this->insider)->postJson($at.'/'.$act, $with);
    }

    /** What a guardian found, as its look writes it down. @param  array<string, mixed>  $as */
    private function found(LegalEntity $company, string $severity = 'high', array $as = [], string $guardian = 'finance'): StrategyIncident
    {
        return $this->unattended($company, static function () use ($company, $severity, $as, $guardian): StrategyIncident {
            $its = ['legal_entity_id' => $company->id];
            $who = StrategyGuardian::query()->firstOrCreate($its + ['guardian' => $guardian], ['cadence' => 'daily', 'hour' => 7, 'look_back_days' => 28, 'horizon_days' => 90, 'rest_hours' => 6, 'quiet_days' => 14]);
            $words = ['en' => 'Something was found', 'ar' => 'وُجد شيء'];

            return StrategyIncident::query()->create($as + $its + [
                'guardian_id' => $who->id, 'guardian' => $guardian, 'cause' => 'invented', 'key' => hash('sha256', uniqid('', true)), 'severity' => $severity, 'first_severity' => $severity, 'urgency' => 'soon', 'direction' => 'down', 'state' => 'open',
                'titled' => $words, 'told' => $words, 'confidence' => ['level' => 'high', 'because' => []], 'detectors' => ['invented'], 'digest' => str_repeat('a', 64), 'on_day' => now()->toDateString(), 'needs' => [],
                'opened_at' => now(), 'last_seen_at' => now(), 'last_changed_at' => now(),
            ])->refresh();
        });
    }

    /** @param  array<string, mixed>  $as */
    private function notified(User $who, LegalEntity $company, string $title, array $as = []): Notification
    {
        return Notification::query()->create($as + ['user_id' => $who->id, 'legal_entity_id' => $company->id, 'type' => 'system', 'severity' => 'warning', 'title' => $title, 'title_ar' => $title, 'dedupe_key' => uniqid('invented:')])->refresh();
    }

    /** An engine of its own that tells what it is given. @param  Closure(User, list<int>): Heard  $tells */
    private function anotherEngine(Closure $tells): void
    {
        $its = new readonly class($tells) implements RaisesAlerts
        {
            public function __construct(private Closure $tells) {}

            public function from(): string
            {
                return 'workforce';
            }

            public function heard(User $reader, array $companies): Heard
            {
                return ($this->tells)($reader, $companies);
            }
        };
        $this->app->instance('invented.engine', $its);
        $this->app->tag('invented.engine', RaisesAlerts::TAG);
        $this->app->forgetInstance(Alerts::class);
    }

    /** @param  mixed  ...$as  the rest of a `Signal` by its names */
    private static function signal(string $kind, int $record, LegalEntity $company, string $severity = 'medium', mixed ...$as): Signal
    {
        $words = Said::of('enterprise_tower.as_told', ['what' => ['en' => "Told by {$kind}", 'ar' => "قاله {$kind}"]]);

        return new Signal('workforce', $kind, $record, (int) $company->id, $severity, $as['state'] ?? Signal::OPEN, now()->toDateString(), static fn (): array => ['title' => $words, 'says' => null], '/workforce', ...array_diff_key($as, ['state' => true]));
    }
}
