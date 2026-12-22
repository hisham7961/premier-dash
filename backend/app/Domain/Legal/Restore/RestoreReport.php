<?php

declare(strict_types=1);

namespace App\Domain\Legal\Restore;

/**
 * What a restore did, or would do. Tables and numbers, and never what a row says.
 */
final class RestoreReport
{
    /** @var list<string> why nothing was put back */
    public array $refused = [];

    /** @var array<string, array{in_the_copy: int, here_already: int, put_back: int, left_out: int}> */
    public array $tables = [];

    /** @var array<string, int> why a row was left out, or a name in it emptied, and how often */
    public array $notes = [];

    /** @var array{named: int, here_already: int, copied: int, missing: int, not_the_file_recorded: int} */
    public array $files = ['named' => 0, 'here_already' => 0, 'copied' => 0, 'missing' => 0, 'not_the_file_recorded' => 0];

    public function refuse(string $why): void
    {
        $this->refused[] = $why;
    }

    public function count(string $table, string $what, int $rows): void
    {
        $this->tables[$table] ??= ['in_the_copy' => 0, 'here_already' => 0, 'put_back' => 0, 'left_out' => 0];
        $this->tables[$table][$what] += $rows;
    }

    public function note(string $what, int $rows): void
    {
        if ($rows > 0) {
            $this->notes[$what] = ($this->notes[$what] ?? 0) + $rows;
        }
    }

    public function total(string $what): int
    {
        return array_sum(array_column($this->tables, $what));
    }
}
