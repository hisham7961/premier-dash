<?php

declare(strict_types=1);

/** Facts, duties and evidence of a company brought in from a file. */
return [
    'not_saved' => 'Nothing was taken in. Some of this needs another look.',
    'not_found' => 'That company was not found.',

    /*
     * What the columns of a file are called. A heading is read in either language, however its vowel
     * signs, its capitals and its spaces were typed.
     */
    'columns' => [
        'facts' => [
            'fact' => 'Kind of record',
            'effective_from' => 'True since',
            'effective_to' => 'True until',
            'source_note' => 'Source',
            'paper' => 'Document number',
            'company' => 'Company',
        ],
        'evidence' => [
            'duty' => 'Duty',
            'due' => 'Due on',
            'proof' => 'Kind of evidence',
            'reference' => 'Reference',
            'shows' => 'What it shows',
            'occurred_on' => 'Date on it',
            'valid_until' => 'Valid until',
            'description' => 'What it says',
            'paper' => 'Document number',
            'company' => 'Company',
        ],
        'duties' => [
            'duty' => 'Duty',
            'duty_ar' => 'Duty in Arabic',
            'basis' => 'What it rests on',
            'place' => 'Place',
            'subject' => 'Subject',
            'period' => 'Period',
            'due' => 'Due on',
            'paper' => 'Document number',
            'company' => 'Company',
        ],
    ],

    'proofs' => [
        'filing_receipt' => 'Filing receipt',
        'document' => 'Document',
        'transaction' => 'Transaction',
        'attestation' => 'Statement by a person',
        'external_reference' => 'External reference',
    ],

    'shows' => [
        'fulfilment' => 'Met',
        'failure' => 'Not met',
    ],

    'titles' => [
        'facts' => 'File of company records, taken in on :on',
        'evidence' => 'File of evidence, taken in on :on',
        'duties' => 'List of duties, taken in on :on',
    ],

    'problems' => [
        'missing' => 'This is needed.',
        'unknown' => 'Nothing you can open matches this.',
        'not_a_table' => 'This could not be read as a table. Save it as csv or xlsx and choose it again.',
        'letters_cannot_be_read' => 'The letters in this file cannot be read. Save it as xlsx, or as csv in UTF-8, and choose it again.',
        'too_large' => 'This file is larger than 5 MB. Split it into smaller ones.',
        'too_many' => 'This file has more than 500 rows. Split it into smaller ones.',
        'nothing_in_it' => 'There are no rows in this file.',
        'no_such_column' => 'The file has no column for this. Its first line has to name its columns.',
        'no_such_heading' => 'No column goes by this name. Say which one it is, or leave it out.',
        'twice' => 'This column is in the file twice. Keep one of them.',
        'no_heading' => 'There is something in this column and no name above it. Say which one it is, or leave it out.',
        'no_such_kind' => 'No kind of record goes by this name.',
        'not_of_this_kind' => 'A record of this kind has nothing by this name. Leave it empty in this row.',
        'too_long' => 'This is longer than what is kept here.',
        'not_a_date' => 'Write the date as 2026-01-31.',
        'not_a_number_of_a_paper' => 'Write the number the document has here, such as 12.',
        'not_a_country_code' => 'Write the country as its two letters, such as KW.',
        'not_a_currency_code' => 'Write the currency as its three letters, such as KWD.',
        'not_an_amount' => 'Write the amount as 1234.50.',
        'not_yes_or_no' => 'Write yes or no.',
        'not_on_the_list' => 'Write one of the names this column takes.',
        'could_be_two_shares' => 'This could mean two shares. A cell shown as a percentage keeps 40% as 0.4. Write it as text with its sign, such as 40% or 0.4%.',
        'not_this_company' => 'This row names a company that is not this one. The rows of each company are taken in on its own page.',
        'names_people_or_accounts' => 'Records of this kind name people or accounts. Only somebody who may see them takes them in from a file.',
        'on_record_from_another_day' => 'This is already on record from another day, so this row would be there twice. If the day was written down wrong, correct it on the company\'s page.',
        'none_due_that_day' => 'There is a duty by this name, and none that is due on this day.',
        'more_than_one' => 'More than one duty goes by this name. Give the day it is due, or its number.',
        'has_no_file_any_more' => 'The file of this document is no longer kept, so nothing can rest on it.',
        'no_rule_by_this_name' => 'No approved rule in this place goes by this name, so it has no periods. Write the name the rule has, or leave the period empty to keep it as a duty of the company\'s own.',
        'no_such_place' => 'No place on record goes by this name. Write it as it is under “Countries & places”.',
        'several_places' => 'More than one place goes by this name. Write its code.',
        'some_rows_cannot_be_taken_in' => 'Some rows cannot be taken in, and a file is taken in whole or not at all. Put them right in the file and choose it again.',
        'nothing_new_in_it' => 'Every row in this file is already on record.',
        'not_the_file_you_looked_at' => 'This is not the file that was looked at. Look at it first.',
        'look_at_it_first' => 'Look at what is in the file first.',
    ],
];
