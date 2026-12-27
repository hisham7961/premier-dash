<?php

declare(strict_types=1);

namespace World;

require_once __DIR__.'/Business.php';

/** `STORIES.md`, written out of the business itself: `php tools/v7/world/Book.php > tools/v7/world/STORIES.md`. */
final class Book
{
    /** The day the figures in the book are told of. A world that is made ends yesterday, and its command prints its own. */
    private const LAST_DAY = '2025-12-20';

    public static function page(): string
    {
        $until = Calendar::of(self::LAST_DAY);
        $from = Calendar::month($until - 14, -1);
        $rows = [];

        foreach ([
            new Plan('The company that trades', 'book', 'KWD', 'KW', 10_800, $from, $until, 40, 0, Catalogue::of('KWD')),
            new Plan('The company that sells a service', 'book', 'USD', 'US', 0, $from, $until, 4, 2.5, Catalogue::of('USD', 3.25), [], false),
        ] as $plan) {
            $business = new Business($plan);

            foreach ($business->told() as $ignored) {
            }

            $rows[] = "\n## {$plan->name}\n\n| Story | Days | Where | What is seen | Its figures in the book | Asked for by |\n|---|---|---|---|---|---|";
            $says = array_merge(...array_values(Stories::ALL));
            $all = $business->stories->all();

            foreach ($business->stories->ofThisCompany() as $name) {
                $one = $all[$name];
                $days = array_map(static fn (string $day): string => self::away(Calendar::of($day) - $until, $until - $from), $one['days']);
                $figures = implode(', ', array_map(static fn (string $of, string $figure): string => str_replace('_', ' ', $of).' '.$figure, array_keys($one['figures']), $one['figures']));
                $rows[] = "| `{$name}` | ".implode(' to ', array_unique($days))." | `{$one['source']}`".($one['dataset'] === '' ? ', its account' : ", `{$one['dataset']}`").($one['keys'] === [] ? '' : ' '.implode(', ', array_map(static fn (string $key): string => '`'.str_replace('|', '\\|', $key).'`', $one['keys'])))." | {$says[$name][0]} | {$figures} | {$says[$name][1]} |";
            }
        }

        $rows[] = "\n## Where Odoo holds orders of the shop as well\n\nTold by the command, for only it knows the mirror.\n\n| Story | What is seen | Asked for by |\n|---|---|---|";

        foreach (Stories::ALL['books'] as $name => [$seen, $asks]) {
            $rows[] = "| `{$name}` | {$seen} | {$asks} |";
        }

        return <<<'MD'
            # The stories in the invented world

            Each is planted once in a company, on days counted back from the last day of the world. Another world may have one a few days later: a payout is made on working days only, and cash is handed over on Sundays.
            The figures are those of the book: seed `book`, two months that end on 20 December 2025, forty orders a day. Another size, seed or day has other figures, and the command that makes a world prints its own.
            Written by `php tools/v7/world/Book.php`, and held to the business by `TheInventedBusinessAgreesWithItselfTest`. Do not change it by hand.
            MD."\n".implode("\n", $rows)."\n";
    }

    private static function away(int $days, int $all): string
    {
        return match (true) {
            $days === 0 => 'the last day',
            $days > 0 => "{$days} days after it",
            -$days >= $all => 'the first day',
            default => -$days.' days before it',
        };
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    echo Book::page();
}
