<?php

declare(strict_types=1);

/*
 * What governs an office: approvals, policies, what is lent for a time, pauses and stops.
 */
return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',
    'a_decision_waits' => 'A decision waits for you.',

    'problems' => [
        'not_permitted' => 'You may not do this in this office.',
        'the_work_is_not_open_to_you' => 'This work rests on something that is not open to you, so somebody else answers for it.',
        'the_subject_is_not_open_to_you' => 'This request is about something that is not open to you, so somebody else decides it.',
        'nothing_there' => 'There is no such thing in this office.',
        'unknown:record' => 'What this request was about is not there any more.',
        'state_moved' => 'What this request was about has changed since. Look at it as it is now.',
        'office_is_closed_to_you' => 'This office is not open to you now.',
        'say_why' => 'Say why. It is kept with it.',
        'say_why_it_goes_on' => 'Say why the work may go on. It is kept on the trail.',
        'confirm_what_it_means' => 'Read what would stand still meanwhile, and confirm it.',

        'employee_not_at_work' => 'This employee is not at work now.',
        'it_rests_already' => 'It rests already.',
        'hold_is_lifted' => 'This was lifted already.',
        'a_stop_is_for_an_office_or_everything' => 'An emergency stop is for an office or for everything. Anything smaller is paused.',
        'office_is_off' => 'The office is off, so there is nothing to stop.',
        'center_is_off' => 'The center is off.',
        'state_not_known' => 'An office is on, paused, stopped or off.',

        'act_not_known' => 'This is not something an employee can do.',
        'never_done_here' => 'No employee ever does this, so there is nothing to forbid or to approve.',
        'money_is_only_forbidden' => 'Money can be forbidden here. How much is spent is set with a budget.',
        'field_not_known' => 'There is no such kind of data.',
        'brand_is_not_here' => 'There is no such brand in this office.',
        'activity_not_known' => 'There is no such activity.',
        'department_is_not_here' => 'There is no such department in this office.',
        'policy_has_ended' => 'This rule has ended already.',

        'name_what_is_lent' => 'Name at least one permission.',
        'not_for_an_employee' => 'One of these permissions is never held by an employee.',
        'in_its_terms_already' => 'The employee holds these already.',
        'say_what_for' => 'Say what it is for and why it is needed.',
        'too_many_days' => 'It is lent for fewer days.',
        'work_is_not_there' => 'This employee has no such open work.',
        'grant_is_not_in_force' => 'This is not in force.',
        'grant_ran_out' => 'The time it was asked for is over. Ask for it again.',
        'you_do_not_hold_it' => 'You can give only what you hold yourself in every company of the office.',

        'answered_on_its_own_page' => 'This is answered on the page of the center it belongs to.',
        'provider_is_not_there' => 'There is no such provider or model.',
    ],

    // Why an employee may not take a step now.
    'why' => [
        'works_for_its_person_alone' => 'This assistant works for its person alone.',
        'never_done_here' => 'No employee ever does this.',
        'act_not_known' => 'This is not something an employee can do.',
        'person_has_lost_the_office' => 'The person this is done for does not reach the office any more.',
        'held_everything' => 'Everything was stopped.',
        'held_office' => 'The office is paused or stopped.',
        'held_department' => 'The department is paused.',
        'held_employee' => 'The employee is paused.',
        'held_schedule' => 'This schedule is paused.',
        'held_run' => 'This piece of work is paused.',
        'held_budget' => 'The money of the office is paused.',
        'office_does_not_work' => 'The office does not work now.',
        'not_permitted' => 'The person this is done for may not do it.',
        'research_is_paused' => 'Research on the web is paused.',
        'employee_not_at_work' => 'The employee is not at work now.',
        'not_among_its_skills' => 'The employee does not hold this skill.',
        'not_among_what_it_passed' => 'The employee works with limits, and has not passed the test of this skill.',
        'beyond_its_terms' => 'The terms of the employee do not reach this.',
        'level_too_low' => 'The autonomy of the employee does not reach this.',
        'only_when_asked' => 'An employee does this when a person asks for it, and at no level by itself.',
        'does_not_begin_this_itself' => 'The employee may not begin this by itself.',
        'money_is_stopped' => 'The money of the office is paused, and this step costs something.',
        'policy_forbids' => 'A rule of the office forbids this.',
        'policy_wants_approval' => 'A rule of the office wants an approval for this.',
        'its_approval_was_refused' => 'The approval was refused.',
        'it_is_held' => 'It is paused.',
    ],

    // Why nothing is paid for an employee.
    'payer' => [
        'nobody_answers_for_the_cost' => 'Nobody who may spend money pays for this source. Somebody with that right turns it on.',
        'the_office_has_no_budget_for_it' => 'The office has no budget in force that names this source.',
        'a_rule_of_the_office_forbids_spending' => 'A rule of the office forbids its employees to spend money.',
        'the_money_of_the_office_rests' => 'The money of the office is paused.',
    ],

    'warnings' => [
        'the_law_is_followed_up_by_nobody' => 'The legal officer would stand still. The register of duties goes on and tells its dates, but nobody in this office follows them up.',
        'the_law_is_not_read_meanwhile' => 'Changes of the law on public pages would not be read meanwhile.',
        'offices_beyond_yours_rest_as_well' => 'Offices that are not open to you rest as well. What runs in them is not counted here.',
    ],
    'goes_on' => [
        'work_by_hand' => 'What people do with their own hands.',
        'the_older_centers' => 'Law, strategy, finance and every other center.',
        'reading_what_stands' => 'Everything on record can be read.',
        'work_that_costs_nothing' => 'Work of employees that costs nothing.',
    ],
    'cannot' => [
        'what_was_sent_is_paid' => 'What was sent to a provider already is billed.',
        'the_step_that_runs' => 'A step that runs now ends first. Its result is held back.',
    ],

    'sources' => ['figures' => 'Figures', 'records' => 'Records', 'documents' => 'Documents', 'profile' => 'The profile of the company', 'knowledge' => 'What the office remembers', 'public' => 'Public pages'],
    'scopes' => [
        'everything' => 'Everything', 'office' => 'The whole office', 'department' => 'A department', 'employee' => 'An employee', 'schedule' => 'A schedule',
        'run' => 'A piece of work with its parts', 'budget' => 'What costs money',
    ],
    'kinds' => ['pause' => 'Pause', 'stop' => 'Emergency stop'],
    'fields' => ['money' => 'Amounts of money', 'numbers' => 'Quantities and shares', 'days' => 'Dates', 'names' => 'Names and descriptions'],
    'rules' => ['forbid' => 'Forbidden', 'approve' => 'Only with an approval'],
    'grants' => [
        'asked' => 'Waits for an answer', 'in_force' => 'In force', 'refused' => 'Refused', 'withdrawn' => 'Withdrawn', 'taken_back' => 'Taken back', 'ran_out' => 'Ran out',
    ],
    'switches' => [
        'research_everywhere' => 'Research on the web, for every company', 'research_company' => 'Research on the web, for this company',
        'provider' => 'Provider of models', 'model' => 'Model',
    ],
    'research' => ['reading' => 'Pages are not opened', 'research' => 'Nothing is searched or opened'],

    'levels' => [
        1 => ['name' => 'Answers', 'says' => 'Reads, thinks and drafts when somebody asks.'],
        2 => ['name' => 'Prepares', 'says' => 'Prepares reports and findings by itself and tells of them.'],
        3 => ['name' => 'Takes part', 'says' => 'Opens tasks and asks colleagues, within what its terms name.'],
        4 => ['name' => 'Leads', 'says' => 'Plans work and hands it on to others, within what its terms name.'],
    ],
    'acts' => [
        'read_records' => 'Read records', 'read_figures' => 'Read figures', 'simulate' => 'Simulate', 'research_public' => 'Research on public pages', 'find_knowledge' => 'Look up knowledge',
        'draft_document' => 'Draft a document', 'make_report' => 'Make a report', 'ask_approval' => 'Ask for an approval', 'notify' => 'Notify somebody', 'review_work' => 'Review work',
        'propose_decision' => 'Propose a decision', 'propose_strategy' => 'Propose a strategy', 'propose_purchase' => 'Propose a purchase', 'propose_staff' => 'Propose an employee',
        'open_task' => 'Open a task', 'ask_colleague' => 'Ask a colleague', 'send_message' => 'Send an internal message', 'open_meeting' => 'Open a meeting',
        'hand_over' => 'Hand work over', 'plan_work' => 'Plan work', 'spend' => 'Spend money',
    ],
    'never' => [
        'write_odoo' => 'Write in Odoo', 'publish' => 'Publish', 'reply_outside' => 'Reply to anybody outside', 'contact_outside' => 'Contact anybody outside', 'buy' => 'Buy', 'pay' => 'Pay',
        'invest' => 'Invest', 'sign' => 'Sign', 'file_with_government' => 'File with an authority', 'advertise' => 'Run an advertisement', 'change_website' => 'Change a website',
        'change_account' => 'Change an account', 'change_rights' => 'Change rights', 'raise_own_budget' => 'Raise its own budget', 'approve' => 'Approve', 'make_employee' => 'Make an employee',
        'run_code' => 'Run code', 'read_table' => 'Read a table directly',
    ],

    'about' => [
        'kept' => 'about a record that is not open to you',
        'version' => ':name, version :number',
        'grant' => 'More permissions for :name for a time',
        'work' => 'Work of :name: :title',
        'work_of_nobody' => 'Work: :title',
        'plan' => 'The plan of “:title”, version :number',
        'result' => 'The result of “:title”',
    ],
];
