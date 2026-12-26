<?php

declare(strict_types=1);

return [
    'center.reading_stops.update' => 'Stop reading a provider, or with none named everything, for every company, with a password. Nothing is asked from then on; what was read stays. With `until` it ends by itself.',
    'center.reading_stops.destroy' => 'Let reading of a provider, or of everything, go on for every company, with a password. The stops of single companies stand as they are.',
    'companies.streams.index' => 'What a source can tell, one entry for each dataset its connector reads: whether it is read, how often, what may be chosen, and how far it came (`coverage` with its state, the reason, the first and last moment that was read whole, the holes between them and how long ago that is). `why_not` says why nothing is read at all now. `may` holds what the reader may do.',
    'companies.streams.update' => 'Choose whether a dataset of a source is read, how often and from which day on. The first time it is turned on its history is read beside what is new. Turned off, what was read stays.',
    'companies.streams.ask' => ['says' => 'Read by hand: what is new now (`incremental`), chosen days (`backfill`), chosen days and which of them are gone (`reconcile`), or all there is (`full`). The answer is the reading, which waits for its turn. Asked for twice it is the same one.', 'answers' => [202 => 'Envelope']],
    'companies.streams.replay' => ['says' => 'Read what came before once more with the connector as it is now, with a password. The provider is not asked, and a second time over changes nothing.', 'answers' => [202 => 'Envelope']],
    'companies.runs.index' => 'The readings of a company, the newest first, with what came of each: how many rows were new, changed, the same, gone or laid aside, and why one is not whole.',
    'companies.runs.show' => 'One reading with what came of it.',
    'companies.runs.stop' => 'Halt a reading where it is. The page on its way is not taken in, and only a person lets it go on.',
    'companies.runs.go_on' => ['says' => 'Let a halted reading go on where it was.', 'refuses' => [422]],
    'companies.refused_rows.index' => 'Rows that could not be taken in, each with its reason, how often it came and since when. What it held is not kept and not shown.',
    'companies.refused_rows.play' => ['says' => 'Ask the provider for such rows once more by their numbers, up to a hundred of one source and one dataset. Those that come in are settled.', 'answers' => [202 => 'Envelope']],
    'companies.refused_rows.give_up' => 'Say that a row need not come in, and why. It stays to be read.',
    'companies.reading_stops.index' => 'What is stopped for a company: `data` holds its own stops, `before` the last that ended, `everywhere` those that hold for every company.',
    'companies.reading_stops.store' => ['says' => 'Stop reading one account, one provider or everything of a company, with the reason. Stopped already, its reason and end are the new ones, with 200.', 'answers' => [200 => 'Envelope', 201 => 'Envelope']],
    'companies.reading_stops.end' => 'Let reading go on that was stopped, and why. What was halted goes on by itself where it was.',
    'companies.accounts.health' => 'How an account does: unknown, healthy, degraded, failing or halted, what that is concluded from, and the one next step. Only a reading that came to its end makes it healthy.',
];
