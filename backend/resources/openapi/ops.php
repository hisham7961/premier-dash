<?php

declare(strict_types=1);

/** One line for every address of `treasury`. */
return [
    'companies.operations.agreements' => 'What a company agreed on how its work goes: each process the reader may see with its steps, the version in force, the one that waits for an answer and those before; the targets with their exceptions; the measures a target can be set on and who can answer for one. `closed` is how many processes are not open to the reader.',
    'companies.operations.hypotheses' => 'What somebody thinks is behind something, narrowed by `process`: with what speaks for and against it, how it is tried and what that showed. One that `held_up` did so on the day it was tried and is not called the cause.',
    'companies.operations.processes.propose' => ['says' => 'Propose how a process is meant to go and how long its steps may take. Of a process known from records only `is`, `agreed`, `teams`, `optional` and `fixed` can be said, because its steps are those the records show. It counts once a second person approved it.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409]],
    'companies.operations.processes.end' => ['says' => 'A version is over, whether it was in force or still waited. A request that waited is taken back with it.', 'refuses' => [404, 409]],
    'companies.operations.targets.propose' => ['says' => 'Propose what a process should come to, with who answers for it. What it was over the 90 days before is written beside it from the records and cannot be sent. It counts once a second person approved it.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409]],
    'companies.operations.targets.end' => ['says' => 'A target is over. It stays in the list with who ended it.', 'refuses' => [404, 409]],
    'companies.operations.targets.except' => ['says' => 'Days on which a target is not asked, and `why`. What was measured stays as it is.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409]],
    'companies.operations.exceptions.end' => ['says' => 'An exception is over, and the target is asked again.', 'refuses' => [404, 409]],
    'companies.operations.hypotheses.say' => ['says' => 'Write down what may be behind something and how it can be tried.', 'answers' => [201 => 'Envelope'], 'refuses' => [404]],
    'companies.operations.hypotheses.evidence' => ['says' => 'Something that speaks `for` or `against` it. `lock_version` is that of the hypothesis as it was read.', 'refuses' => [404, 409]],
    'companies.operations.hypotheses.result' => ['says' => 'What trying it showed: `held_up` or `refuted`, with the `result` and the day.', 'refuses' => [404, 409]],
    'companies.operations.hypotheses.drop' => ['says' => 'Nobody follows it any more. It stays in the list.', 'refuses' => [404, 409]],
];
