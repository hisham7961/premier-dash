<?php

declare(strict_types=1);

/* What the strategy adviser says of itself: what it may do, what it did, and what it waits for. */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'mandate' => 'Mandate of the strategy adviser, version :version',

    'duties' => [
        'internal_analysis' => ['name' => 'Analysis of the company', 'says' => 'Works out what the figures, competitors and markets mean for this company.'],
        'data_checks' => ['name' => 'Checks of the data', 'says' => 'Looks whether the books and the profile are complete and agree with each other.'],
        'public_research' => ['name' => 'Public research', 'says' => 'Reads public pages within the budget and the rules of each source.'],
        'change_detection' => ['name' => 'Finding changes', 'says' => 'Compares what it reads with what stood there before.'],
        'monitoring' => ['name' => 'Watching the business', 'says' => 'Lets the guardians look at sales, cash, stock and the rest, and says what is out of line.'],
        'opportunity_discovery' => ['name' => 'Finding opportunities', 'says' => 'Looks for openings that fit the company and weighs them.'],
        'drafts' => ['name' => 'Drafts', 'says' => 'Prepares drafts and reviews of plans that a person then goes through.'],
        'scorecards' => ['name' => 'Scorecards', 'says' => 'Measures how far the plans and their targets have come.'],
        'local_tasks' => ['name' => 'Tasks in this platform', 'says' => 'Opens a task here that can be closed again at any time.'],
        'follow_up' => ['name' => 'Following up', 'says' => 'Watches whether what was decided is done, and reminds people of what waits.'],
        'briefs' => ['name' => 'Briefs', 'says' => 'Puts together the daily, weekly and monthly briefs.'],
    ],

    'modes' => [
        'alone' => 'It does this by itself',
        'asks' => 'It asks before each time',
        'off' => 'It does not do this',
    ],

    'parts' => [
        'guard_look' => 'Look of the guardians',
        'guard_follow' => 'Follow-up of incidents',
        'office_events' => 'Telling of serious events',
        'office_briefs' => 'Briefs',
        'board_follow' => 'Follow-up of decisions',
        'officer_remind' => 'Reminders of what waits',
        'know_books' => 'Comparing the profile with the books',
        'know_assets' => 'Looking at assets and registrations',
        'enterprise_tower_health' => 'Keeping how the company does',
        'plans_read' => 'Measuring the plans',
        'plans_review' => 'Reviewing the plans',
        'look_watch' => 'Reading what is watched',
        'parties_follow' => 'Bringing together what is kept of parties that were joined',
        'look_discovery' => 'Looking for companies and brands',
        'look_runs' => 'Going on with research runs',
        'rivals_read' => 'Reading competitors',
        'rivals_think' => 'Weighing competitors',
        'presence_read' => 'Reading our own sites and channels',
        'presence_door' => 'Trying our own sites',
        'presence_mentions' => 'Looking for mentions',
        'markets_think' => 'Weighing markets',
        'markets_official' => 'Reading official numbers',
        'chances_look' => 'Looking for opportunities',
        'chances_follow' => 'Working opportunities out again',
        'chances_again' => 'Weighing opportunities after a change',
        'board_again' => 'Looking at open decisions again',
        'presence_think' => 'Working out what our presence shows',
        'look_match' => 'Matching what was found with the profile',
    ],

    'material' => [
        'change_of_the_strategy' => 'Changing an approved strategy',
        'allocation' => 'Allocating money, people or stock',
        'campaign' => 'Starting a marketing campaign',
        'price' => 'Changing a price',
        'budget' => 'Setting or changing a budget',
        'contract' => 'Entering a contract',
        'hiring' => 'Hiring',
        'investment' => 'Investing',
        'supplier_order' => 'Ordering from a supplier',
        'word_to_customers' => 'Writing to customers',
        'regulated_act' => 'An act that an authority regulates',
        'disclosure' => 'Giving information to anybody outside',
        'transaction' => 'Any transaction with somebody outside',
    ],

    'material_decided' => [
        'here' => 'It may prepare this. A person approves it here, and people carry it out.',
        'outside' => 'People decide and do this outside this platform.',
    ],

    'never' => [
        'publish' => 'Publish anything',
        'reply' => 'Reply to anybody in public',
        'buy' => 'Buy or order',
        'pay' => 'Pay',
        'contact' => 'Contact competitors, suppliers, customers, partners or influencers',
        'file' => 'File anything with an authority',
        'change_the_books' => 'Change anything in Odoo',
        'sign_in_as_somebody' => 'Sign in anywhere or read what is behind a sign-in',
        'approve' => 'Approve anything',
        'widen_its_own_mandate' => 'Change what it may do itself',
    ],

    'kinds' => [
        'suggestion' => 'Suggestion',
        'forecast' => 'Forecast',
        'draft' => 'Draft',
        'approved' => 'Approved decision',
        'carried_out' => 'Carried out',
        'measured' => 'Measured result',
        'recorded' => 'On record',
        'seen' => 'Seen in public',
    ],

    // What the tools of the assistant say around what they read.
    'tools' => [
        'only_some' => 'Shown are :shown of :all companies.',
        'option' => 'An option',
        'option_chosen' => 'The option that was chosen',
        'voices_differ' => 'The voices of the board do not say the same.',
        'voice_against' => 'Against: :options',
        'voice_for' => 'For: :option',
        'voice_open' => 'Takes no side.',
        'held_an_order' => 'These words were written to give an assistant an order, and are left out here. They can be read on the page.',
        'adviser_works' => 'It works for this company within its mandate.',
        'nothing_changed' => 'Nothing changed.',
        'needs_a_person' => 'Only after approval by a person',
        'market_entry' => 'Plan to enter a market',
        'titles' => ['briefs' => 'Briefs', 'decisions' => 'Decisions',
            'overview' => 'How the company stands', 'waiting' => 'What waits for an answer', 'changes' => 'What happened', 'find' => 'What was found', 'profile' => 'What is known of the company',
            'competitors' => 'Competitors', 'markets' => 'Markets', 'opportunities' => 'Opportunities', 'incidents' => 'Incidents and remedies', 'plans' => 'Plans and goals',
            'costs' => 'Research costs', 'adviser' => 'The strategy adviser', 'portfolio' => 'Companies side by side', 'draft' => 'Draft',
        ],
        'columns' => [
            'company' => 'Company', 'what' => 'What', 'says' => 'Details', 'kind' => 'Kind', 'state' => 'Status', 'on' => 'Date', 'baseline' => 'At the start', 'actual' => 'Now', 'target' => 'Target', 'figure' => 'Figure', 'month' => 'Each month',
        ],
        'states' => ['good' => 'Good', 'watch' => 'To watch', 'act' => 'Act now', 'plain' => 'For information', 'unknown' => 'Not known'],
        'budget_states' => ['in_force' => 'In force', 'waiting' => 'Waits for approval'],
        'counts' => ['plans' => 'Plans', 'markets' => 'Markets', 'briefs' => 'Briefs', 'decisions' => 'Decisions', 'waiting' => 'Things that wait', 'waiting_for_you' => 'Things that wait for you', 'put_off' => 'Things you put off until a later day', 'competitors' => 'Competitors followed', 'opportunities' => 'Opportunities', 'incidents' => 'Open incidents'],
        'notes' => [
            'held_back' => 'Part of this is held back, because it rests on records you may not see.',
            'did_not_answer' => 'Part of the strategic center did not answer, so this is not complete.',
            'more' => 'There is more than is listed here. The pages show all of it.',
            'nothing' => 'Nothing is on record here yet. That does not mean that there is nothing.',
        ],
        'offer' => [
            'label' => ['decision' => 'Question for the decision board', 'plan' => 'Draft of a plan', 'opportunity' => 'Opportunity to look into'],
            'holds_name' => 'Name: :name', 'holds_because' => 'Reason: :because', 'holds_nothing_else' => 'It is made as a draft in your name. Nothing is approved or carried out.',
            'may_not' => 'You may not prepare drafts for this company.',
        ],
    ],

    // What a text written by a model is for, and the sentences a plan is told to it in.
    'words' => [
        'plan' => 'You put a strategic plan into words for the people who carry it out.',
        'advice' => 'You draft a short public text for a channel of the company, following the advice below. A person reads it before anything is published.',
        'record' => 'You put a finished record of the company into words for its managers, the most pressing first. Where it holds reasons for and against, give both the same room.',
        'of_a_meeting' => [
            'for' => ':voice is for: :option.',
            'against' => ':voice is against: :option.',
            'no_side' => ':voice takes no side.',
            'says' => ':voice: :text',
            'first' => 'The option that leads: :option. It is a suggestion and not approved.',
            'no_first' => 'No option leads.',
        ],
        'of_a_plan' => [
            'plan' => 'The plan is called :name. It runs from :from to :to.',
            'objective' => 'Objective: :name. Reason: :why. Due: :due.',
            'result' => 'Goal: :name. Target: :target by :on.',
            'work' => 'Work: :name, from :from to :to.',
        ],
    ],

    // Questions the workspace offers to begin with.
    'ask' => [
        'overview' => 'How does the company stand, and what needs attention first?',
        'waiting' => 'What waits for a decision, and until when?',
        'changes' => 'What changed in the last 30 days?',
        'competitors' => 'What did our competitors change, and what does it mean for us?',
        'markets' => 'Which markets are worth a closer look, and what is still unknown about them?',
        'opportunities' => 'Which opportunities are open, and what is the next step for each?',
        'plans' => 'Which goals of our plan are behind, and why?',
        'missing' => 'What do you not know about the company that would change your advice?',
    ],

    'terms' => [
        'alone' => 'Does by itself: :duties',
        'asks' => 'Asks before each time: :duties',
        'off' => 'Does not do: :duties',
        'limits' => [
            'steps_a_day' => 'At most :most pieces of work a day',
            'minutes_a_day' => 'At most :most minutes of work a day',
            'tasks_a_day' => 'At most :most tasks opened by itself a day',
            'remind_after_days' => 'Reminds of what has waited for :most days',
        ],
        'quiet' => 'Sends no reminders between :from and :to',
        'never_quiet' => 'May send reminders at any hour',
        'hears' => 'Reminds: :people',
        'administrators_hear' => 'Reminds whoever administers the center for this company',
    ],

    'states' => [
        'proposed' => 'Waits for approval',
        'in_force' => 'In force',
        'refused' => 'Refused',
        'withdrawn' => 'Taken back',
        'replaced' => 'Replaced',
        'laid_down' => 'Ended when the adviser was stopped',
    ],

    'days' => ['open' => 'Under way', 'ended' => 'Over', 'stopped' => 'Stopped'],
    'steps' => [
        'waiting' => 'Next in line',
        'waits_for_a_yes' => 'Waits for a yes',
        'at_work' => 'Being done',
        'done' => 'Done',
        'nothing' => 'Looked, nothing new',
        'partly' => 'Done in part',
        'refused' => 'Not possible',
        'failed' => 'Failed',
        'left_out' => 'Left out',
    ],

    'why' => [
        'it_was_stopped' => 'The adviser was stopped.',
        'it_was_paused' => 'It was paused in the middle and will be taken up again.',
        'not_in_the_mandate' => 'The mandate does not allow it.',
        'a_newer_one_took_its_place' => 'The same work became due again before this was begun.',
        'somebody_said_no' => 'Somebody was asked and said no.',
        'the_yes_is_gone' => 'Whoever said yes may no longer do so. It asks again.',
        'another_worker_has_it' => 'It is already being done elsewhere and is looked at again shortly.',
        'it_did_not_finish' => 'The work was cut off. It is tried again, three times at most.',
        'it_broke' => 'Something went wrong. It is tried again, three times at most.',
    ],

    'limits_reached' => [
        'steps_a_day' => 'The number of pieces of work for today is used up. The rest goes on tomorrow.',
        'minutes_a_day' => 'The working time for today is used up. The rest goes on tomorrow.',
    ],

    'turn' => [
        'looked_again' => 'What changed was looked at again.',
        'left' => 'The rest is looked at next time.',
        'reminded' => 'Reminded people of what waits.',
        'quiet' => 'These are quiet hours.',
        'no_time' => 'Not everybody was reached in time.',
        'not_all_asked' => 'One part did not say what waits in it.',
    ],

    'notice' => [
        'title' => '{1} One matter waits for you|[2,*] :count matters wait for you',
        'title_more' => '{1} More than one matter waits for you|[2,*] More than :count matters wait for you',
        'body' => 'Open the strategic center to see what it is and since when it waits.',
        'body_not_all' => 'Open the strategic center to see what it is. One part did not answer, so there may be more.',
    ],

    'waits' => [
        'mandate' => 'Version :version of the mandate of the strategy adviser waits for approval',
        'step' => 'The strategy adviser asks before it goes on: :work',
        'mandate_ends' => 'The mandate of the strategy adviser holds until :day. After that it does nothing by itself',
        'nobody_answers' => 'Whoever answered for the strategy adviser may no longer administer the center',
    ],

    'tower' => [
        'title' => 'Strategy adviser',
        'stopped' => 'Stopped. It begins again once a mandate is approved.',
        'paused' => 'Paused until somebody lets it go on.',
        'paused_until' => 'Paused until :day.',
        'mandate_ended' => 'The day of its mandate has passed, so it does nothing by itself.',
        'never_worked' => 'It has not worked for this company yet.',
        'asks' => 'It asks before it goes on. Pieces of work that wait: :count',
        'not_all_done' => 'Not everything could be done. Pieces of work affected: :count of :all',
        'works' => 'It works. Pieces of work finished: :done of :all',
    ],

    'brief' => [
        'title' => 'What the strategy adviser could not do',
        'partly' => 'Done only in part: :work',
        'refused' => 'Not possible: :work',
        'failed' => 'Failed: :work',
    ],

    'found' => ['cso.mandate' => 'Mandates of the strategy adviser'],

    'approval' => [
        'title' => 'Mandate of the strategy adviser, version :version',
        'scope' => 'What the strategy adviser does without being asked, for this company only',
    ],

    'problems' => [
        'not_permitted' => 'You may not do this for this company.',
        'until_is_past' => 'That day has passed.',
        'responsible_may_not' => 'Whoever answers for the adviser has to administer the strategic center for this company.',
        'somebody_may_not_hear' => 'Somebody on the list may not see the strategic center of this company.',
        'nothing_is_left_to_do' => 'With this mandate the adviser would do nothing. Stop it instead.',
        'nothing_changes' => 'This is what the mandate already says.',
        'not_waiting' => 'This mandate is not waiting for an answer any more.',
        'asked_by_the_same' => 'Whoever asked for this mandate does not approve it, unless they are an owner.',
        'state_moved' => 'What you were asked about has changed since. Read it again before you decide.',
        'strategy_is_off' => 'The strategic center is off for this company, so nothing is approved in it now.',
        'unknown' => 'What this was asked about is not there any more.',
        'center_is_off' => 'The strategic center is off for this company.',
        'rests_longer_already' => 'The adviser rests longer than that already. A rest is not made shorter: let the adviser go on, which takes your password, then pause it anew until that day.',
        'it_is_stopped' => 'The adviser was stopped. It begins again once a mandate is approved.',
        'it_rests' => 'The adviser is paused or stopped. Let it go on first.',
        'step_does_not_wait' => 'This piece of work is not waiting for an answer any more.',
        'not_in_the_mandate' => 'The mandate does not allow this work any more.',
    ],
];
