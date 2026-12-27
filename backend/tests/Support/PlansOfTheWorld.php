<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\EntityBooks;
use App\Models\Approval;
use App\Models\BudgetVersion;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** A company that spends 10 a day on advertising since the year before last began, and people who plan it. */
trait PlansOfTheWorld
{
    use AdvertisingOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $of;

    /** @param  list<string>  $more */
    private function openThePlans(string $today = '2026-06-10', array $more = []): void
    {
        $this->travelTo(CarbonImmutable::parse($today.' 09:00', 'Asia/Kuwait'));
        $this->openTheEnterprise([P::TARGETS_VIEW, P::TARGETS_MANAGE, P::ENTERPRISE_PLAN_BUDGETS, P::ENTERPRISE_VIEW_MARKETING, P::LEGAL_VIEW, ...$more]);
        $this->of = $this->sources($this->ours);
    }

    private function advertisesDaily(string $from, string $to, string $spend = '10', ?ConnectSource $account = null, string $campaign = 'c-1'): void
    {
        $this->advertised($account ?? $this->of['ads'], $campaign, $from, $to, ['spend' => $spend]);
    }

    private function at(string $path = '', ?LegalEntity $of = null): string
    {
        return '/api/v1/enterprise/companies/'.($of ?? $this->ours)->id.'/budgets'.($path === '' ? '' : '/'.$path);
    }

    /** @param  array<string, mixed>  $as */
    private function writes(array $as = [], ?User $by = null, ?LegalEntity $of = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->postJson($this->at(of: $of), $as + [
            'measure' => 'ad_spend', 'scope' => 'company', 'period_type' => 'month', 'starts_on' => '2026-01-01', 'currency' => 'KWD', 'spread' => 'even', 'total' => '3600', 'why' => 'The plan of the year.',
        ]);
    }

    /** @param  array<string, mixed>  $said */
    private function asksFor(array $said, ?User $by = null, ?LegalEntity $of = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->postJson($this->at($said['id'].'/ask', $of), ['lock_version' => $said['lock_version']]);
    }

    private function answers(User $by, string $how = 'approval', ?LegalEntity $of = null): TestResponse
    {
        $asked = Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.budget.approve')->orderByDesc('id')->firstOrFail();

        return $this->actingAs($by)->postJson("/api/v1/legal/approvals/{$asked->id}/{$how}".($of === null ? '' : '?companies='.implode(',', EntityBooks::verifiedCompanies($of))), ['note' => 'I read every amount.', 'seen_digest' => (string) $asked->payload_digest]);
    }

    /** @param  array<string, mixed>  $as */
    private function planned(array $as = [], ?LegalEntity $of = null, ?User $by = null, ?User $yes = null): BudgetVersion
    {
        $draft = $this->writes($as, $by, $of)->assertCreated()->json('data');
        $this->asksFor($draft, $by, $of)->assertOk();
        $this->answers($yes ?? $this->owner, of: $of !== null && count(EntityBooks::verifiedCompanies($of)) > 1 ? $of : null)->assertOk();

        return BudgetVersion::query()->withoutGlobalScopes()->findOrFail($draft['id']);
    }

    /** @return array<string, string> the rows the older pages read, by the first day of each */
    private function onTheOlderPage(string $measure = 'ad_spend'): array
    {
        return DB::table('budgets')->where('measure', $measure)->orderBy('period_start')->pluck('amount', 'period_start')->map(static fn (string $one): string => rtrim(rtrim($one, '0'), '.'))->all();
    }

    /**
     * @param  LegalEntity|list<LegalEntity>|null  $of
     * @param  array<string, string>  $with
     * @return array<string, mixed>
     */
    private function sees(string $view, LegalEntity|array|null $of = null, array $with = [], ?User $by = null): array
    {
        Cache::flush();
        $of ??= $this->ours;
        $told = $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/views/'.$view.'?'.http_build_query(['companies' => implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of]))] + $with + ['start' => '2026-05-01', 'end' => '2026-05-31']))->assertOk()->json('data');
        $this->assertStringNotContainsString('block_failed', (string) json_encode($told['gaps']));

        return ['blocks' => array_column($told['blocks'], null, 'key')] + $told;
    }

    /** @param  array<string, mixed>  $metric */
    private static function bare(array $metric): string
    {
        return isset($metric['value']) ? self::plain((string) (is_array($metric['value']) ? $metric['value']['amount'] : $metric['value'])) : (string) $metric['state'];
    }

    private static function plain(string $amount): string
    {
        return (string) BigDecimal::of($amount)->strippedOfTrailingZeros();
    }
}
