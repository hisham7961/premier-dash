<?php

declare(strict_types=1);

/* What is said about a company's tax beside its own settings. */
return [
    'reports_stay' => 'Tax reports are turned off here. They are still offered, because tax is on record and has to be read somewhere.',
    'stays' => 'What is on record about this company’s tax stays in the statements and in the cash forecast, whatever is chosen here. It leaves only when it is paid, or when a document records that it was reversed, cancelled or settled another way.',
    'nothing_on_record' => 'No tax is on record for this company.',

    // A change that waits for somebody else.
    'waits' => 'Nothing has changed yet. It takes effect once somebody else who may approve changes to tax settings agrees to it.',
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That request was not found.',
    'problems' => [
        'a_change_is_already_waiting' => 'A change of this is already waiting for approval. It has to be decided or taken back first.',
        'changed_since_it_was_asked' => 'What it would replace has changed since this was asked for. Refuse it and ask again.',
    ],
];
