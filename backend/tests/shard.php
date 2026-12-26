<?php

declare(strict_types=1);

/*
 * The test files of one part of the suite, one per line: `php tests/shard.php 3/8`.
 *
 * The pipeline runs the parts side by side, each with a database of its own. Every file phpunit.xml
 * would find is in exactly one part, so the parts together are the whole suite. What takes longest is
 * dealt out first, each to the part that has the least so far, which keeps them about as long.
 *
 * How long a file takes is told by its size, but for those that take far longer than they are large:
 * the pipeline names them after every part (`tests/longest.php`), and they stand here with their
 * seconds. A number that is out of date only makes one part longer than another.
 */
const A_SECOND = 3000;

const TAKES_LONG = [
    'Feature/Legal/LegalEntityIsolation' => 1200,
    'Feature/Strategy/Isolation/EveryAddressOfTheCenter' => 180,
    'Feature/Strategy/Isolation/NothingOfTheCenterElsewhere' => 125,
    'Feature/Legal/EntityRestore' => 117,
    'Feature/Workforce/Office/AnyOfficeInAnyOrder' => 120,
    'Feature/Workforce/Isolation/NothingOfOneOfficeInAnother' => 115,
    'Feature/Legal/FilingAnswers' => 104,
    'Feature/Strategy/Isolation/TheDoorOfEveryAddress' => 102,
    'Feature/Workforce/Isolation/EveryAddressOfAnOffice' => 100,
    'Feature/Strategy/Isolation/WhatWaitsInTheQueue' => 97,
    'Feature/Workforce/Isolation/WhatIsKeptAndRepeated' => 95,
    'Feature/Legal/FilingRegister' => 93,
    'Feature/Ai/EvaluationCorpus' => 86,
    'Feature/Strategy/Chances/WhatIsFound' => 80,
    'Feature/Workforce/Skills/EverySkillInEveryOffice' => 80,
    'Feature/Workforce/Isolation/TheDoorOfEveryOffice' => 79,
    'Feature/Strategy/Officer/WorkAfterAChange' => 73,
    'Feature/Workforce/Plans/Projects' => 73,
    'Feature/Legal/TaxInCashFlow' => 71,
    'Feature/Strategy/Chances/YesToAPaper' => 68,
    'Feature/Access/PageAccess' => 60,
    'Feature/Strategy/Center/WorkThatWaited' => 57,
    'Feature/Workforce/Plans/WhichResultWasDecided' => 55,
    'Feature/Workforce/Plans/AnotherVersion' => 50,
    'Feature/Odoo/ThreeReleasesAtOnce' => 49,
    'Feature/Reporting/Export' => 45,
    'Feature/Strategy/Profile/WhatTheProfileChanges' => 42,
    'Feature/Strategy/Isolation/WhatTheAssistantReadsOfACompany' => 41,
    'Feature/Strategy/Board/ADecisionLives' => 41,
];

[$part, $of] = array_map(intval(...), explode('/', $argv[1] ?? '') + [1 => 0]);

if ($part < 1 || $of < $part) {
    fwrite(STDERR, "Usage: php tests/shard.php PART/PARTS\n");

    exit(1);
}

$files = [];

foreach (['Unit', 'Feature', 'Architecture'] as $suite) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/'.$suite, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), 'Test.php')) {
            $path = substr($file->getPathname(), strlen(__DIR__) + 1);
            $seconds = TAKES_LONG[substr($path, 0, -strlen('Test.php'))] ?? null;
            $files['tests/'.$path] = $seconds === null ? $file->getSize() : $seconds * A_SECOND;
        }
    }
}

ksort($files);
arsort($files);

$held = array_fill(1, $of, 0);
$mine = [];

foreach ($files as $path => $size) {
    $lightest = array_search(min($held), $held, true);
    $held[$lightest] += $size;

    if ($lightest === $part) {
        $mine[] = $path;
    }
}

sort($mine);
echo implode("\n", $mine), "\n";
