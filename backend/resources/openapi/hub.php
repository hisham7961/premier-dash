<?php

declare(strict_types=1);

return [
    'center.hub_health.show' => 'How messages and events are worked off in the whole installation: how long the oldest that is due waits, and how many were set aside.',
    'companies.events.index' => 'What happened at the sources of a company, the newest first, with who heard of it and what came of that. Chosen by type, severity, source, days and by how a turn ended. Whoever may not read what an event rests on learns that it happened (`is_withheld`) and not what it says.',
    'companies.events.show' => 'One event with its trace: the message or the reading it came by, the fact it tells of, each who heard of it with what came of that, and every time it was played again.',
    'companies.events.foresee' => 'What would happen, were these events played again, for each event and each who hears. Nothing happens. What had its effect is not repeated.',
    'companies.events.again' => ['says' => 'Play events again to those who hear of them, or to one, with the reason and a password. Each effect is there once: whoever had an event, and something came of it, does not get it again.', 'answers' => [202 => 'Envelope'], 'refuses' => [404]],
    'companies.event_replays.index' => 'The last fifty times events were played again: by whom, why, and what came of it.',
    'companies.event_follows.index' => 'What each kind of event sets off in this company (guardians, the brief, AI employees), from which severity on, and what is usual.',
    'companies.event_follows.update' => 'Choose what a kind of event sets off and from which severity on. With `follows` null it is as usual again.',
    'companies.messages.index' => 'What providers told by themselves, the newest first, and what became of each. What a message held is not kept and not shown.',
    'companies.messages.again' => ['says' => 'Work off a message once more that was set aside, and say why.', 'answers' => [202 => 'Envelope']],
    'companies.hooks.index' => 'The sources that can tell by themselves, each with its address for messages where it has one: whether it is open, when the last message came, and what was turned away there in the last seven days with the reason.',
    'companies.hooks.store' => ['says' => 'Make the address at which a source leaves its messages, with a password. The answer holds the address, and the secret where it is made here, once and never again. A person enters both at the provider; nothing is registered there from here.', 'answers' => [201 => 'Envelope'], 'refuses' => [409, 422]],
    'companies.hooks.secret' => ['says' => 'Change the secret by which messages are signed, with a password. The one before holds on for two days for messages under way, unless `is_known_to_others`, then it ends at once.', 'refuses' => [409, 422]],
    'companies.hooks.state' => ['says' => 'Pause an address, open it again or close it for good. Whoever knocks at one that is not open is told what an address that does not exist would tell.', 'refuses' => [409, 422]],
];
