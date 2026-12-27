<?php

declare(strict_types=1);

/** One line for every address of `marketing`. */
return [
    'companies.experiments.index' => 'What a company tried in its advertising, what runs first, narrowed by `state`.',
    'companies.experiments.store' => ['says' => 'Write down an experiment before it begins: the question, in `expected` what would show it, in `changed` what is done, and in `control` who is left out. `chance` alone can end in a randomised result. Nothing is changed at a platform.', 'answers' => [201 => 'Envelope']],
    'companies.experiments.show' => 'One experiment: its plan, its two groups, in `measured` the rates out of a hundred people with the span 95 of a hundred such differences lie in, what it is called in `result`, and in `decision` what followed on the board as far as the reader may know of it.',
    'companies.experiments.update' => ['says' => 'Change the plan while it is a draft. `lock_version` is that of the experiment as it was read.', 'refuses' => [409]],
    'companies.experiments.begin' => ['says' => 'It has begun at the platform. From now on the plan stands. Where somebody is left out, `control_how` has to say how it was decided who.', 'refuses' => [409]],
    'companies.experiments.end' => ['says' => 'It is over. `last_day` is the last day it ran.', 'refuses' => [409]],
    'companies.experiments.read' => ['says' => 'What was counted: people and results of `shown` and, where there is one, of `left_out`, and in `limits` what it does not show. Whether the result is `randomised` or `observed` follows from how people were left out and cannot be chosen.', 'refuses' => [409]],
    'companies.experiments.board' => ['says' => 'Ask the board what follows from it. Asked again, it is the same question. The outcome and the lesson are kept with that decision.', 'refuses' => [409]],
    'companies.creative_themes.index' => 'The creatives of a company with the theme a person gave each, by `search`, or with `without` those that have none, and in `themes` the words used so far.',
    'companies.creative_themes.update' => ['says' => 'Give up to a hundred `creatives` of one `source` a `theme`, or without a word none again. The platform is not told.', 'refuses' => [404]],
];
