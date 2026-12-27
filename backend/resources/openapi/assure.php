<?php

declare(strict_types=1);

/* What is improved and what it is worth, and money that seems to be missing. */
$moved = [404, 409, 422];

return [
    'companies.improvements.choices' => 'Causes, areas, the figures the reader may judge by, who may lead or carry out, and the other open improvements of the company.',
    'companies.improvements.show' => ['says' => 'One improvement: its stage, the five words for its worth (`estimated`, `approved`, `carried_out`, `measured`, `verified`) that are never added, what each rests on, what it hangs on, what overlaps it, every step, and in `may` what this reader may do now. An amount without a cost says that its cost is not known.', 'refuses' => [404]],
    'companies.improvements.store' => ['says' => 'Say what could be better. The same `cause` for the same `about` is the improvement that is there already, whoever saw it: it is answered with that one, and `area` is added to it.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409, 422]],
    'companies.improvements.look' => ['says' => 'Ask somebody to look into it, by a task on the board of tasks.', 'refuses' => $moved],
    'companies.improvements.found' => ['says' => 'Write down what was found out.', 'refuses' => $moved],
    'companies.improvements.links' => ['says' => 'Hang it on a record that exists. Missing money, a `case` or a `leak`, hangs on one improvement at a time.', 'refuses' => $moved],
    'companies.improvements.recommend' => ['says' => 'Recommend one of up to six options, with what it is thought to be worth.', 'refuses' => $moved],
    'companies.improvements.ask' => ['says' => 'Send it for approval, or bring it to the decision board (`where` is `approvals` or `board`). Whoever asks does not say yes.', 'refuses' => $moved],
    'companies.improvements.ask_no_more' => ['says' => 'Take the request back.', 'refuses' => $moved],
    'companies.improvements.hand' => ['says' => 'Hand it to who leads it (`as` is `leads`) or who carries it out outside (`does`).', 'refuses' => $moved],
    'companies.improvements.carried_out' => ['says' => 'Say that it was carried out outside, on which day, what it is expected to bring now, and when to look at it. Nothing is carried out by the platform.', 'refuses' => $moved],
    'companies.improvements.overlap' => ['says' => 'Say how much of it is in an earlier one (`shared` with a percent), that the two are `apart`, or that they are `one`. The shared part counts once.', 'refuses' => $moved],
    'companies.improvements.drop' => ['says' => 'End it without doing it, with why. It stays to be read and counts nowhere.', 'refuses' => $moved],
    'companies.improvements.judged_by' => ['says' => 'Choose the figure it is judged by, and over which days. The days before are read at once.', 'refuses' => $moved],
    'companies.improvements.measure' => ['says' => 'Read what came of it (`by` is `platform`), or say it with what it rests on and what else happened in those days (`person`).', 'refuses' => $moved],
    'companies.improvements.verify' => ['says' => 'Confirm what it really came to, which may be a loss. Not by whoever led it, carried it out or wrote the result. Asks for the password again.', 'refuses' => [403, 404, 409, 422]],
    'companies.improvements.lesson' => ['says' => 'Write what was learned, once the result is verified.', 'refuses' => $moved],
    'companies.improvements.lesson.read' => ['says' => 'Say yes or no to a lesson somebody else wrote. A yes ends the improvement.', 'refuses' => [403, 404, 409, 422]],
    'companies.leaks.show' => ['says' => 'Money that seems to be missing: what was expected and why, what is there, what makes it right, and who follows it. `reason` is `suspected` where nothing explains it, which proves nothing.', 'refuses' => [404]],
    'companies.leaks.look' => ['says' => 'Look for missing money again, behind the scenes.', 'answers' => [202 => 'Envelope']],
    'companies.leaks.follow' => ['says' => 'Follow a `leak`, or a `case` of the money, until it is back. It answers with the one improvement that follows it.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 404, 409, 422]],
    'companies.leaks.accept' => ['says' => 'Ask to let go of it, with why. A second person decides, whatever the amount.', 'refuses' => $moved],
];
