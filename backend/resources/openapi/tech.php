<?php

declare(strict_types=1);

/** One line for every address of `tech`. */
return [
    'companies.project_plans.index' => 'The plans that projects are measured against: what waits first, then what holds with how far it is, then what no longer does. `meta` has the projects and steps one can be about, and in `may_propose` whether the reader may.',
    'companies.project_plans.show' => 'One plan, item by item: each step apart, with true for shown, false for shown not to be and null for not told, and whether a step only follows from the order of days.',
    'companies.project_plans.propose' => ['says' => 'Propose a plan of a `project` with `items`: each has a `code`, a `title`, a `weight`, the step it `needs` to be done, and in `shown_by` what would show it. It holds as the next version once somebody else has approved it.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409]],
    'companies.project_plans.end' => ['says' => 'End a plan that holds. From then on the project has no progress, only activity.', 'refuses' => [403, 409]],
    'companies.project_plans.seen' => ['says' => 'Say that an item was seen at work where it is used, and `how`. It is signed with the name of whoever says it and goes with the item into the next version.', 'refuses' => [403, 409]],
    'companies.cost_rules.index' => 'Whose a cost is, and by what shared ones are divided: what waits, what holds, what held. `meta` has the labels, services and measures that were told in the last ninety days.',
    'companies.cost_rules.propose' => ['says' => 'Propose that a `label` or `service` belongs to a `project` (`kind` label), or by what costs without a project are divided (`driver` with `divided_by`). It holds from `from_day` on once somebody else has approved it. Nothing is changed at a provider.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409]],
    'companies.cost_rules.end' => ['says' => 'End one that holds. Costs of later days name nobody again.', 'refuses' => [403, 409]],
];
