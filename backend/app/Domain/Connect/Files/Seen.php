<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Fabric\Intake\Broken;
use App\Domain\Fabric\Intake\Reads;
use App\Models\ConnectSource;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Counts what a file holds while its rows go by: how many, which days and currencies, how many stand already, which lines
 * cannot be read, and whether a balance that is written beside each line goes with the amounts.
 */
final class Seen
{
    private const PAGE = 500;

    /** So many lines are named one by one. The others are counted by their reason. */
    private const NAMED = 50;

    /** @var array<string, array{rows: int, there: int}> */
    private array $datasets = [];

    /** @var array<string, int> */
    private array $currencies = [];

    /** @var array<string, int> */
    private array $reasons = [];

    /** @var list<array{line: int, why: string, field: ?string}> */
    private array $lines = [];

    /** @var array<string, list<string>> */
    private array $page = [];

    private ?string $from = null;

    private ?string $to = null;

    /** @var array{amount: BigDecimal, balance: BigDecimal, currency: ?string}|null the line before */
    private ?array $before = null;

    /** @var array{down: int, up: int, down_at: ?int, up_at: ?int} lines whose balance does not go with the one before, read downwards and upwards */
    private array $breaks = ['down' => 0, 'up' => 0, 'down_at' => null, 'up_at' => null];

    private int $read = 0;

    public function __construct(private readonly ConnectSource $source, private readonly Stands $stands, private readonly Reads $reads, private readonly CarbonImmutable $now) {}

    public function hear(Found $found): void
    {
        $this->read++;

        if ($found->row === null) {
            $this->refuse($found->line, (string) $found->why, $found->field);

            return;
        }

        if ($found->row->isGone) {
            return;
        }

        $dataset = Datasets::get($found->dataset);

        try {
            // The text of a bank would be sealed for nothing here.
            $open = array_filter($dataset->fields, static fn (Field $field): bool => $field->type !== 'private');
            $told = $this->reads->row($dataset, new Row($found->row->key, $found->row->seenAt, array_intersect_key($found->row->values, $open), $found->row->children), $this->source->asScope(FileSources::PROVIDER), $this->now);
        } catch (Broken $broken) {
            $this->refuse($found->line, $broken->why, $broken->field);

            return;
        }

        $this->datasets[$dataset->key] ??= ['rows' => 0, 'there' => 0];
        $this->datasets[$dataset->key]['rows']++;
        isset($told->body['currency']) && $this->currencies[$told->body['currency']] = ($this->currencies[$told->body['currency']] ?? 0) + 1;
        $day = substr((string) ($told->body[$dataset->moment] ?? ''), 0, 10);

        if ($day !== '') {
            $this->from = $this->from === null || $day < $this->from ? $day : $this->from;
            $this->to = $this->to === null || $day > $this->to ? $day : $this->to;
        }

        if ($dataset->key === 'movements' && isset($told->body['balance_after'])) {
            $this->goesOn($found->line, $told->body);
        }

        $this->page[$dataset->key][] = $told->key;
        count($this->page[$dataset->key]) >= self::PAGE && $this->ask($dataset->key);
    }

    /** @return array<string, mixed> */
    public function told(): array
    {
        array_map($this->ask(...), array_keys($this->page));
        ksort($this->currencies);
        arsort($this->reasons);

        return ['read' => $this->read, 'datasets' => $this->datasets, 'currencies' => $this->currencies, 'refused' => array_sum($this->reasons), 'reasons' => $this->reasons, 'lines' => $this->lines, 'from' => $this->from, 'to' => $this->to];
    }

    /** @return array{lines: int, at: ?int}|null where the balances written in the table do not go with its amounts, whichever way it runs */
    public function balancesBreak(): ?array
    {
        [$way, $at] = $this->breaks['down'] <= $this->breaks['up'] ? ['down', 'down_at'] : ['up', 'up_at'];

        return $this->breaks[$way] === 0 ? null : ['lines' => $this->breaks[$way], 'at' => $this->breaks[$at]];
    }

    private function refuse(int $line, string $why, ?string $field): void
    {
        $this->reasons[$why] = ($this->reasons[$why] ?? 0) + 1;
        count($this->lines) < self::NAMED && $this->lines[] = ['line' => $line, 'why' => $why, 'field' => $field];
    }

    /** @param  array<string, mixed>  $body */
    private function goesOn(int $line, array $body): void
    {
        $now = ['amount' => BigDecimal::of($body['amount']), 'balance' => BigDecimal::of($body['balance_after']), 'currency' => $body['currency'] ?? null];
        $before = $this->before;
        $this->before = $now;

        if ($before === null || $before['currency'] !== $now['currency']) {
            return;
        }

        foreach (['down' => $before['balance']->plus($now['amount'])->isEqualTo($now['balance']), 'up' => $now['balance']->plus($before['amount'])->isEqualTo($before['balance'])] as $way => $fits) {
            if (! $fits) {
                $this->breaks[$way]++;
                $this->breaks[$way.'_at'] ??= $line;
            }
        }
    }

    private function ask(string $dataset): void
    {
        $this->datasets[$dataset]['there'] += count(array_filter($this->stands->among($this->source, $dataset, $this->page[$dataset]), static fn (array $one): bool => ! $one['gone']));
        $this->page[$dataset] = [];
    }
}
