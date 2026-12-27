<?php

declare(strict_types=1);

/* One matter of the alerts, with everybody who saw it. */
$moved = [403, 404, 422];

return [
    'companies.tower.alerts.show' => ['says' => 'One matter, whoever saw it: `told` has what each engine says of it, with its state and what it was read from. `rank` is the score that says how soon it matters, with its weights and what is not known. `may` says what may be done with it here, and `closed_where` where it ends otherwise. `alert` is the key of one of them, with a hyphen before its number.', 'refuses' => [404]],
    'companies.tower.alerts.take' => ['says' => 'Look after it.', 'refuses' => $moved],
    'companies.tower.alerts.put_off' => ['says' => 'Put it off until a day, with why, at most 90 days ahead. What is critical stays in sight, and what gets worse comes back at once.', 'refuses' => $moved],
    'companies.tower.alerts.wake' => ['says' => 'Bring back what was put off.', 'refuses' => $moved],
    'companies.tower.alerts.close' => ['says' => 'Close it with a verdict and why. Only where the center itself keeps it: what is kept elsewhere ends there.', 'refuses' => $moved],
    'companies.tower.requests.show' => ['says' => 'One request of the center, for whoever made it or may decide it and does not work in the legal center. It reads as it does there, and `waiting` has the line that stands on a page as long as nobody answered.', 'refuses' => [403, 404]],
    'companies.tower.requests.approve' => ['says' => 'Approve it, against the digest that was shown. The same gate as in the legal center: nobody decides on their own request, and what changed since is refused.', 'refuses' => $moved],
    'companies.tower.requests.reject' => ['says' => 'Refuse it, with why, against the digest that was shown.', 'refuses' => $moved],
    'companies.tower.requests.withdraw' => ['says' => 'Take it back before anybody decided.', 'refuses' => $moved],
];
