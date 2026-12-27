<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Processes of the companies of {@see EnterpriseWorld}: logs of steps, and records that show steps. All of it is invented. */
trait WorkThatRuns
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use StandsBehindAProfile;

    private const DAYS = ['start' => '2026-05-01', 'end' => '2026-05-15'];

    private const SEES_WORK = [P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::LEGAL_VIEW, P::SALES_VIEW, P::PURCHASES_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_EXPENSES];

    private int $told = 0;

    /**
     * What a system tells of its cases: by the case, each step with its moment.
     *
     * @param  array<string, list<array{0: string, 1: string, 2?: array<string, mixed>}>>  $cases
     */
    private function logged(ConnectSource $source, string $process, array $cases): void
    {
        $rows = [];

        foreach ($cases as $case => $steps) {
            foreach ($steps as $step) {
                $rows[] = ['key' => 'e'.++$this->told, 'seen_at' => '2026-05-15T08:00:00Z', 'process' => $process, 'case_key' => (string) $case, 'activity' => $step[0], 'at' => strlen($step[1]) === 16 ? $step[1].':00Z' : $step[1], ...$step[2] ?? []];
            }
        }

        $this->takeIn($source, 'case_events', $rows);
    }

    private function lookedAt(LegalEntity $company, string $process, string $from = '2026-05-01', string $to = '2026-05-15'): LookedAt
    {
        // Every look of a test is one of another request.
        $this->app->forgetScopedInstances();
        app(Processes::class);

        return $this->unattended($company, static fn (): LookedAt => app(Looks::class)->one($company, $process, DateRange::of($from, $to)));
    }

    /** @param  list<array<string, mixed>>  $tries */
    private function parcel(ConnectSource $source, string $key, ?string $order, string $made, ?string $delivered, array $tries = [], array $as = []): void
    {
        $this->takeIn($source, 'parcels', [['key' => $key, 'seen_at' => $delivered ?? $made, 'direction' => 'out', 'state' => $delivered === null ? 'in_transit' : 'delivered', 'made_at' => $made, 'delivered_at' => $delivered, 'order_key' => $order, 'order_number' => $order, 'children' => ['parcel_events' => $tries], ...$as]]);
    }

    /** @param  list<string>  $does  codes of what it does, as its profile says */
    private function doesBusiness(LegalEntity $company, array $does): void
    {
        $this->unattended($company, fn () => StrategyProfileVersion::make($company, $this->standBehind($company, [Section::ACTIVITIES => array_map(static fn (string $one): Statement => new Statement('activity:'.$one, ['name' => ucfirst($one), 'code' => $one], Standing::OWNER_STATED), $does)], $this->owner), $this->owner));
    }

    /** @param  array<string, int>  $of  of which books */
    private function bought(array $of, int $id, string $day, ?string $approved): void
    {
        DB::table('purchase_orders')->insert([...$of, 'odoo_id' => $id, 'name' => "PO-{$id}", 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'state' => 'purchase', 'date_order' => $day, 'date_approve' => $approved, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, int> the ways of the cases in short, by how many took them */
    private static function ways(LookedAt $look): array
    {
        $ways = [];

        foreach ($look->mined?->told['variants'] ?? [] as $one) {
            $ways[implode(' ', $one['path'])] = $one['number'];
        }

        ksort($ways);

        return $ways;
    }

    /**
     * @param  LegalEntity|list<LegalEntity>  $of
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function look(string $view, LegalEntity|array $of, array $with = [], ?User $by = null): array
    {
        Cache::flush();
        // A browser asks one at a time: what one request found out is not known to the next.
        $this->app->forgetScopedInstances();
        $told = $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/views/excellence.'.$view.'?'.http_build_query(['companies' => implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of])), ...self::DAYS, ...$with]))->assertOk()->json('data');
        self::assertSame([], array_values(array_filter(array_column($told['gaps'], 'key'), static fn (string $one): bool => $one === 'enterprise_ground.block_failed')), 'A block failed: '.json_encode($told['gaps'], JSON_UNESCAPED_UNICODE));
        $told['blocks'] = array_column($told['blocks'], null, 'key');

        return $told;
    }

    /**
     * The rows of a table in short, by the key of the row: an amount as it is told, a state by its words, nothing as a dash.
     *
     * @param  array<string, mixed>  $told
     * @return array<string, array<string, mixed>>
     */
    private static function rows(array $told, string $block, string ...$columns): array
    {
        $rows = [];

        foreach ($told['blocks'][$block]['rows'] ?? [] as $row) {
            $rows[$row['key']] = array_map(static fn (string $one): string => self::cell($row['cells'][$one] ?? null), $columns);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, string>
     */
    private static function tiles(array $told, string $block): array
    {
        return array_map(static fn (array $one): string => self::cell($one['value']), array_column($told['blocks'][$block]['tiles'] ?? [], null, 'key'));
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<string>
     */
    private static function sentences(array $told, string $block): array
    {
        return array_map(static fn (array $one): string => preg_replace('/[\x{2066}-\x{2069}]/u', '', $one['said']['text']), $told['blocks'][$block]['sentences'] ?? []);
    }

    private static function cell(mixed $cell): string
    {
        return match (true) {
            $cell === null => '-',
            is_array($cell) && array_key_exists('text', $cell) => $cell['text'],
            is_array($cell) && isset($cell['said']) => is_array($cell['said']) ? $cell['said']['text'] : $cell['said'],
            is_array($cell) && ($cell['state'] ?? null) === 'unavailable' => '-',
            is_array($cell) && array_key_exists('value', $cell) => ($cell['state'] === 'ok' ? '' : '~').self::inPlain((string) $cell['value']).(isset($cell['currency']) ? ' '.$cell['currency'] : ''),
            default => (string) $cell,
        };
    }
}
