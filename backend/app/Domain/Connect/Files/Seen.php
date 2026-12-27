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

    /** @var array<string, true> the days the file tells of */
    private array $days = [];

    /** @var array<string, int> */
    private array $currencies = [];

    /** @var array<string, int> */
    private array $reasons = [];

    /** @var list<array{line: int, why: string, field: ?string}> */
    private array $lines = [];

    /** @var array<string, array<array-key, array<string, mixed>>> what is said, by number */
    private array $page = [];

    private ?string $from = null;

    private ?string $to = null;

    /** @var array{amount: BigDecimal, balance: BigDecimal, currency: ?string}|null the line before */
    private ?array $before = null;

    /** @var array{down: int, up: int, down_at: ?int, up_at: ?int} lines whose balance does not go with the one before, read downwards and upwards */
    private array $breaks = ['down' => 0, 'up' => 0, 'down_at' => null, 'up_at' => null];

    private int $read = 0;

    /** @var array<string, array{fresh: int, there: int}> movements by day, amount and currency */
    private array $alike = [];

    /** Lines of a payout whose amount less its fee is not what they say came of it. */
    private int $offs = 0;

    /** Things of which other words stand than the file says. */
    private int $changes = 0;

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
        $this->offs += count(array_filter($told->body['payout_items'] ?? [], self::isOff(...)));
        $day = substr((string) ($told->body[$dataset->moment] ?? ''), 0, 10);

        if ($day !== '') {
            $this->days[$day] = true;
            $this->from = $this->from === null || $day < $this->from ? $day : $this->from;
            $this->to = $this->to === null || $day > $this->to ? $day : $this->to;
        }

        if ($dataset->key === 'movements' && isset($told->body['balance_after'])) {
            $this->goesOn($found->line, $told->body);
        }

        $this->page[$dataset->key][$told->key] = [...$told->body, ...array_map(static fn (): null => null, array_diff_key($told->emptied, $dataset->children))];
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

    /** @return list<string> */
    public function days(): array
    {
        return array_keys($this->days);
    }

    /** How many of the things of the file stand already. */
    public function there(string $dataset): int
    {
        return $this->datasets[$dataset]['there'] ?? 0;
    }

    /** How many things say something else now than the file. For movements what counts is asked elsewhere. */
    public function changes(): int
    {
        return $this->changes;
    }

    /** How many movements that are new came in before with the same day and amount, under numbers this file does not have. */
    public function underOtherNumbers(): int
    {
        $found = 0;

        foreach ($this->from === null || $this->to === null || array_sum(array_column($this->alike, 'fresh')) === 0 ? [] : $this->stands->movementsByDay($this->source, $this->from, $this->to) as $one) {
            $its = $this->alike[self::alike($one['day'], $one['amount'], $one['currency'])] ?? null;
            $its === null || $found += max(0, min($its['fresh'], $one['rows'] - $its['there']));
        }

        return $found;
    }

    /** @return array{lines: int, at: ?int}|null where the balances written in the table do not go with its amounts, whichever way it runs */
    public function balancesBreak(): ?array
    {
        [$way, $at] = $this->breaks['down'] <= $this->breaks['up'] ? ['down', 'down_at'] : ['up', 'up_at'];

        return $this->breaks[$way] === 0 ? null : ['lines' => $this->breaks[$way], 'at' => $this->breaks[$at]];
    }

    /** How many lines of payouts bring another amount than what was paid less the fee. */
    public function linesOff(): int
    {
        return $this->offs;
    }

    /** @param  array<string, mixed>  $line */
    private static function isOff(array $line): bool
    {
        return isset($line['amount'], $line['fee'], $line['net']) && ! BigDecimal::of($line['amount'])->minus($line['fee'])->isEqualTo($line['net']);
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

    private static function alike(string $day, string $amount, string $currency): string
    {
        return hash('xxh128', $day.'|'.BigDecimal::of($amount)->strippedOfTrailingZeros().'|'.$currency, true);
    }

    private function ask(string $dataset): void
    {
        $page = $this->page[$dataset];
        $this->page[$dataset] = [];
        $keys = array_map(strval(...), array_keys($page));
        $there = array_filter($this->stands->among($this->source, $dataset, $keys), static fn (array $one): bool => ! $one['gone']);
        $this->datasets[$dataset]['there'] += count($there);

        if ($dataset === 'movements') {
            foreach ($page as $key => $body) {
                $alike = self::alike(substr((string) ($body['booked_on'] ?? ''), 0, 10), (string) $body['amount'], (string) ($body['currency'] ?? ''));
                $this->alike[$alike] ??= ['fresh' => 0, 'there' => 0];
                $this->alike[$alike][isset($there[$key]) ? 'there' : 'fresh']++;
            }

            return;
        }

        foreach ($this->stands->said($this->source, $dataset, array_map(strval(...), array_keys($there))) as $key => $was) {
            array_any($page[$key], static fn (mixed $is, string $field): bool => ($was[$field] ?? null) != $is) && $this->changes++;
        }
    }
}
