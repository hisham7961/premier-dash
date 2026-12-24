<?php

declare(strict_types=1);

/*
 * Asking a model to draft the rules of a place from its official texts.
 */
return [
    'not_saved' => 'Nothing was asked.',

    /** What a version says of itself where a run opened it. */
    'begun_by_a_model' => 'Begun with drafts a model wrote from the official texts. None of them has been checked.',

    'state' => [
        'waiting' => 'Waiting its turn',
        'running' => 'Reading',
        'done' => 'Finished',
        'stopped' => 'Stopped',
    ],

    'why' => [
        'at_the_limit' => 'The spending limit of the assistant was reached. What had been written until then is below.',
        'no_model' => 'No model was allowed to be asked any more.',
        'no_answer' => 'The model stopped answering. What had been written until then is below.',
        'unreadable' => 'The model answered twice with something that could not be read as rules.',
        'cut_off' => 'The work was cut off. What had been written until then is below.',
        'not_allowed_any_more' => 'Whoever asked may no longer ask for this, so no text was read.',
    ],

    'left_out' => [
        'not_in_the_text' => 'The passage given for it is not in the text',
        'on_record' => 'The subject already has a rule of that name',
        'not_a_rule' => 'It is not a rule this platform can put to anybody',
    ],

    'problems' => [
        'no_model_to_ask' => 'No model can be asked at the moment. A rule can be written by hand.',
        'no_spending_limit' => 'No spending limit of the assistant applies to you. A model is only asked under one. A rule can be written by hand.',
        'no_text_to_read' => 'There is no accepted official text of this place to read. Add one first.',
        'not_a_text_to_read' => 'One of the texts chosen is not an accepted official text of this place.',
        'already_asked' => 'This subject is being read already. Its drafts appear here when it is finished.',
    ],
];
