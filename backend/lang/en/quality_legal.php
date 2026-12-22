<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The legal records on the data quality page
|--------------------------------------------------------------------------
|
| A gap is worded as something nobody has recorded or decided, never as a breach.
|
*/

return [
    'nobody_on_record' => 'None of the companies in view is on record in the Legal Center, so there is nothing to look at.',

    'legal_evidence_coverage' => [
        'clean' => 'Every duty whose day has passed has accepted evidence that it was met.',
        'no_duty' => 'No duty is on record for :company. That does not show that it owes nothing.',
        'undecided' => '{1} Nobody could tell whether one duty of :company is met.|[2,*] Nobody could tell whether :count duties of :company are met.',
        'unproved' => [
            'title' => '{1} :company: one duty is past its day, and nothing on file shows it was met|[2,*] :company: :count duties are past their day, and nothing on file shows they were met',
            'detail' => '{1} That alone does not confirm a breach. Until evidence is accepted, the duty counts as not shown to be met.|[2,*] That alone does not confirm a breach. Until evidence is accepted, each of them counts as not shown to be met.',
        ],
    ],

    'legal_source_coverage' => [
        'clean' => 'Every place these companies are in has approved rules, and no change in an official text waits for a decision.',
        'no_place' => 'Nobody has recorded where :company is present, so it cannot be told which rules it needs.',
        'without_rules' => [
            'title' => '{1} :company: one place it is in has no approved rules|[2,*] :company: :count places it is in have no approved rules',
            'detail' => 'No approved rules: :names. What the company owes there is unknown, and it is left out of every share of duties met.',
        ],
        'changes' => [
            'title' => '{1} One change in an official text waits for a decision|[2,*] :count changes in official texts wait for a decision',
            'detail' => 'Nobody entitled to has decided what this means for these companies. No figure takes a change in before that.',
        ],
    ],

    'legal_readiness' => [
        'clean' => 'Every detail the records have to hold is there, and nothing holds the last close back.',
        'details' => [
            'title' => '{1} :company: one detail is missing from its record|[2,*] :company: :count details are missing from its record',
            'detail' => 'Not recorded: :names.',
        ],
        'details_some' => [
            'title' => ':company: :count details are missing from its record',
            'detail' => 'Not recorded, among others: :names.',
        ],
        'closing' => [
            'title' => '{1} :company: one thing holds its last close back|[2,*] :company: :count things hold its last close back',
            'detail' => 'The approval, the working papers and the ledger checks of the last period that ended. An auditor asks for all three.',
        ],
        'closing_not_known' => 'Nobody could tell whether the last period of :company is ready: no close was opened, or some of it could not be read.',
    ],
];
