<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Why the platform itself stopped a request
|--------------------------------------------------------------------------
|
| One sentence for each kind of refusal, whatever page asked. A page that knows more says it in words
| of its own.
*/

return [
    'invalid' => 'The information you sent is not valid.',
    'signed_out' => 'Please sign in.',
    'forbidden' => 'You do not have permission to do this.',
    'not_found' => 'That does not exist.',
    'not_completed' => 'The request could not be completed.',
    'too_large' => 'What you sent is larger than this server accepts.',
    'too_many' => 'That is too many requests in a short time. Wait a moment and try again.',
    'unavailable' => 'The service is not available at the moment. Try again shortly.',
    'our_fault' => 'Something went wrong on our side.',
    'too_many_columns' => 'That length of time divided this finely comes to more than :limit columns. Choose longer periods.',
    'too_many_columns_by' => ':days days shown :grain come to :columns columns. Try it :other.',
    'grain' => ['day' => 'by day', 'week' => 'by week', 'month' => 'by month'],
    'query' => 'This question cannot be answered with what was sent for the :attribute field.',
];
