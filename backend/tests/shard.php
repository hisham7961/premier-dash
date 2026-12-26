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
    'Feature/Legal/LegalEntityIsolation' => 883,
    'Feature/Workforce/OneWay/NothingWaitsForEver' => 290,
    'Feature/Workforce/OneWay/TheWholeWay' => 160,
    'Feature/Strategy/Isolation/TheDoorOfEveryAddress' => 139,
    'Feature/Workforce/Office/AnyOfficeInAnyOrder' => 138,
    'Feature/Legal/FilingSubmission' => 137,
    'Feature/Strategy/Isolation/NothingOfTheCenterElsewhere' => 122,
    'Feature/Strategy/Isolation/EveryAddressOfTheCenter' => 121,
    'Feature/Strategy/Isolation/WhatWaitsInTheQueue' => 121,
    'Feature/Ai/EvaluationCorpus' => 107,
    'Feature/Legal/FilingAnswers' => 106,
    'Feature/Strategy/Chances/WhatIsFound' => 100,
    'Feature/Workforce/Isolation/TheDoorOfEveryOffice' => 98,
    'Feature/Workforce/Academy/AnEmployeeIsTried' => 95,
    'Feature/Legal/TaxInCashFlow' => 90,
    'Feature/Workforce/Plans/Projects' => 89,
    'Feature/Access/PageAccess' => 81,
    'Feature/Workforce/Academy/EveryRoleIsReadyForItsWork' => 79,
    'Feature/Workforce/OneWay/ChangedWhileItWaits' => 78,
    'Feature/Workforce/Isolation/EveryAddressOfAnOffice' => 75,
    'Feature/Legal/EntityRestore' => 74,
    'Feature/Workforce/Isolation/WhatIsKeptAndRepeated' => 71,
    'Feature/Strategy/Officer/WorkAfterAChange' => 70,
    'Feature/Intelligence/Audit/BooksSweep' => 69,
    'Feature/Strategy/Chances/YesToAPaper' => 67,
    'Feature/Workforce/Isolation/NothingOfOneOfficeInAnother' => 65,
    'Feature/Workforce/Skills/EverySkillInEveryOffice' => 65,
    'Feature/Workforce/Plans/WhichResultWasDecided' => 64,
    'Feature/Reporting/Export' => 62,
    'Feature/Workforce/Academy/EveryExerciseIsWorked' => 59,
    'Feature/Workforce/OlderPages' => 57,
    'Feature/Workforce/OneWay/GoesOnWithWhoeverIsThere' => 57,
    'Feature/Workforce/OneWay/SeveralAtOnce' => 57,
    'Feature/Access/RightOfOneCompanyOnEveryPage' => 55,
    'Feature/Workforce/Isolation/NoOtherPageTellsOfAnOffice' => 55,
    'Feature/Legal/ClosingSignOff' => 49,
    'Feature/Legal/ContractDrafting' => 49,
    'Feature/Legal/FilingRegister' => 49,
    'Feature/Workforce/Plans/AnotherVersion' => 49,
    'Feature/Access/TaxDoors' => 46,
    'Feature/Odoo/ThreeReleasesAtOnce' => 46,
    'Feature/Strategy/Board/ADecisionLives' => 45,
    'Feature/Workforce/Isolation/ThePermissionOfEveryAddress' => 45,
    'Feature/Workforce/Studio/FromANameToWork' => 45,
    'Feature/Strategy/Center/WorkThatWaited' => 38,
    'Feature/Strategy/Profile/WhatTheProfileChanges' => 37,
    'Feature/Strategy/Isolation/WhatTheAssistantReadsOfACompany' => 26,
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
