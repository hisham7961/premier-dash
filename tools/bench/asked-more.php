#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Whether a release asks the database more often than the one before, question by question.
 *
 *   php tools/bench/asked-more.php FOLDER
 *   php tools/bench/asked-more.php FOLDER --more=6 --into=docs/v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md
 *
 * The folder holds `before-`, `off-` and `on-` for `business`, `legal` and `center`, each what `api.php` or `strategy-pages.php`
 * wrote with `--json`: the release before, this one with the workforce center off, and this one with it on and nobody at work.
 * A number of statements does not depend on how busy the machine is, so one request of each is enough.
 *
 * It ends with 1 where a question asks more with the center off than before, or more than `--more` (6) with it on, or
 * is answered by one of them alone. Each is named. What is compared is the next reader; the first one after everything
 * kept was let go may ask one thing more: whether the center is on, which is kept for ten minutes.
 */
$folder = $argv[1] ?? '';
$more = 6;
$into = null;

foreach (array_slice($argv, 2) as $argument) {
    match (true) {
        str_starts_with($argument, '--more=') => $more = (int) substr($argument, 7),
        str_starts_with($argument, '--into=') => $into = substr($argument, 7),
        default => exit("Unrecognised argument: {$argument}\n"),
    };
}

/** @return array<string, array{int, int}> statements by question: of the next reader, and of the first after everything kept was let go */
$read = static function (string $file): array {
    $said = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    return isset($said['addresses'])
        ? array_map(static fn (array $one): array => [(int) $one['statements_next'], (int) $one['statements']], $said['addresses'])
        : array_map(static fn (array $one): array => [(int) ($one['least'] ?? $one['queries']), (int) ($one['least'] ?? $one['queries'])], $said['results']);
};

$lines = ['| Questions | Asked | Statements, release before | Center off | Center on, nobody at work | More when off | More when on |', '|---|---:|---:|---:|---:|---:|---:|'];
$wrong = $named = [];

foreach (['business' => 'Business', 'legal' => 'Legal', 'center' => 'Strategic center, by address'] as $what => $name) {
    if (! is_file("{$folder}/before-{$what}.json") || ! is_file("{$folder}/off-{$what}.json")) {
        continue;
    }

    [$before, $off] = [$read("{$folder}/before-{$what}.json"), $read("{$folder}/off-{$what}.json")];
    $on = is_file("{$folder}/on-{$what}.json") ? $read("{$folder}/on-{$what}.json") : null;
    $both = array_intersect_key($before, $off, $on ?? $off);

    foreach (array_diff_key($before, $both) + array_diff_key($off, $both) as $question => $one) {
        $wrong[] = "{$question}: answered by one of them only";
    }

    $sum = static fn (?array $of): string => $of === null ? '–' : number_format(array_sum(array_column(array_intersect_key($of, $both), 0)));
    $counted = [0, 0];

    foreach ($both as $question => [$was]) {
        [$isOff, $isOn] = [$off[$question][0] - $was, $on === null ? 0 : $on[$question][0] - $was];
        $counted[0] += $isOff > 0 ? 1 : 0;
        $counted[1] += $isOn > 0 ? 1 : 0;
        // Whether the center is on is a setting, and a setting is kept for ten minutes: the first reader asks for it.
        $first = $off[$question][1] - $before[$question][1];
        $isOff <= 0 && $first > 1 && $wrong[] = "{$question}: {$first} more for the first reader with the center off";
        $isOff > 0 && $wrong[] = "{$question}: {$was} before, {$off[$question][0]} with the center off";
        $isOn > $more && $wrong[] = "{$question}: {$was} before, {$on[$question][0]} with the center on";
        $isOn > 0 && $named[$isOn][] = $question;
    }

    $lines[] = sprintf('| %s | %d | %s | %s | %s | %d | %s |', $name, count($both), $sum($before), $sum($off), $sum($on), $counted[0], $on === null ? '–' : $counted[1]);
}

krsort($named);
$text = implode("\n", $lines);

foreach ($named as $by => $questions) {
    $text .= sprintf("\n%s%d more with the center on: %s%s.", $by === array_key_first($named) ? "\n- " : '- ', $by, implode(', ', array_map(static fn (string $one): string => "`{$one}`", array_slice($questions, 0, 6))), count($questions) > 6 ? sprintf(' and %d others', count($questions) - 6) : '');
}

file_put_contents($folder.'/asked.md', $text."\n");
echo $text, "\n";

if ($into !== null) {
    file_put_contents($into, (string) preg_replace_callback('/(<!-- measured: asked -->\n).*?(<!-- end -->)/s', static fn (array $m): string => $m[1].$text."\n".$m[2], (string) file_get_contents($into)));
}

foreach ($wrong as $one) {
    fwrite(STDERR, "MORE  {$one}\n");
}

exit(count($lines) < 3 || $wrong !== [] ? 1 : 0);
