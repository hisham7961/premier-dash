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
    'Feature/Legal/LegalEntityIsolation' => 250,
    'Feature/Workforce/OneWay/NothingWaitsForEver' => 176,
    'Feature/Strategy/Isolation/EveryAddressOfTheCenter' => 171,
    'Feature/Strategy/Isolation/NothingOfTheCenterElsewhere' => 141,
    'Feature/Workforce/OneWay/TheWholeWay' => 134,
    'Feature/Strategy/Isolation/TheDoorOfEveryAddress' => 128,
    'Feature/Legal/EntityRestore' => 121,
    'Feature/Workforce/Office/AnyOfficeInAnyOrder' => 117,
    'Feature/Ai/EvaluationCorpus' => 111,
    'Feature/Strategy/Isolation/WhatWaitsInTheQueue' => 104,
    'Feature/Legal/FilingSubmission' => 103,
    'Feature/Enterprise/Connect/EveryConnectorKeepsTheContract' => 102,
    'Feature/Enterprise/Reconcile/ManyAtOnce' => 100,
    'Feature/Workforce/Academy/AnEmployeeIsTried' => 91,
    'Feature/Workforce/Plans/Projects' => 88,
    'Feature/Workforce/Academy/EveryRoleIsReadyForItsWork' => 86,
    'Feature/Workforce/Isolation/TheDoorOfEveryOffice' => 84,
    'Feature/Access/PageAccess' => 80,
    'Feature/Strategy/Chances/WhatIsFound' => 80,
    'Feature/Workforce/Skills/EverySkillInEveryOffice' => 80,
    'Feature/Legal/FilingAnswers' => 78,
    'Feature/Strategy/Chances/YesToAPaper' => 78,
    'Feature/Enterprise/Marketing/OneCompanyApartFromTheOther' => 74,
    'Feature/Intelligence/Audit/BooksSweep' => 70,
    'Feature/Legal/FilingRegister' => 67,
    'Feature/Legal/TaxInCashFlow' => 67,
    'Feature/Access/TaxDoors' => 66,
    'Feature/Workforce/Isolation/EveryAddressOfAnOffice' => 66,
    'Feature/Workforce/Academy/EveryExerciseIsWorked' => 63,
    'Feature/Access/RightOfOneCompanyOnEveryPage' => 62,
    'Feature/Workforce/OneWay/ChangedWhileItWaits' => 62,
    'Feature/Enterprise/Files/ALargeFile' => 58,
    'Feature/Strategy/Officer/WorkAfterAChange' => 58,
    'Feature/Workforce/Isolation/NoOtherPageTellsOfAnOffice' => 58,
    'Feature/Workforce/Isolation/WhatIsKeptAndRepeated' => 58,
    'Feature/Workforce/Isolation/NothingOfOneOfficeInAnother' => 57,
    'Feature/Workforce/Plans/WhichResultWasDecided' => 54,
    'Feature/Reporting/Export' => 53,
    'Feature/Enterprise/Metrics/EveryNewFigureGoesThroughEveryDoor' => 50,
    'Feature/Workforce/OneWay/SeveralAtOnce' => 49,
    'Feature/Strategy/Center/WorkThatWaited' => 48,
    'Feature/Odoo/ThreeReleasesAtOnce' => 46,
    'Feature/Workforce/OlderPages' => 46,
    'Feature/Workforce/Work/WordsOfAModel' => 46,
    'Feature/Intelligence/Audit/EveryCheckIsolation' => 44,
    'Feature/Legal/DataRoomCopies' => 44,
    'Feature/Workforce/Isolation/WhatAFormOfAnOfficeMayName' => 42,
    'Feature/Workforce/Plans/AnotherVersion' => 41,
    'Feature/Enterprise/Runs/AReadingKeepsItsPlaceAndItsTurn' => 40,
    'Feature/Enterprise/Views/EveryViewKeepsTheContract' => 40,
    'Feature/Strategy/Isolation/WhatTheAssistantReadsOfACompany' => 40,
    'Feature/Workforce/OneWay/GoesOnWithWhoeverIsThere' => 40,
    'Feature/Legal/TaxLateness' => 38,
    'Feature/Strategy/Board/ADecisionLives' => 38,
    'Feature/Strategy/Guard/TheMarketIsWatched' => 38,
    'Feature/Workforce/Isolation/ThePermissionOfEveryAddress' => 38,
    'Feature/Workforce/Work/TakenAwayInTheMiddle' => 38,
    'Feature/Strategy/Profile/WhatTheProfileChanges' => 37,
    'Feature/Workforce/Judging/InstructionCases' => 36,
    'Feature/Consolidation/ConsolidationInside' => 35,
    'Feature/Legal/FilingPreparers' => 35,
    'Feature/Legal/TaxLedgerLifecycle' => 35,
    'Feature/Enterprise/Isolation/TheDoorOfEveryCompany' => 34,
    'Feature/Enterprise/Trust/WhatStandsInTheWayOfAFigure' => 34,
    'Feature/Legal/BooksAuditApi' => 34,
    'Feature/Legal/ClosingPackage' => 34,
    'Feature/Legal/TaxBalances' => 34,
    'Feature/Research/RenderedPage' => 34,
    'Feature/Workforce/Studio/FromANameToWork' => 34,
    'Feature/Legal/ClosingSignOff' => 33,
    'Feature/Legal/ContractDrafting' => 32,
    'Feature/Legal/KeptCashFlow' => 32,
    'Feature/Strategy/Guard/GuardiansLook' => 32,
    'Feature/Strategy/Look/WordsThatLeave' => 32,
    'Feature/Workforce/Isolation/WhateverTheWordsSay' => 32,
    'Feature/Workforce/OneWay/TakenAwayOnTheWay' => 32,
    'Feature/Workforce/Rhythm/ProjectsThatBeginByThemselves' => 32,
    'Feature/Money/SqlConversionEquivalence' => 31,
    'Feature/Strategy/Presence/WhatWasNotRead' => 30,
    'Feature/Workforce/Office/LayoutRules' => 30,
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
