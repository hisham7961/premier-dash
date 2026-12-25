<?php

declare(strict_types=1);

// How long conversations with the assistant are kept, and a question that has to wait for the one before it.
return [
    'not_saved' => 'That was not done.',

    'problems' => [
        'too_short' => 'Conversations are kept for at least 30 days after the last word.',
        'too_long' => 'The longest period is 3,650 days. To keep conversations for good, choose no end.',
        'nothing_changes' => 'That is how long they are kept already.',
        'draft_under_way' => 'The draft of this offer is being written. Open the offer again in a moment to find it.',
        'still_answering' => 'Your question before this one is still being answered. This one was not asked. Ask it when the answer is there.',
    ],
];
