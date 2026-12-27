<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Models\ConnectSource;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Accounts, payouts and what people said of them, for the companies of {@see EnterpriseWorld}. Everything in it is invented. */
trait TreasuryWorld
{
    use EnterpriseWorld;
    use MoneyOnItsWay;

    private const TREASURER = [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_RECEIVABLES];

    /** @param  array<string, string>  $kinds  an amount by its kind */
    private function holds(ConnectSource $account, array $kinds, string $day = '2026-05-15', string $in = 'KWD'): void
    {
        $this->takeIn($account, 'balances', array_map(static fn (string $kind, string $amount): array => ['key' => "{$kind}-{$in}-{$day}", 'at' => $day.'T05:00:00Z', 'seen_at' => $day.'T05:00:00Z', 'kind' => $kind, 'amount' => $amount, 'currency' => $in], array_keys($kinds), $kinds));
    }

    /** @param  array<string, mixed>  $as */
    private function restricted(LegalEntity $company, ConnectSource $account, string $amount, array $as = []): EnterpriseRestriction
    {
        return $this->unattended($company, fn (): EnterpriseRestriction => EnterpriseRestriction::query()->create([
            'legal_entity_id' => $company->id, 'connect_source_id' => $account->id, 'currency' => 'KWD', 'amount' => $amount, 'reason' => 'guarantee', 'about' => 'Invented guarantee', 'from_day' => '2026-05-01', 'recorded_by' => $this->owner->id, ...$as,
        ]));
    }

    /**
     * A view as a browser asks for it, with its blocks by their keys.
     *
     * @param  LegalEntity|list<LegalEntity>  $of
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function look(string $view, LegalEntity|array $of, array $with = [], ?User $by = null): array
    {
        Cache::flush();
        $told = $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/views/treasury.'.$view.'?'.http_build_query(['companies' => implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of])), ...$with]))->assertOk()->json('data');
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
