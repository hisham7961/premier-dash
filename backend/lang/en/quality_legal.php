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

    'own_books' => [
        'clean' => 'In the books kept here, nothing is known to be missing and every month agrees with its papers.',
        'closed' => 'How complete the books :company keeps here are is shown to those who may read them.',
        'short' => [
            'title' => '{1} :company: one month of its books is not complete|[2,*] :company: :count months of its books are not complete',
            'detail' => '{1} In one month something is on record as missing, or nothing is on record at all. No result of it is final.|[2,*] In :count months something is on record as missing, or nothing is on record at all. No result of them is final.',
        ],
        'unverified' => [
            'title' => '{1} :company: one month of its books is not verified|[2,*] :company: :count months of its books are not verified',
            'detail' => '{1} No paper or person has shown yet that this month is all there.|[2,*] No paper or person has shown yet that these :count months are all there.',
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

    // Two amounts of one tax for the same days. Neither is ever said to be the right one.
    'tax_agreement' => [
        'clean' => 'For every period that was compared, the tax in the books, the tax by the approved rules and the tax on the register agree, but for what rounding makes. At most :most periods of each tax were looked at: the one that ended last, and those of about the year before it with something on record.',
        'remediation' => 'Open the comparison and look at the documents and the rule behind each amount. Then correct the entry in Odoo, have the rule reviewed against the text it cites, or record an amended return. Nothing is changed from this page.',
        'title' => '{1} :company: the amounts of :tax in :place do not agree for one period|[2,*] :company: the amounts of :tax in :place do not agree for :count periods',
        'apart' => [
            'sales' => [
                'rules' => ':when: the books recorded :first of tax on sales, and the approved rules work out to :second.',
            ],
            'withheld' => [
                'rules' => ':when: the suppliers\' documents show :first held back, and the approved rules work out to :second.',
            ],
            'returned' => [
                'rules' => ':when: the return that was handed in says :first, and the approved rules work out to :second.',
                'books' => ':when: the return that was handed in says :first, and the books come to :second.',
            ],
            'assessed' => [
                'rules' => ':when: the authority set the tax at :first, and the approved rules work out to :second.',
                'books' => ':when: the authority set the tax at :first, and the books come to :second.',
            ],
            'entered' => [
                'rules' => ':when: the entry in the books is for :first, and the approved rules work out to :second.',
                'returned' => ':when: the entry in the books is for :first, and the return that was handed in says :second.',
                'assessed' => ':when: the entry in the books is for :first, and the authority set the tax at :second.',
            ],
        ],
        'gap' => 'The two are :apart apart, and either can be the wrong one.',
        'more' => '{1} One more difference was found.|[2,*] :count more differences were found.',
        'not_compared' => ':company, :tax in :place, :when. :because',
        'no_tax' => 'No approved rule charges :company a tax and none is on record for it, so there is nothing to compare. That does not show that it owes nothing.',
        'without' => ':company: :because',
        'turned_off' => 'The pages that show the taxes of the companies in view are turned off, so nothing was compared.',
        'some_turned_off' => '{1} For one company in view a page of the tax figures is turned off, so the taxes on that page were not compared.|[2,*] For :count companies in view a page of the tax figures is turned off, so the taxes on that page were not compared.',
        'withheld' => '{1} The taxes of one company in view were left out, because your permissions on tax were given for other companies.|[2,*] The taxes of :count companies in view were left out, because your permissions on tax were given for others.',
        'too_many' => '{1} One tax of these companies was not compared, because there were more than are worked out at once. Choose one company to see it.|[2,*] :count taxes of these companies were not compared, because there were more than are worked out at once. Choose one company to see them.',
        'because' => [
            'not_on_record' => 'The books keep no amount of this tax, and no return, assessment or entry of it is on record for these days, so there is nothing to compare.',
            'no_rate' => 'No approved rule states a rate of this tax for these days, so nothing was compared with the rules.',
            'held_back_on_paying' => 'The suppliers\' documents show nothing held back, as they do where it is held back on paying, and nothing else is on record for these days.',
            'in_two_currencies' => 'One amount is in :first and the other in :second, so the two were not compared.',
            'falls_abroad' => '{1} One document of these days falls under the tax of another country where the company is registered. The figures of its own country take it in as well, so they were not compared with what is on record.|[2,*] :count documents of these days fall under the tax of another country where the company is registered. The figures of its own country take them in as well, so they were not compared with what is on record.',
        ],
    ],
];
