<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Identity\Matcher;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use App\Models\FabricEntity;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Projects with subscribers, costs, services and work, and a view as a browser asks for it. */
trait TechnologyWorld
{
    use EnterpriseWorld;

    private const string VIEW = P::ENTERPRISE_VIEW_TECHNOLOGY;

    /** A service that tells of several projects by their names, as a billing service, a cloud and a repository do. */
    private function teller(LegalEntity $company, string $key = 'told-by-one'): ConnectSource
    {
        return $this->giveSource($this->accountOf($company, 'invented_cloud', ['name' => 'Invented teller '.$key]), $company, 'system', $key);
    }

    /** @return array<string, int> the number of each project by its name, once what tells of it was read */
    private function projectsOf(LegalEntity $company): array
    {
        return $this->unattended($company, static function () use ($company): array {
            app(Matcher::class)->propose((int) $company->id, 'project');

            return FabricEntity::query()->where('legal_entity_id', $company->id)->where('kind', 'project')->pluck('id', 'name')->all();
        });
    }

    /**
     * Rows a source tells, none of which may be refused.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function tells(ConnectSource $source, string $dataset, array $rows): void
    {
        self::assertSame([], $this->takeIn($source, $dataset, $rows)->refused);
    }

    /** @return list<string> so many customers as a source is known to name them */
    private function customersOf(LegalEntity $company, int $many): array
    {
        return $this->unattended($company, static fn (): array => array_map(static fn (int $n): string => app(Persons::class)->digest((int) $company->id, 'customer', "person-{$n}"), range(1, $many)));
    }

    /** @param  array<string, mixed>  $as */
    private function subscribes(ConnectSource $to, string $key, string $customer, string $price, array $as = [], string $seenAt = '2026-03-01T00:00:00Z'): void
    {
        $this->tells($to, 'subscriptions', [$as + ['key' => $key, 'seen_at' => $seenAt, 'customer' => $this->unattended(collect([$this->ours, $this->ownBooks, $this->theirs])->firstWhere('id', $to->legal_entity_id), static fn (): string => app(Persons::class)->digest((int) $to->legal_entity_id, 'customer', $customer)), 'state' => 'active', 'started_at' => '2026-03-01T00:00:00Z', 'price' => $price, 'currency' => 'USD', 'every' => 'month', 'every_count' => 1]]);
    }

    /**
     * @param  LegalEntity|list<LegalEntity>  $of
     * @param  array<string, mixed>  $with
     * @return array<string, mixed> with its blocks by their keys
     */
    private function look(string $view, LegalEntity|array $of, array $with = [], ?User $by = null): array
    {
        Cache::flush();
        $told = $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/views/technology.'.$view.'?'.http_build_query(['companies' => implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, is_array($of) ? $of : [$of])), 'start' => '2026-05-01', 'end' => '2026-05-15', ...$with]))->assertOk()->json('data');
        self::assertSame([], array_values(array_filter(array_column($told['gaps'], 'key'), static fn (string $one): bool => $one === 'enterprise_ground.block_failed')), 'A block failed: '.json_encode($told['gaps'], JSON_UNESCAPED_UNICODE));
        $told['blocks'] = array_column($told['blocks'], null, 'key');

        return $told;
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, list<string>>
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
    private static function tiles(array $told, string $block = 'at_a_glance'): array
    {
        return array_map(static fn (array $one): string => self::cell($one['value']), array_column($told['blocks'][$block]['tiles'] ?? [], null, 'key'));
    }

    /**
     * @param  array<string, mixed>  $told
     * @return array<string, string>
     */
    private static function steps(array $told, string $block): array
    {
        return ['from' => self::cell($told['blocks'][$block]['from']['value'])] + array_map(static fn (array $one): string => self::cell($one['value']), array_column($told['blocks'][$block]['steps'], null, 'key')) + ['to' => self::cell($told['blocks'][$block]['to']['value'])];
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<string>
     */
    private static function sentences(array $told, string $block): array
    {
        return array_map(static fn (array $one): string => (string) preg_replace('/[\x{2066}-\x{2069}]/u', '', $one['said']['text']), $told['blocks'][$block]['sentences'] ?? []);
    }

    private static function cell(mixed $cell): string
    {
        return match (true) {
            $cell === null => '-',
            is_array($cell) && array_key_exists('text', $cell) => $cell['text'],
            is_array($cell) && isset($cell['said']) => is_array($cell['said']) ? $cell['said']['text'] : $cell['said'],
            is_array($cell) && ($cell['state'] ?? null) === 'unavailable' => '-',
            is_array($cell) && ($cell['state'] ?? null) === 'range' => self::plain((string) $cell['low']).'..'.self::plain((string) $cell['high']),
            is_array($cell) && array_key_exists('value', $cell) => ($cell['state'] === 'ok' ? '' : '~').self::plain((string) $cell['value']).(isset($cell['currency']) ? ' '.$cell['currency'] : ''),
            default => (string) $cell,
        };
    }

    private static function plain(string $digits): string
    {
        return str_contains($digits, '.') ? rtrim(rtrim($digits, '0'), '.') : $digits;
    }
}
