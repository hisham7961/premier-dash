#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Whether a release asks the database more often than the one before, question by question.
 *
 *   php tools/bench/asked-more.php FOLDER
 *   php tools/bench/asked-more.php FOLDER --more=15
 *
 * The folder holds `before-`, `off-`, `rest-` and `on-` for `business`, `legal` and `center`, each what `api.php` or
 * `strategy-pages.php` wrote with `--json`: the release before and this one with a workforce center nobody ever turned on, over
 * the same records; then this one with the center turned off and with it on and nobody at work, over records with a workforce
 * in them. Offices bring people, and a list of people asks more where there are more, so the second pair is compared in itself.
 * A number of statements does not depend on how busy the machine is, so one request of each is enough.
 *
 * The table is left as `asked.md` in the folder.
 *
 * It ends with 1 where a question asks more with the center off than before, or more than `--more` (15) with it on, or
 * is answered by one of them alone. Each is named. One statement either way is chance and is let pass for each question: the
 * time a sign-in was last used is written once a second, so of two quick answers only one writes it. The first reader may ask one
 * thing more: whether the center is on, which is kept for ten minutes, and every question of `api.php` is a first reader's of
 * something. Chance goes both ways, so the sums of the table say whether it was chance. What may not be asked at all is held
 * by `OffCostsNothingTest`, exactly.
 */
$folder = $argv[1] ?? '';
$more = 15;

foreach (array_slice($argv, 2) as $argument) {
    match (true) {
        str_starts_with($argument, '--more=') => $more = (int) substr($argument, 7),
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

$lines = ['| Questions | Asked | Statements, release before | Center never turned on | More | With a workforce: center turned off | Center on, nobody at work | More |', '|---|---:|---:|---:|---:|---:|---:|---:|'];
$wrong = $named = [];

foreach (['business' => 'Business', 'legal' => 'Legal', 'center' => 'Strategic center, by address'] as $what => $name) {
    $cells = [];

    foreach ([['before', 'off', 'with the center off', 1, 2], ['rest', 'on', 'with the center on', $more, $more + 1]] as [$one, $other, $said, $may, $mayFirst]) {
        if (! is_file("{$folder}/{$one}-{$what}.json") || ! is_file("{$folder}/{$other}-{$what}.json")) {
            $wrong[] = "{$name}: not asked {$said} and without it";
            $cells = [...$cells, '–', '–', '–'];

            continue;
        }

        [$before, $after] = [$read("{$folder}/{$one}-{$what}.json"), $read("{$folder}/{$other}-{$what}.json")];
        $both = array_intersect_key($before, $after);
        $asked ??= count($both);

        foreach (array_diff_key($before, $both) + array_diff_key($after, $both) as $question => $of) {
            $wrong[] = "{$question}: answered by one of them only";
        }

        foreach ($both as $question => [$was, $wasFirst]) {
            [$now, $nowFirst] = $after[$question];
            // One is chance, and the first reader asks one setting more: see above.
            match (true) {
                $now - $was > $may => $wrong[] = "{$question}: {$was} statements, {$now} {$said}",
                $nowFirst - $wasFirst > $mayFirst => $wrong[] = "{$question}: {$wasFirst} statements for the first reader, {$nowFirst} {$said}",
                default => null,
            };

            if ($other === 'on' && $now - $was > 1) {
                $named[$now - $was][] = $question;
            }
        }

        $sums = array_map(static fn (array $of): int => (int) array_sum(array_column(array_intersect_key($of, $both), 0)), [$before, $after]);

        // Chance goes both ways; what is only ever more is not chance. One in twenty may have met the setting.
        if ($other === 'off' && $sums[1] > $sums[0] + max(3, count($both) / 20)) {
            $wrong[] = "{$name}: {$sums[0]} statements before, {$sums[1]} {$said}";
        }

        $cells = [...$cells, number_format($sums[0]), number_format($sums[1]), sprintf('%+d', $sums[1] - $sums[0])];
    }

    $lines[] = sprintf('| %s | %d | %s |', $name, $asked ?? 0, implode(' | ', $cells));
    unset($asked);
}

krsort($named);
$text = implode("\n", $lines);

foreach ($named as $by => $questions) {
    $text .= sprintf("\n%s%d more with the center on: %s%s.", $by === array_key_first($named) ? "\n- " : '- ', $by, implode(', ', array_map(static fn (string $one): string => "`{$one}`", array_slice($questions, 0, 6))), count($questions) > 6 ? sprintf(' and %d others', count($questions) - 6) : '');
}

file_put_contents($folder.'/asked.md', $text."\n");
echo $text, "\n";

foreach ($wrong as $one) {
    fwrite(STDERR, "MORE  {$one}\n");
}

exit($wrong === [] ? 0 : 1);
