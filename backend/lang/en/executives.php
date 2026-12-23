<?php

declare(strict_types=1);

/** A review the executives go through together, as it is read. */
return [
    'conversation' => 'Review by the executives, :day',

    'step' => [
        'evidence' => 'Can the records be relied on',
        'duties' => 'What is owed',
        'taxes' => 'Tax',
        'liquidity' => 'Cash',
        'profitability' => 'Profit',
        'risks' => 'Risk',
        'actions' => 'What happens next',
    ],

    'state' => [
        'queued' => 'Waiting to start',
        'running' => 'At work',
        'finished' => 'Finished',
        'incomplete' => 'Finished, with a step missing',
        'failed' => 'Did not finish',
        'refused' => 'Was not allowed to run',
    ],
    'step_state' => [
        'waiting' => 'Not reached yet',
        'running' => 'At work',
        'done' => 'Done',
        'refused' => 'Was not allowed',
        'failed' => 'Broke',
    ],
    'cause' => ['schedule' => 'The monthly review', 'asked' => 'Somebody asked for it'],

    'conclusion' => [
        'unknown' => 'It cannot be said yet',
        'action_needed' => 'There is something to do',
        'nothing_found' => 'Nothing open was found',
    ],
    'conclusion_about' => [
        'unknown' => 'Something the review rests on could not be found out. What was found open is listed all the same.',
        'action_needed' => 'Everything the review reads was there. What is open is listed below.',
        'nothing_found' => 'Everything the review reads was there, and nothing in it is open. This is not a statement that the entity complies.',
    ],
    'conclusion_withheld' => 'The conclusion rests on a step that cannot be shown to you.',

    'why' => [
        'whoever_allowed_it_is_gone' => 'Whoever it ran for no longer has an account here.',
        'entity_out_of_their_reach' => 'Whoever it ran for no longer has access to this entity.',
        'not_permitted_any_more' => 'Whoever it ran for does not have the permission this step needs.',
        'step_broke' => 'The step broke off. Its error is in the server log.',
        'was_cut_off' => 'The review was cut off before it was through.',
    ],

    'engine' => [
        'quality_center' => 'Data quality checks',
        'obligations' => 'Register of duties',
        'tax_position' => 'Tax position',
        'books' => 'Books in Odoo',
        'tax_rules' => 'Approved tax rules',
        'tax_balances' => 'Tax balances',
        'cash_flow' => 'Cash flow statement',
        'finance_baseline' => 'Finance figures',
        'penalty_exposure' => 'Risk register',
        'work_and_approvals' => 'Task list and approvals',
    ],
    'basis' => [
        'measured' => 'On record',
        'estimated' => 'Worked out',
        'mixed' => 'Partly on record, partly worked out',
        'unknown' => 'Not known',
    ],

    'figure' => [
        'tax_collected' => 'Tax charged on sales',
        'tax_paid' => 'Tax paid on purchases',
        'tax_net' => 'Tax posted, net',
        'tax_estimated' => 'Tax on sales by the approved rules',
        'estimate_difference' => 'Difference between the rules and the books',
        'tax_owed' => 'Still to pay',
        'opening_cash' => 'Cash today',
        'tax_out_filed' => 'Tax going out, on returns handed in',
        'tax_out_worked_out' => 'Tax going out, worked out and not in the balance',
        'minimum_cash' => 'Lowest cash',
        'closing_cash' => 'Cash at the end',
        'closing_cash_with_assumptions' => 'Cash at the end, with recurring costs and plans',
        'revenue' => 'Revenue',
        'cost_of_sales' => 'Cost of sales',
        'gross_profit' => 'Gross profit',
        'gross_margin_percent' => 'Gross margin',
        'operating_expenses' => 'Operating expenses',
        'net_profit' => 'Net profit before tax',
        'tax_on_profit' => 'Tax on the profit',
        'profit_after_tax' => 'Profit after that tax',
        'penalty_potential' => 'What penalties could come to',
        'penalty_imposed' => 'Penalties imposed',
    ],

    // Said to a reader who is not who the review ran for.
    'figure_not_theirs' => 'Whoever this ran for may not see this figure, so the review does not hold it.',

    // A sentence for each thing a step found.
    'finding' => [
        'books_not_theirs' => '{1} The books of one company of this entity were not read: whoever this ran for has no access to it.|[2,*] The books of :count companies of this entity were not read: whoever this ran for has no access to them.',
        'no_books' => 'No set of books is confirmed as belonging to this entity, so no figure could be read.',
        'books_not_checked' => 'The books were not checked: that needs the permission to see the state of the data.',
        'check_failed' => 'A check of the books failed: :what',
        'check_could_not_run' => ':what',
        'books_passed' => '{1} The one check of the books that bears on this passed.|[2,*] All :count checks of the books that bear on this passed.',
        'papers_missing' => '{1} One paper the file should hold is missing.|[2,*] :count papers the file should hold are missing.',
        'papers_not_known' => '{1} For one paper nobody can say yet whether it is needed.|[2,*] For :count papers nobody can say yet whether they are needed.',
        'duty_overdue' => ':what for :period in :place was due on :on',
        'duty_due' => ':what for :period in :place is due on :on',
        'duty_not_decided' => 'Nobody can say yet whether :what applies in :place',
        'no_place_on_record' => 'No country is on record for this entity, so no law can be looked up.',
        'no_law_on_file' => 'No approved law is on file for :place',
        'registration_lapsed' => 'The registration ran out: :what, :place',
        'not_registered' => ':what applies in :place and no registration for it is on record',
        'rules_conflict' => 'Two approved versions of a rate for :tax claim the same dates, so neither is used.',
        'tax_differs' => ':tax by the approved rules and what the books posted are not the same',
        'tax_owed' => ':tax in :place for :from to :to is still to pay, by :on',
        'tax_overdue' => ':tax in :place for :from to :to was to be paid by :on and is not recorded as paid',
        'tax_not_known' => 'How much :tax in :place is owed for :from to :to is not known',
        'cash_short' => 'Cash runs short in the days from :on',
        'cash_short_with_assumptions' => 'Cash holds on what is on paper, and runs short in the days from :on once recurring costs and plans are counted',
        'cash_holds' => 'Cash holds over the whole of these days',
        'tax_not_in_cash' => 'Not every tax is in this cash: for one at least, this review does not know what it comes to, the day it falls due or whether it was paid.',
        'loss' => 'The books show a loss for these months',
        'risk_open' => 'A risk is open on the register, rated :severity',
        'risks_not_read' => '{1} One suggested risk has not been read by anybody.|[2,*] :count suggested risks have not been read by anybody.',
        'nothing_opened' => 'No task was opened and nothing was put up for approval: whoever this ran for may not manage duties.',
        'work_opened' => '{1} One task was opened.|[2,*] :count tasks were opened.',
        'work_not_opened' => 'A task could not be opened: :problem',
        'approval_asked' => '{1} One act outside was put up for approval. Nothing has been done.|[2,*] :count acts outside were put up for approval. Nothing has been done.',
        'approval_waiting' => '{1} One request for approval from before is still waiting.|[2,*] :count requests for approval from before are still waiting.',
        'approval_decided' => '{1} One act was decided on before and nothing about it has changed.|[2,*] :count acts were decided on before and nothing about them has changed.',
        'not_asked' => ':act could not be put up for approval: :problem',
        'more_to_ask' => '{1} One more act is wanted. The next review asks about it.|[2,*] :count more acts are wanted. The next review asks about them.',
    ],
    'on_no_day' => 'a day no rule states',
    'days_from' => 'In the days from :on',

    // How much was found open, beside whatever the review concluded.
    'open' => [
        'papers_missing' => 'Papers missing',
        'duty_overdue' => 'Duties late',
        'duty_due' => 'Duties falling due',
        'registration_lapsed' => 'Registrations that ran out',
        'not_registered' => 'Registrations missing',
        'tax_differs' => 'Taxes that differ from the books',
        'tax_owed' => 'Taxes to pay',
        'tax_overdue' => 'Taxes late',
        'cash_short' => 'Times cash runs short',
        'cash_short_with_assumptions' => 'Times cash runs short with recurring costs',
        'risk_open' => 'Risks open',
        'risks_not_read' => 'Suggested risks nobody has read',
        'work_not_opened' => 'Tasks that could not be opened',
        'not_asked' => 'Acts that could not be put up for approval',
        'more_to_ask' => 'Acts still to be asked about',
    ],

    // Why it cannot be said.
    'because' => [
        'check' => 'A check of the books failed: :what',
        'check_not_made' => ':what',
        'figure' => 'A figure could not be had: :figure',
        'books_not_read' => 'Not all the books of this entity were read.',
        'books_not_checked' => 'The books were not checked.',
        'no_books' => 'No set of books is confirmed as belonging to this entity.',
        'duties_not_decided' => '{1} One duty could not be decided.|[2,*] :count duties could not be decided.',
        'duties_nothing_recorded' => '{1} Nothing is recorded about one duty of an earlier period.|[2,*] Nothing is recorded about :count duties of earlier periods.',
        'no_place_on_record' => 'No country is on record for this entity.',
        'no_law_on_file' => 'No approved law is on file for :place.',
        'rules_conflict' => 'Two approved versions of a rate claim the same dates.',
        'tax_not_in_cash' => 'Not every tax is counted in the cash.',
        'step_not_done' => 'A step is missing: :step',
    ],

    'made' => [
        'task' => 'Task',
        'approval' => 'Request for approval',
        'gone' => 'Not here any more, or not yours to open',
    ],

    // Whether a specialist put a step into words.
    'words' => [
        'not_asked' => 'Nobody was asked to put this into words.',
        'said' => 'In the words of the specialist',
        'yours_only' => 'The specialist put this into words for whoever asked for the review. Those words are theirs, and the figures here are the same.',
        'not_permitted' => 'Whoever this ran for may not use the assistant, so there are only the figures.',
        'not_one_book' => 'A specialist is asked only where there is exactly one set of books, so that no answer adds figures from several.',
        'failed' => 'The specialist could not answer, and the figures stand without it. :why',
    ],

    // What each specialist is asked. No figure is in the question.
    'ask' => [
        'evidence' => 'How complete is the data this company\'s figures rest on, and what is missing or failed a check?',
        'duties' => 'What does this entity owe under the rules in force: what is late, what falls due in the next :days days, and what could not be decided?',
        'taxes' => 'What tax do the books record from :from to :to, and what does it consist of?',
        'liquidity' => 'Will there be enough cash over the next :days days, and when is it lowest?',
        'profitability' => 'What did the company earn from :from to :to, and what moved it?',
        'risks' => 'Which legal risks are open for this entity, and what could each lead to?',
    ],
];
