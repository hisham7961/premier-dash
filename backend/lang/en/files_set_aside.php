<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Files a malware scan found something in
|--------------------------------------------------------------------------
|
| Read by whoever runs the platform, who decides about each one and may reach none of the businesses.
|
*/

return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'There is no such file here.',

    'place' => [
        'conversation' => 'Attached to a question to the assistant',
        'legal_document' => 'Filed with the papers of a legal entity',
        'closing' => 'Attached to the closing of a period',
        'source' => 'Uploaded as the text of an official source',
        'taken_away' => 'Taken away from its place by whoever brought it',
    ],

    'standing' => [
        'undecided' => 'Waiting for a decision',
        'kept' => 'Kept shut',
        'destroyed' => 'Destroyed',
    ],

    'scanner' => [
        'off' => 'No scanner is connected',
        'connected' => 'A scanner is connected',
        'answering' => 'The scanner is answering',
        'silent' => 'The scanner is not answering',
    ],

    'scanner_means' => [
        'off' => 'No uploaded file is looked at for malware. Each one says so on its own page and can be opened like any file sent to you. The operating instructions say how to connect a scanner.',
        'connected' => 'Every uploaded file is looked at before anybody can open it. This scanner does not say how it is.',
        'answering' => 'Every uploaded file is looked at before anybody can open it.',
        'silent' => 'New files are held, and nobody can open them until the scanner has looked at them. It is asked again every few minutes.',
    ],

    'definitions_are_old' => 'What the scanner knows is more than a week old, so it misses anything newer. Check that the server can fetch its definitions.',

    'problems' => [
        'not_set_aside' => 'Nothing was found in this file, so there is nothing to decide about.',
        'already_gone' => 'This file is gone already.',
        'already_kept' => 'It was already decided to keep this file shut.',
        'under_a_hold' => 'This file belongs to a document under a legal hold, so it cannot be destroyed until somebody lifts the hold.',
    ],
];
