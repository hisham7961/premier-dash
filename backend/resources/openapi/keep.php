<?php

declare(strict_types=1);

/** One line for every address of `keep`. */
return [
    'companies.continuity.things.index' => 'What a company hangs on with its `state` (`proposed` is a question of the center and counts nowhere), the share that goes through each, how long the company can be without it, what hangs on it and where it is weak, and in `ties` what needs what and what could take over. A share is held back where the reader may not see the figure behind it.',
    'companies.continuity.things.store' => ['says' => 'Add something the company hangs on. It counts at once. A `share` a person says is told as their estimate.', 'answers' => [201 => 'Envelope'], 'refuses' => [409, 422]],
    'companies.continuity.things.update' => ['says' => 'Say how much a thing matters, how long the company can be without it, or its share where no source tells it. What is not sent stays.', 'refuses' => [404, 409, 422]],
    'companies.continuity.things.risk' => ['says' => 'Open a risk in the register of the company over this thing, with what hangs on it in words. Once for each thing.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.continuity.look' => 'Look again at the sources, the figures of the last months and the services that are watched. What is new is a question, and `found` counts them.',
    'companies.continuity.decide' => ['says' => 'Say yes or no to `things` and `ties`, each with the `lock_version` that was read. What was dropped is not asked about again.', 'refuses' => [404, 409, 422]],
    'companies.continuity.ties.store' => ['says' => 'Say that `thing` needs `on`, or that `on` could do its work (`how` is `needs` or `instead`), and how ready that is.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.continuity.choices' => 'Who can answer for a plan, and which papers of the company it can rest on.',
    'companies.continuity.plans.index' => 'The plans of a company for the day something is gone, each with the version in force, its aims, and when it was last tried. An aim that is null is not agreed.',
    'companies.continuity.plans.show' => ['says' => 'One plan with every version and every trial.', 'refuses' => [404]],
    'companies.continuity.plans.store' => ['says' => 'Write a plan for a thing the company hangs on. It is a draft.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.continuity.plans.draft' => ['says' => 'Write another version. What is in force stays as it is.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.continuity.plans.change' => ['says' => 'Change the draft, with the `lock_version` that was read.', 'refuses' => [404, 409, 422]],
    'companies.continuity.plans.ask' => ['says' => 'Ask that the draft holds from a day on. Somebody who wrote none of it decides, and it ends the version before.', 'refuses' => [404, 409, 422]],
    'companies.continuity.plans.hand' => ['says' => 'Hand a plan to somebody else, who sees how the company works.', 'refuses' => [404, 422]],
    'companies.continuity.plans.end' => ['says' => 'End a plan, with why. Its versions and trials stay to be read.', 'refuses' => [404, 409, 422]],
    'companies.continuity.plans.exercised' => ['says' => 'Write down that a plan was tried: what was played, what was found, and how it did. It counts for the version that held on that day. What is talked through at a table takes no time.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.continuity.exercises.decide' => ['says' => 'What the owner of the plan decides on a trial, once.', 'refuses' => [404, 409, 422]],
    'companies.procedures.choices' => 'Who can answer for a procedure, which papers it can be, which processes a source tells of with their steps, and which rights the reader may ask of others.',
    'companies.procedures.show' => ['says' => 'One procedure with every version, which one `holds` on `on_day` (today where none is asked for), and how often it was followed. One the reader may not read is not found.', 'refuses' => [404, 422]],
    'companies.procedures.store' => ['says' => 'Write a procedure, a policy, a rule, a lesson or a guide, as a text or as a paper of the company. It is a draft and rules nothing.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.procedures.draft' => ['says' => 'Write another version. What is in force stays as it is.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.procedures.change' => ['says' => 'Change the draft, with the `lock_version` that was read.', 'refuses' => [404, 409, 422]],
    'companies.procedures.about' => ['says' => 'Say who answers for it, which right its readers need, which process it is about, and how long words of replaced versions are kept. It holds for every version at once.', 'refuses' => [404, 409, 422]],
    'companies.procedures.ask' => ['says' => 'Ask that the draft holds from a day on. Somebody who wrote none of it decides, and it ends the version before.', 'refuses' => [404, 409, 422]],
    'companies.procedures.end' => ['says' => 'Give the version in force its last day. After it nothing is ruled, and it is still found for a case of its time.', 'refuses' => [404, 409, 422]],
];
