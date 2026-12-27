<?php

declare(strict_types=1);

/** One line for every address of `whatif`. */
return [
    'views.whatif.index' => 'The questions somebody can try over what the companies in view know (`models`, each with whether this reader may open it and why not) and the scenarios that were kept of them (`scenarios`, the newest first, at most a hundred).',
    'views.whatif.models.show' => ['says' => 'One question before anything is tried: its levers with their unit and bounds, and what the facts of the days `start` to `end` say each of them is now, with the day, or why it is not known. `of` chooses what it is about (`by`, `article`, `process`). `ground` names these figures.', 'refuses' => [403, 404, 422]],
    'views.whatif.models.run' => ['says' => 'Try it: `whole` and `parts` move levers, `careful` and `hopeful` set the two other cases where the usual ones do not fit, `bounds` hold the least and most of a part. Nothing is kept and nothing real is changed. A value outside its bounds is refused with the bounds and never moved.', 'refuses' => [403, 404, 422]],
    'views.whatif.scenarios.store' => ['says' => 'Keep it as it was tried: what is sent, and `ground` as the run told it. Where the figures have moved since, it answers 409 and nothing is kept. `follows` names the one it goes on from.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409, 422]],
    'views.whatif.scenarios.compare' => ['says' => 'Two to four kept ones of the same question beside each other, by their middle case (`ids`).', 'refuses' => [403, 404, 422]],
    'views.whatif.scenarios.show' => ['says' => 'One kept scenario: its three cases, what was assumed and by whom, what it rests on, and in `came` what its days brought once they are over.', 'refuses' => [404]],
    'views.whatif.scenarios.again' => ['says' => 'Work it out again from what was kept and say whether the same comes out, to the digit. It changes nothing.', 'refuses' => [404]],
    'views.whatif.scenarios.board' => ['says' => 'Lay it before the board as a proposal of the company `company`. One is open at a time for each scenario, and the board is shown the scenario itself.', 'refuses' => [403, 404, 409, 422]],
    'views.whatif.scenarios.destroy' => ['says' => 'Take away one of your own that no decision names as its evidence.', 'answers' => [204 => 'None'], 'refuses' => [403, 404, 409]],
];
