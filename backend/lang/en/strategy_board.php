<?php

declare(strict_types=1);

return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'This is not there.',
    'no_such_request' => 'This request is not there.',
    'no_such_version' => 'There is no such version.',
    'model' => 'Options of a decision',
    'leave_it' => 'Leave things as they are',
    'failed' => 'This part could not be asked: :part. Nothing is concluded from its silence.',
    'criteria' => ['money' => 'Money', 'cash' => 'Cash', 'law' => 'Law', 'goals' => 'Goals', 'ability' => 'Ability to carry it out', 'reaction' => 'Reaction of the market', 'risk' => 'Risks'],
    'kinds' => [
        'market_entry' => 'Entering a market', 'pricing' => 'Prices', 'investment' => 'Investment', 'new_offer' => 'New product or service', 'market_shift' => 'Change in the market',
        'discontinue' => 'Giving something up', 'supplier_change' => 'Change of supplier', 'other' => 'Other question',
    ],
    'states' => [
        'open' => 'Open', 'draft' => 'Being written', 'under_review' => 'Before the board', 'awaiting_approval' => 'Waits for approval', 'approved' => 'Approved', 'rejected' => 'Refused', 'deferred' => 'Put off',
        'in_progress' => 'Being carried out', 'closed' => 'Closed', 'reopened' => 'Opened again', 'outcome_measured' => 'Outcome measured',
    ],
    'session' => ['asked' => 'Called', 'sitting' => 'Being held', 'heard' => 'Heard', 'failed' => 'Could not be held'],
    'because' => ['person' => 'Somebody called it', 'opportunity' => 'An opportunity came with its options', 'alert' => 'Something critical came up'],
    'levers' => ['selling_price' => 'Selling price', 'discount' => 'Discount', 'sales_volume' => 'Sales volume', 'purchase_cost' => 'Purchase cost', 'operating_expenses' => 'Operating expenses'],
    'figures' => ['net_invoiced_sales' => 'Net invoiced sales', 'credit_notes' => 'Credit notes', 'net_profit' => 'Net profit', 'unclassified_expenses' => 'Expenses without a kind', 'receivables' => 'Receivables', 'payables' => 'Payables', 'cash' => 'Cash'],
    'fields' => [
        'question' => 'Question', 'scope' => 'Scope', 'baseline' => 'Where things stand', 'options' => 'Options', 'weights' => 'Weights', 'weights_because' => 'Why these weights', 'assumptions' => 'Assumptions', 'chosen' => 'Choice',
        'because' => 'Why it was chosen', 'responsible' => 'Responsible', 'holds_until' => 'Holds until', 'measure' => 'Judged by',
    ],
    'sections' => [
        'profile' => 'goals and limits', 'goal' => 'goals and limits', 'figures' => 'figures', 'figure' => 'figures', 'forecast' => 'forecast', 'money' => 'money of the options', 'whatif' => 'simulation of the options', 'law' => 'law',
        'evidence' => 'evidence', 'assumptions' => 'assumptions', 'lessons' => 'lessons', 'part' => 'another part of the center',
    ],
    'facts' => [
        'goal' => 'Goal: :words', 'limit' => 'Limit: :words', 'figure' => ':name', 'figure_waits' => ':name is not known yet: the books were not read up to :day.',
        'forecast' => ':name in the next three months, if things go on as they did', 'no_forecast' => ':name of the next months cannot be foretold from what was read.',
        'project' => 'Worked out for: :option', 'cost_alone' => ':option costs :amount. What it earns was not worked out.', 'whatif' => 'Net profit of the last twelve months if this had held: :option',
        'own_books_are_not_simulated' => 'The simulation reads the connected books only, and this company keeps its own.', 'law' => ':country: :standing',
        'evidence' => ':kind', 'evidence_corrected' => ':kind. It was corrected since.', 'evidence_out_of_date' => ':kind. It is out of date.', 'assumption' => 'Assumption: :words', 'lesson' => 'Lesson: :words',
    ],
    'marks' => [
        'nothing' => 'Everything stays as it is.',
        'money' => [
            'loses' => 'It loses money in the likely case.', 'even' => 'It neither earns nor loses.', 'earns_without_a_worst' => 'It earns in the likely case. Nobody worked out a bad one.', 'worst_is_unknown' => 'What the bad case comes to is not known.',
            'earns_in_the_worst' => 'It earns even in the bad case.', 'loses_in_the_worst' => 'It earns in the likely case and loses in the bad one.', 'more_profit' => 'The profit would have been higher.', 'less_profit' => 'The profit would have been lower.',
            'nobody_worked_it_out' => 'Nobody worked out what it earns.', 'unknown' => 'What it earns cannot be told from what is there.',
        ],
        'cash' => [
            'nobody_worked_it_out' => 'Nobody worked out how much cash it takes.', 'takes_none' => 'It never takes more cash than it brings.', 'unknown' => 'The cash of the company is not known up to the last day.',
            'other_currency' => 'It is worked out in another currency than the cash.', 'not_enough' => 'There is less cash than it takes at its lowest point.', 'half_is_left' => 'At least half of the cash is left at its lowest point.',
            'a_quarter_is_left' => 'Between a quarter and a half of the cash is left at its lowest point.', 'little_is_left' => 'Less than a quarter of the cash is left at its lowest point.',
        ],
        'law' => [
            'no_country' => 'No country is named, so the law was not asked.', 'blocked' => 'The law of :country stands in the way.', 'open' => 'The law is not settled for: :countries.', 'with_conditions' => 'The law allows it under conditions in: :countries.', 'clear' => 'The law that was looked up does not stand in the way.',
        ],
        'goals' => ['none_known' => 'The company has not said what it wants to reach.', 'serves' => 'It serves :served of :of goals.'],
        'ability' => ['enough' => 'The company can carry it out. :because', 'tight' => 'The company can carry it out with difficulty. :because', 'not_enough' => 'The company cannot carry it out as it is. :because', 'unknown' => 'Nobody said whether the company can carry it out.'],
        'reaction' => ['none' => 'No reaction of the market is expected. :because', 'mild' => 'A mild reaction of the market is expected. :because', 'strong' => 'A strong reaction of the market is expected. :because', 'unknown' => 'Nobody said how the market may react.'],
        'risk' => ['none_written' => 'No risk was written down. That is not the same as none.', 'low' => 'The gravest risk is small: :text', 'medium' => 'The gravest risk is moderate: :text', 'high' => 'The gravest risk is great: :text'],
    ],
    'alternatives' => [
        'money' => 'Change the price, the cost or the size of :option, and work it out again.', 'cash' => 'Begin :option smaller, or in stages that each pay for the next.', 'law' => 'Settle the law of :option first, or choose a place where it is clear.',
        'goals' => 'Say which goal :option serves, or change the option so that it does.', 'ability' => 'Do :option later or with a partner, once the means are there.', 'reaction' => 'Try :option in one place before it is seen everywhere.', 'risk' => 'Write down how the gravest risk of :option is met, and weigh it again.',
    ],
    'voices' => [
        'strategy' => ['name' => 'Strategy', 'for' => 'Whether an option serves what the company wants to reach'], 'finance' => ['name' => 'Finance', 'for' => 'What an option earns and how much cash it takes'],
        'law' => ['name' => 'Law', 'for' => 'Whether the law stands in the way'], 'business' => ['name' => 'Business', 'for' => 'Whether an option pays and can be carried out'],
        'market' => ['name' => 'Market', 'for' => 'How customers and competitors may react'], 'operations' => ['name' => 'Operations', 'for' => 'Whether there are the means to carry it out'],
        'risk' => ['name' => 'Risk', 'for' => 'What can go wrong and what it would cost'], 'audit' => ['name' => 'Internal audit', 'for' => 'What the evidence does not carry. It chooses nothing.'],
    ],
    'voice' => [
        'failed' => 'This voice could not be heard. The others were.', 'nothing_of_it_weighs' => 'What this voice answers for weighs nothing in this question.', 'about' => ':option: :why', 'not_known' => 'Not known for :option: :why',
        'all_of_it_known' => 'Everything it answers for is known.', 'part_of_it_unknown' => 'Part of what it answers for is not known.', 'no_reason_either_way' => 'What is known speaks neither for an option nor for leaving things as they are.',
        'rests_on_estimates' => 'It rests on estimates.', 'rests_on_what_was_written' => 'It rests on what was written with the options and on no measurement.',
        'agreement_is_no_proof' => 'The voices are rules over the same facts, not people and not certified experts. That they agree proves nothing.',
    ],
    'audit' => [
        'stale' => 'No longer holds as evidence: :what', 'assumed' => 'Assumed, and backed by nothing: :what', 'without_proof' => 'Said to be backed, without a source: :what', 'not_known' => 'Not known: :what', 'one_way_only' => 'Only one way was written beside leaving things as they are.',
        'nothing_open' => 'Nothing was found open in what was laid before the board.', 'open' => 'Points that are open: :count', 'what_it_checks' => 'It checks whether there is evidence and whether it still holds, not whether the evidence is right.',
    ],
    'recommendation' => [
        'nothing_can_be_weighed' => 'No option can be recommended yet: too little is known of all of them, or something stands in their way.', 'not_all_can_be_weighed' => 'No option can be recommended yet: too little is known of :names.',
        'law_is_open' => 'No option can be recommended yet: :name leads, and its law is not settled.', 'too_close' => 'No option can be recommended: :first leads :second by :lead points only.',
        'leads' => ':name leads with :score points. Next: :second, :lead points behind.', 'no_other' => 'no other option', 'a_weight_turns_it' => 'Another option would lead if one criterion weighed more or less.',
        'the_unknown_may_turn_it' => 'What is not known yet may turn the order around.', 'a_part_failed' => 'Part of what was asked could not be answered.', 'rests_on_assumptions' => 'It rests on assumptions nobody backed: :count.',
        'kind_was_wrong_before' => 'Recommendations of this kind were marked as wrong before, so this one is told as less sure.', 'nothing_turns_it' => 'No single weight and nothing unknown turns the order around.',
    ],
    'changed' => [
        'its_day_has_gone' => 'It held until :day.', 'cannot_be_read' => 'This cannot be read now: :what', 'says_something_else' => 'This says something else now: :what', 'is_gone' => 'This is not there any more: :what',
        'another_goal' => 'Goals were added since: :count', 'another_limit' => 'Limits were added since: :count', 'evidence' => 'Evidence was corrected or is out of date: :count', 'reopened_by' => ':name opened the question again.',
        'nobody_stands_behind_it' => 'Whoever approved it may not approve it any more.', 'why_not_asked_any_more' => 'What it rested on has changed.',
    ],
    'asked' => ['alert' => 'What is to be done about this: :what', 'something' => 'What is to be done about something that waits: :kind'],
    'outcomes' => ['as_expected' => 'As expected', 'better' => 'Better than expected', 'worse' => 'Worse than expected'],
    'outcome' => [
        'figure_is_not_known' => ':name is not known for these days.', 'another_currency' => 'The figure is in another currency now. The two cannot be set against each other.', 'before_is_unknown' => 'What the figure was before is not known.',
        'own_figure' => 'A figure no book holds', 'is_no_proof' => 'That a figure moved after a decision does not prove that the decision moved it.',
    ],
    'lessons' => ['proposed' => 'Proposed', 'approved' => 'Approved', 'retired' => 'Retired'],
    'marks_of' => ['wrong' => 'Wrong', 'irrelevant' => 'Beside the point', 'useful' => 'Useful', 'incomplete' => 'Incomplete'],
    'calibration' => ['does' => 'Recommendations of this kind are told as one step less sure: :kind. No score, figure or question changes.'],
    'waits' => [
        'approval' => ':what waits for your answer: :title', 'your_request' => ':what waits for its answer: :title', 'open' => 'Nobody has written the options yet: :title', 'draft' => 'To be written and brought before the board: :title',
        'reopened' => 'Opened again: :title', 'approved' => 'Approved, to be carried out: :title', 'heard' => 'The board was heard. Choose and send it for approval: :title', 'look_again' => 'What this rests on has changed: :title',
        'outcome_to_tell' => 'Its days are over. Say what came of it: :title', 'is_it_done' => 'Its days are over. Close it if it is done: :title', 'lesson' => 'A lesson waits for approval: :text', 'calibration' => 'Recommendations were often marked as wrong: :kind',
    ],
    'tower' => [
        'title' => 'Decisions', 'none' => 'No question is open.', 'open' => 'Questions open: :count', 'late' => 'Questions open: :count. Past their day: :late', 'again' => 'Questions open: :count. To be looked at again: :again', 'some_are_not_shown' => 'There are questions that rest on what you may not see.',
    ],
    'brief' => [
        'title' => 'Decisions', 'approved' => 'Approved: :title', 'refused' => 'Refused: :title', 'not_the_same_any_more' => 'It has to be asked again, because what it rested on changed: :title', 'look_again' => 'It is being carried out, and what it rested on changed: :title',
        'done' => 'Carried out: :title', 'measured' => 'Its outcome was measured: :title', 'proposed' => 'A question came up: :title',
    ],
    'turn' => ['did' => 'Decisions that moved or were brought: :count', 'failed' => 'Decisions or parts that could not be looked at: :count', 'goes_on' => 'Not every decision was reached. The next turn goes on.'],
    'steps' => [
        'opened' => 'The question was opened.', 'proposed' => 'The center brought the question.', 'prepared' => 'A first version was made of the options that came with it.', 'written' => 'It was written on.', 'board_called' => 'The board was called.', 'board_heard' => 'The board was heard.',
        'board_failed' => 'The meeting could not be held.', 'submitted' => 'It was sent for approval.', 'withdrawn' => 'The request was taken back.', 'approved' => 'It was approved.', 'refused' => 'It was refused.', 'deferred' => 'It was put off until :until.',
        'resumed' => 'It was taken up again.', 'its_day_came' => 'The day it was put off to has come.', 'given' => ':name has it now.', 'changed' => 'Its day, weight or reason was changed.', 'begun' => 'It is being carried out.', 'done' => 'It was carried out and closed.', 'dropped' => 'It was closed without being carried out.',
        'reopened' => 'It was opened again.', 'look_again' => 'What it rests on has changed.', 'not_the_same_any_more' => 'What it rested on has changed, so it has to be asked again.', 'measured' => 'Its outcome was measured.',
    ],
    'found' => ['decision' => 'Decisions'],
    'inbox' => [
        'could_not_say' => 'Parts of the center that could not say what waits: :count. This list may lack something.',
        'kinds' => [
            'other' => 'Other', 'board_approval' => 'Approvals', 'board_decision' => 'Decisions', 'board_lesson' => 'Lessons', 'board_calibration' => 'Recommendations found wrong', 'bridges_task' => 'Tasks', 'bridges_task_nobody_holds' => 'Tasks nobody has',
            'guard_incident' => 'Incidents', 'guard_incident_nobody_took' => 'Incidents nobody took', 'guard_remedy_approved' => 'Approved remedies', 'guard_limits_suggested' => 'Limits of guardians', 'spend_budget' => 'Research budgets', 'spend_used_up' => 'Budgets used up',
            'look_candidate' => 'Candidates to decide about', 'look_run' => 'Research', 'look_watched' => 'What is followed', 'know_conflicts' => 'Contradictions in the profile', 'know_facts' => 'Facts of the profile', 'know_brands' => 'Brands', 'know_offers' => 'Products and services',
            'know_assets' => 'Digital presence', 'know_version' => 'Profile', 'chances_opportunity' => 'Opportunities', 'chances_nobody_took' => 'Opportunities nobody took', 'chances_paper' => 'Papers on opportunities', 'plans_version' => 'Plans', 'plans_review' => 'Reviews of plans', 'markets_gap' => 'Gaps in the market', 'markets_suggested' => 'Suggested markets', 'presence_advice' => 'Advice on content',
            'presence_finding' => 'Findings on the site', 'presence_mention' => 'Mentions', 'rivals_match' => 'Matching products', 'rivals_response' => 'Responses to competitors', 'rivals_suggested' => 'Suggested competitors',
        ],
    ],
    'report' => [
        'title' => 'Findings of the research: :company', 'columns' => ['part' => 'Part', 'on' => 'Day', 'what' => 'What', 'where' => 'Where', 'state' => 'State', 'said' => 'What is known', 'sources' => 'Read at'],
        'parts' => ['run' => 'Research', 'find' => 'Found', 'change' => 'Changed'], 'runs' => ['waiting' => 'Waits', 'running' => 'Running', 'paused' => 'Paused', 'finished' => 'Finished', 'stopped' => 'Stopped', 'failed' => 'Failed'],
        'finds' => ['suggested' => 'Not decided yet', 'confirmed' => 'Confirmed', 'excluded' => 'Excluded', 'rejected' => 'Rejected'], 'weights' => ['major' => 'Major', 'notable' => 'Notable', 'minor' => 'Minor'],
        'looked' => 'Research', 'gaps' => 'Could not be reached or read: :count', 'stands_on_public_sources' => 'Read in public sources. What they do not show is not told as missing in the market.', 'nothing_was_looked_for' => 'No research was begun in these days, so nothing found does not mean nothing there.',
        'not_everything_was_reached' => 'Research that did not reach everything it asked for: :count', 'rows_left_out' => 'Rows were left out that rest on what you may not see.', 'there_is_more' => 'Each part ends after :count rows. Take fewer days for the rest.',
    ],
    'problems' => [
        'not_in_this_state' => 'This cannot be done with the decision as it stands now.', 'changed_meanwhile' => 'Somebody changed it meanwhile. Read it again.', 'the_board_is_sitting' => 'The board is hearing this question now. Wait until it is over.',
        'the_board_was_not_heard' => 'The board has not been heard about the question as it stands now.', 'changed_since_the_board' => 'What the board rested on has changed. Call it again.', 'one_is_open_already' => 'A question about the same thing is open already.',
        'no_option_to_weigh' => 'Write at least one option beside leaving things as they are.', 'nothing_is_chosen' => 'Choose one of the options.', 'no_reason_for_the_choice' => 'Say why this option was chosen.', 'nobody_is_responsible' => 'Name who carries it out.',
        'no_day_it_holds_until' => 'Say until which day it holds.', 'the_day_has_gone' => 'This day has gone. Choose a later one.', 'nothing_it_is_judged_by' => 'Say by which figure it will be judged.', 'part_not_shown' => 'It rests on something you may not see, so you cannot answer for it or write over it.',
        'changed_since_it_was_asked' => 'What it rests on has changed since it was asked. It has to be brought before the board again.', 'changed_since_it_was_approved' => 'What it rests on has changed since it was approved. It has to be approved again.',
        'cannot_be_checked_now' => 'Whether what it rests on still holds cannot be checked now. Try again later.', 'nobody_stands_behind_it' => 'Whoever approved it may not approve it any more. It has to be approved again.', 'state_moved' => 'It has changed since it was asked. Read it again.',
        'holder_may_not_see_it' => 'This person may not see the decisions of this company.', 'responsible_may_not_see_it' => 'The person who carries it out may not see the decisions of this company.', 'figure_is_not_known' => 'There is no such figure.', 'figure_is_not_open_to_you' => 'You may not see this figure.',
        'money_is_not_open_to_you' => 'You may not see the money of this company, so you cannot write costs or a project.', 'goal_is_not_known' => 'The company has no such goal.', 'criterion_is_not_known' => 'There is no such criterion.', 'weights_need_a_reason' => 'Say why the criteria weigh differently here.',
        'basis_needs_a_source' => 'What is not assumed needs evidence or a source.', 'evidence_is_not_here' => 'Some of this evidence is not there or not open to you.', 'project_is_not_right' => 'The project cannot be worked out as it is written.', 'somebody_has_to_tell_it' => 'No book holds this figure. Say what it came to.',
        'the_books_tell_it' => 'The books hold this figure. It is read there and not typed in.', 'its_days_are_not_over' => 'The days it is judged over are not over yet.', 'cannot_be_measured_yet' => 'The books of these days have not been read yet.', 'another_currency' => 'The figure is in another currency than was expected.',
        'marks_do_not_say_so_any_more' => 'The marks that stand do not say so any more.', 'it_does_not_wait' => 'This does not wait for you any more.', 'it_is_a_decision_already' => 'This is a decision already.', 'no_words_now' => 'No model can be asked now. Everything the board said stands without it.',
        'words_hold_other_numbers' => 'The answer of the model held numbers it was not given, so it was not kept.', 'too_many_days' => 'A report covers one year at the most.', 'unknown:record' => 'What was asked about is not there any more.',
    ],
];
