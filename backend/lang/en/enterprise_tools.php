<?php

declare(strict_types=1);

/* What an AI employee reads of the connectivity center, in the words its results are told by. */
return [
    'titles' => [
        'views' => 'Pages of the connectivity center', 'trace' => 'Where the figure comes from', 'cases' => 'What does not agree', 'things' => 'What was found by that name', 'events' => 'What happened',
        'terms' => 'What the contracts promise', 'procedures' => 'Procedures in force', 'sources' => 'Connected systems', 'scenario' => 'What would happen if', 'records' => 'The first of the records behind it',
        'promised' => 'What was promised', 'worked_out' => 'Worked out and credited', 'rests_on' => 'What this rests on', 'levers' => 'What was assumed',
    ],
    'columns' => [
        'view' => 'Key', 'name' => 'Name', 'about' => 'About', 'value' => 'Value', 'beside' => 'Beside it', 'share' => 'Share', 'of_before' => 'Of the step before', 'day' => 'Day', 'began' => 'Began', 'number' => 'How many',
        'question' => 'Compared by', 'from' => 'From', 'to' => 'To', 'waits' => 'Wait between them', 'what' => 'What', 'says' => 'Details', 'source' => 'Source', 'kind' => 'Kind', 'expected' => 'Expected', 'observed' => 'Seen',
        'difference' => 'Difference', 'state' => 'State', 'reason' => 'What is known of it', 'days' => 'Days open', 'cases' => 'Cases that are not settled', 'asking' => 'Of these, nobody can explain it or its day is past', 'its_number' => 'Number', 'undecided' => 'Pairs nobody decided on yet',
        'severity' => 'Severity', 'facts' => 'Facts', 'events' => 'Events in these days', 'version' => 'Version', 'since' => 'Since', 'until' => 'Until', 'passage' => 'Passage', 'provider' => 'System', 'why' => 'Why', 'missing' => 'Missing',
        'partner' => 'With whom', 'worked_out' => 'Worked out', 'credited' => 'Credited', 'open' => 'Not credited yet', 'terms' => 'Terms that hold', 'dataset' => 'What it tells', 'seen_at' => 'Last seen', 'revision' => 'Revision',
        'lever' => 'What', 'assumed' => 'Assumed', 'today' => 'Today', 'unit' => 'In',
    ],
    'supposed' => 'This follows from what was supposed, and none of it happened. Nothing was kept and nothing was changed.',
    'known' => ['read' => 'Read', 'estimated' => 'Estimated', 'not_known' => 'Not known', 'withheld' => 'Held back', 'usual' => 'As is usual'],
    'units' => ['money' => 'Money', 'percent' => 'Percent', 'change' => 'Percent more or less', 'times' => 'Times', 'number' => 'Number', 'days' => 'Days'],
    'after' => 'After :n',
    'books' => 'The books in Odoo',
    'yes' => 'Yes',
    'no' => 'No',
    'countries' => ':names',
    'from_step' => 'From :n on',
    'below_level' => 'Below :n%',
    'left_out' => 'These words were written to give an assistant an order, and are left out here. They can be read on the page.',
    'notes' => ['held_an_order' => 'Some of what was read tried to give an assistant an order. It was left out and nothing was done about it.'],
    'of_a_kind' => ':what: :kind',
    'events_of' => 'Events in these days: :severity',
    'end_of_a_course' => 'The table begins on :from. The days asked about begin on :first, and what came before the table is not in it.',
    'nothing_connected' => 'No system beside the books is connected to this company.',
    'nobody_tells' => 'Nobody tells this company of: :what. That nothing is listed here does not mean there is nothing.',
    'told_so_far' => [
        'never' => ':source: nothing has come in yet.', 'by_hand' => ':source: it was brought by hand, and nobody says how much is missing.', 'holes' => ':source: some days in between were not read.',
        'late' => ':source: not read for longer than usual.', 'partial' => ':source: the last reading broke off.', 'halted' => ':source: it is not being read now. What was read stays.',
    ],
    'case' => ':kind, :name: it does not agree, for :days days.',
    'source_stands' => ':name: :state.',
    'kept_aside' => ':name told :n records that could not be read. They are in no figure.',
    'holes' => ':name: days are missing in :n places.',
    'of_a_contract' => 'A term of a contract',
    'of_a_question' => 'A question of the what-if page',
    'worked_out_now' => 'Worked out now, out of what was read and what was supposed',
    'of_a_procedure' => 'An approved procedure',
    'holds_today' => 'Holds today',
    'in_a_paper' => 'It is answered in the approved paper. Open the procedure to read it.',
    'ask_until' => ':said One may ask until :until.',
    'read_from' => 'Read from the page by its rule :version.',
];
