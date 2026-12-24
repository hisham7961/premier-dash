<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\PostCondition;

/**
 * What the code does while a test runs is held to `WhatMayLeave`: a row copied from Odoo is changed by the
 * places named there alone, and a request that is more than "give me this page" is made by the classes
 * named there alone.
 *
 * Every test asks this of everything it runs, so a page, a job or a tool is held to it by its own first test.
 * What a test writes down itself, to have something to look at, is no act of the application.
 */
trait NothingLeavesUnseen
{
    /** @var list<string>|null tables that hold what was copied */
    private static ?array $copied = null;

    /** @var array<string, true> */
    private array $unseen = [];

    protected function watchWhatLeaves(): void
    {
        DB::connection()->beforeExecuting(function (string $query): void {
            preg_match_all('/\b(?:insert into|update|delete from|truncate(?: table)?)\s+(?:only\s+)?"?(\w+)"?/i', $query, $changes);
            $copied = array_intersect($changes[1], self::copiedTables());
            $by = $copied === [] ? null : $this->whoIsAtWork();

            if ($by !== null && array_find_key(WhatMayLeave::CHANGES_THE_COPY, static fn (string $what, string $place): bool => str_starts_with($by[0], $place)) === null) {
                $this->unseen[sprintf('app/%s:%d changes "%s", which is a copy of Odoo', $by[0], $by[1], implode('", "', $copied))] = true;
            }
        });

        Event::listen(function (RequestSending $asked): void {
            $by = $this->whoIsAtWork();

            if ($by !== null && ! in_array($asked->request->method(), ['GET', 'HEAD'], true)
                && ! in_array('App\\'.strtr(substr($by[0], 0, -4), '/', '\\'), WhatMayLeave::ASKS_WITH_A_BODY, true)) {
                $this->unseen[sprintf('app/%s:%d sends %s to somebody', $by[0], $by[1], $asked->request->method())] = true;
            }
        });
    }

    #[PostCondition]
    protected function nothingLeftUnseen(): void
    {
        if ($this->unseen !== []) {
            self::fail("Only the places in WhatMayLeave may do this:\n - ".implode("\n - ", array_keys($this->unseen)));
        }
    }

    /** @return array{string, int}|null the innermost place of the application, or null where the test itself is at work */
    private function whoIsAtWork(): ?array
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $step) {
            $file = (string) ($step['file'] ?? '');

            // A model is written by whoever holds it.
            if (str_starts_with($file, app_path().'/') && ! str_starts_with($file, app_path('Models').'/')) {
                return [substr($file, strlen(app_path()) + 1), (int) ($step['line'] ?? 0)];
            }

            if (str_starts_with($file, base_path('tests').'/') && $file !== __FILE__) {
                return null;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function copiedTables(): array
    {
        return self::$copied ??= DB::connection()->getPdo()->query(
            "select table_name from information_schema.columns where table_schema = current_schema() and column_name in ('odoo_id', 'synced_at') group by table_name having count(*) = 2",
        )->fetchAll(\PDO::FETCH_COLUMN);
    }
}
