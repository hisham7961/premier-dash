<?php

declare(strict_types=1);

/** Several companies beside one another, and what a company asks capital for. */
return [
    'not_saved' => 'Nothing was saved.',
    'did_not_answer' => 'This could not be worked out just now. The other companies are not affected.',
    'not_said' => 'Nothing is known about this for this company.',
    'never_read' => 'The books of this company were never read, so nothing is known of these days.',
    'read_until' => 'The books of this company were read up to :day, and these days go on after it.',
    'nothing_is_added' => 'Each company stands by itself and in its own currency. Nothing is added over companies.',
    'not_statutory' => 'This is a view for management. It is no consolidated statement and replaces none.',

    'left_out' => [
        'strategy_is_off' => ':company is not in this view because the strategic center is turned off for it.',
        'part_of_the_books' => ':company is not in this view because you hold only some of its books.',
    ],

    'problems' => [
        'unknown_evidence' => 'One of these sources is not among those you can see in this company.',
        'changed_meanwhile' => 'Somebody changed this since you opened it. Load it again and look at what is new.',
        'is_over' => 'This is over and is not written any more. Take it back to a draft first.',
        'nothing_changes' => 'It is written like this already.',
        'say_what_it_takes' => 'Say how much it takes, with a plan by months or with an amount and where it is from.',
        'not_from_here' => 'It cannot go there from where it stands now. Load it again.',
        'say_why' => 'Say why in one sentence.',
        'two_options' => 'Choose two different options.',
        'depends_the_other_way' => 'It is written that the other one waits for this one. Take that back first.',
        'range_the_wrong_way' => 'The lowest amount may not be above the likely one, nor the likely one above the highest.',
        'days_not_over' => 'These days are not over yet for every one of the companies. Choose days that are.',
        'unknown_option' => 'One of these options is not among those you can see in these companies.',
        'unknown_company' => 'One of these companies is not in this view.',
        'name_two_companies' => 'Name at least two companies.',
        'dealing_with_itself' => 'A dealing is between two different companies.',
        'written_already' => 'This was written before, and it is not in this view.',
        'holds_as_it_is' => 'This holds as it is and is not written over. Take it back a step first.',
        'nothing_to_propose' => 'There is no option to propose here.',
        'law_stands_in_the_way' => 'The law between two of these companies stands in the way of this. Look at what it says first.',
        'law_has_to_be_read' => 'Somebody who may read the legal part of each of these companies has to take this step.',
        'law_is_not_settled' => 'What the law says between these companies is not settled. Say why it should go on all the same.',
    ],

    'figures' => [
        'ledger_revenue' => 'Revenue in the books', 'net_profit' => 'Net profit', 'cash' => 'Cash and bank', 'receivables' => 'Owed by customers', 'payables' => 'Owed to suppliers', 'net_margin' => 'Net margin',
    ],

    'reports' => [
        'formal' => 'A consolidation by the accounting standard: dealings between the companies are taken out and the shares of other owners are shown apart.',
        'management' => 'Books of several companies laid together for management. It is no consolidation by the accounting standard.',
        'none' => 'There is no finished report of a group that holds only companies of this view. Without one nothing is added up.',
        'only_these' => 'Only finished reports of a group say what companies come to together, and each says which companies it holds.',
    ],

    'ground' => [
        'no_profile' => 'No profile of this company is approved, so nothing is known of its markets and activities.',
        'partly_withheld' => 'A part of the profile of this company is not shown to you, so more may stand there.',
        'same_market' => 'These companies sell in the same country.',
        'one_is_there' => 'One of these companies is in a country another one plans to enter.',
        'both_would_open' => 'These companies plan to enter the same country, each by itself.',
        'same_activity' => 'These companies do the same kind of business.',
        'same_supply' => 'These companies buy from the same supplier.',
        'same_rival' => 'These companies have the same competitor.',
        'supplies_one_rivals_other' => 'One party supplies one of these companies and competes with another.',
        'not_confirmed' => [
            'same_supply' => 'These companies seem to buy from the same supplier. Not every one of them has confirmed it.',
            'same_rival' => 'These companies seem to have the same competitor. Not every one of them has confirmed it.',
            'supplies_one_rivals_other' => 'One party seems to supply one of these companies and to compete with another. Not all of this is confirmed.',
        ],
    ],

    'capital' => [
        'nobody_said' => 'Nobody has said how much this takes.',
        'stated' => 'Stated by a person and not worked out from a plan. How it is known: :basis. Where it is from: :source',
        'basis' => ['verified' => 'checked against a paper', 'quoted' => 'offered in writing', 'observed' => 'seen in public', 'assumed' => 'assumed'],
        'no_worst_case' => 'The plan does not say what happens if it goes worse.',
        'no_country' => 'No country is named, so the law was not looked at.',
        'no_plan' => 'There is no plan by months, only an amount.',
        'takes_nothing' => 'It takes no capital, so there is nothing to measure against.',
        'unknown_because' => 'Not known: :why',
        'moves_nothing' => 'This is a proposal with its reasons. It moves, reserves and pays nothing.',
        'not_from_books' => 'These amounts are what plans and people say it takes. They are no figures of the books.',
        'asked_for' => 'Capital asked for',
        'options_asked' => 'Options asked for',
        'several_currencies' => 'The options are in several currencies, so they are not added here.',
        'counted_once' => 'Some of these are one investment written down more than once. It is counted once, and not at all where it already went ahead.',
        'one_with_two_amounts' => 'One investment is written down more than once with different amounts, so there is no sum here.',
        'not_all_together' => 'Some of these do not go together or are one or the other, so there is no sum here.',
        'nothing_in_its_way' => 'Nothing stands in its way. No sum was named, so whether there is enough for it is not told.',
        'beside_what_went_ahead' => [
            'counted_with' => 'It is the same investment as an option that already went ahead, so nothing more is taken for it.',
            'not_beside' => 'It cannot stand beside an option that already went ahead.',
        ],
        'may_be' => [
            'one_investment' => 'These two may be one investment written down twice: same country, same kind of business.',
            'undoes' => 'One of these starts what the other one stops, in the same country.',
        ],
        'option_states' => ['draft' => 'Draft', 'asked' => 'Asked for', 'withdrawn' => 'Taken back', 'went_ahead' => 'Went ahead', 'turned_down' => 'Turned down'],
        'states' => [
            'fits' => 'It fits into what is there.',
            'too_much' => 'It takes more than is left at this place.',
            'need_not_known' => 'What it takes is not known, so nothing of the sum is counted for it.',
            'waits_for' => 'It waits for another option that does not fit or is not here.',
            'waits_in_a_circle' => 'It and others wait for each other, so none of them can begin.',
            'not_beside' => 'It cannot stand beside an option that comes before it.',
            'counted_with' => 'It is the same investment as an option before it and is counted there.',
            'blocked' => 'The law stands in the way.',
        ],
        'ties' => [
            'depends_on' => 'The first waits for the second.', 'conflicts' => 'Each stands in the way of the other.', 'same_investment' => 'Both are one investment.',
            'instead_of' => 'It is one or the other.', 'helps' => 'The first makes the second easier.',
        ],
        'score' => [
            'name' => 'Capital options beside one another',
            'parts' => ['worth' => 'What it is worth', 'worst_case' => 'If it goes worse', 'payback' => 'How soon it is paid back', 'certainty' => 'How sure the amounts are', 'law' => 'What the law allows'],
            'how' => [
                'worth' => 'Net present value over what the plan takes. Half as much again is 100, half of it lost is 0.',
                'worst_case' => 'Net present value of the worse case over what the plan takes. Nothing lost is 100, everything lost is 0.',
                'payback' => 'Within a year is 100, after five years 0.',
                'certainty' => 'How the amounts are known: checked 100, offered 75, seen in public 50, assumed 0.',
                'law' => 'Nothing in the way 100, looked into in part 50, not allowed 0.',
            ],
        ],
    ],

    'scenario' => [
        'beside' => 'Each company is shown by itself. What would come of a choice in one company is never added to another.',
        'no_such_case' => 'The plan of this option does not say how this case would go.',
        'not_both' => 'There is no sum here, because these two do not go together: “:title” and “:other”.',
        'left_out' => [
            'went_ahead' => '“:title” already went ahead. What was paid for it may be out of the cash already.',
            'turned_down' => '“:title” was turned down.',
            'withdrawn' => '“:title” was taken back.',
            'no_plan' => '“:title” has only an amount and no plan by months.',
            'not_this_case' => 'The plan of “:title” does not say how the chosen case would go.',
            'counted_with' => '“:title” is the same investment as “:other” and is counted there.',
            'is_there_already' => '“:title” is the same investment as “:other”, which already went ahead.',
        ],
    ],

    'collaboration' => ['signs_nothing' => 'This is a record of what these companies think of doing together. It signs nothing and tells nobody outside.'],

    'records' => ['states' => [
        'kept' => 'Kept', 'draft' => 'Draft', 'proposed' => 'Proposed', 'idea' => 'Idea', 'under_review' => 'Under review', 'agreed' => 'Agreed', 'running' => 'Running', 'ended' => 'Ended', 'set_aside' => 'Set aside',
    ]],

    'tower' => [
        'capital' => 'Capital asked for',
        'nothing_asked' => 'No option for capital is asked for.',
        'asked' => 'Options that wait for a decision: :count.',
        'asked_and_not_known' => 'Options that wait for a decision: :count. For :unknown of them it is not known what they take.',
    ],
    'waits' => ['option' => 'Decide on the capital asked for: :title'],
    'brief' => ['title' => 'Capital', 'asked' => 'Capital was asked for: :title', 'went_ahead' => 'Went ahead: :title', 'turned_down' => 'Turned down: :title'],

    'file' => [
        'title' => 'Companies beside one another',
        'known' => 'What else is known of each',
        'columns' => ['company' => 'Company', 'what' => 'Figure', 'from' => 'From', 'to' => 'To', 'value' => 'Value', 'currency' => 'Currency', 'said' => 'Note'],
    ],
];
