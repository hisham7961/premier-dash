<?php

declare(strict_types=1);

/** One line for every address of `plan`. */
return [
    'companies.budgets.index' => 'The budgets of this company that have versions, the newest version of each with the one that holds. `meta.by_hand` are those of the page of budgets that have none yet, and `meta.not_yours` counts the ones whose figure this reader may not see.',
    'companies.budgets.choices' => 'What a budget can be set on. The figures this reader may see, each with when it counts an amount, whether tax is in it and the `scopes` it knows. Asked with `measure` and `scope` (and `dimension` for a department or a line of business) it has their `members` too, as the last year told of them.',
    'companies.budgets.show' => 'One version with its amounts, beside each what holds for that period and which version says so, and all versions of the same budget.',
    'companies.budgets.store' => ['says' => 'Write a draft: the figure (`measure`), what it is for (`scope`, `member`, or `dimension` with `members`), the length of its periods, the first day of its year and the `total` spread `even` or as `last_year`, or `amounts` `by_hand`. Of a budget that has a version already it is the next one. Nothing is measured against it before a second person approved it.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409]],
    'companies.budgets.update' => ['says' => 'Write a draft anew. `lock_version` is the one it was read with.', 'refuses' => [403, 409]],
    'companies.budgets.destroy' => ['says' => 'Throw a draft away. What was asked for or approved stays.', 'refuses' => [403, 409, 422]],
    'companies.budgets.outlooks.index' => ['says' => 'Where an approved budget is going, in `blocks` as the views of the center have them: the whole of it beside what happened, what is bound and what is free, period by period with what is worked out ahead and its range, what the difference is made of, and the outlooks that were kept. `open` are the periods a person may still write by hand.', 'refuses' => [403]],
    'companies.budgets.outlooks.store' => ['says' => 'Keep where it is going, with its day. `amounts` are written by hand for periods that are not over. The approved budget stays as it is.', 'answers' => [201 => 'Envelope'], 'refuses' => [403]],
    'companies.budgets.ask' => ['says' => 'Ask for the approval of a draft. From then on it does not change, and nobody who wrote any of it can approve it.', 'refuses' => [403, 409]],
];
