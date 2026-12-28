<?php

declare(strict_types=1);

return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That was not found.',

    'problems' => [
        'title_is_taken' => 'A template of this office has this title already.',
        'give_it_a_title' => 'Give the template a title in at least one language.',
        'too_many_templates' => 'An office keeps at most 200 templates. Close one first.',
        'template_is_open' => 'This template is open.',
        'field_not_known' => 'The field is law, audit or finance.',
        'may_not_appoint' => 'This person may not approve employees in this office. Give them the permission first.',
        'is_named_already' => 'This person is named for this field already.',
        'enough_are_named' => 'At most ten people are named for one field.',
        'is_not_named_any_more' => 'This person is not named any more.',
        'is_not_put_aside' => 'This proposal is not put aside.',
        'nothing_to_compare_with' => 'There is no such version to compare with.',
    ] + (require __DIR__.'/workforce_staff.php')['problems'],

    // What an employee is written down in, one after the other.
    'steps' => [
        'who' => 'Name and look', 'where' => 'Place and people', 'duties' => 'Duties and goals', 'skills' => 'Skills and sources', 'level' => 'Level and limits',
        'costs' => 'Budget and model', 'rhythm' => 'Schedule and triggers', 'results' => 'Results and who gets them', 'voice' => 'Language and instructions', 'training' => 'Training and review',
    ],
    'way' => ['written' => 'Written', 'tested' => 'Tested', 'reviewed' => 'Reviewed', 'approved' => 'Approved', 'at_work' => 'At work'],
    'begun_from' => ['role' => 'A role of the catalogue', 'template' => 'A template of this office', 'copy' => 'Another employee', 'shared' => 'A shared employee', 'own' => 'Nothing'],

    'thoughts' => [
        'does_not_fit_what_the_company_does' => 'This role is made for other activities than those of the company.',
        'nobody_said_what_the_company_does' => 'Nobody has said yet what the company does, so it is not known whether this role fits.',
        'what_it_needs_is_not_there' => 'Some of the data this role works with is not there.',
        'skills_are_not_ready' => 'Some of its skills cannot be used here now.',
        'skills_read_beyond_its_ceiling' => 'Some of its skills read more than its permissions allow. They will be refused.',
        'paid_skills_without_money' => 'One of its skills costs money, and it has no budget. That skill will be refused.',
        'no_result_is_named' => 'It is not said which results it brings and who receives them.',
        'goals_without_a_measure' => 'None of its goals has a measure, so nobody can tell whether they are reached.',
        'governs_who_approves_this_level' => 'This level is approved by somebody who governs the office as well.',
        'may_begin_nothing_named' => 'At this level it could begin work by itself, and nothing is named that it may begin.',
        'hears_of_what_it_has_no_work_for' => 'With these skills it has no work for something it hears of, so nothing would begin then.',
        'approved_in_its_field' => 'Mistakes in this field weigh most. It is approved by whoever was named for the field, or by whoever governs the office.',
    ],

    'fields' => ['law' => 'Law and tax', 'audit' => 'Audit', 'finance' => 'Finance'],

    'kinds' => ['appoint' => 'Take in an employee', 'widen' => 'Let an employee do more at once', 'teach' => 'Give an employee another skill', 'join' => 'Two do the same work', 'renew' => 'Give an employee what its role has learned'],
    'reasons' => [
        'work_nobody_has' => 'Work nobody has: :count.',
        'work_waits_for_a_skill' => 'Work whose holder lacks the skill for it: :count.',
        'work_is_late' => 'Work that is late, with no hand free: :count.',
        'hands_are_full' => 'Work that waits behind a full desk: :count.',
        'duties_are_overdue' => 'Legal duties past their day: :count.',
        'nobody_reviews' => 'Employees whose work asks for a reviewer and who have none: :count.',
        'plans_are_in_force' => 'Plans in force that nobody follows: :count.',
        'books_nobody_reads' => 'Companies whose accounts no employee reads: :count.',
        'role_has_grown' => 'Skills that came to its role here since it was appointed, and that it could use: :count.',
        'does_nothing_now' => 'Employees with the same skills and nothing to do: :count.',
        'fits_what_the_company_does' => 'Activities of the company this role is made for: :count.',
    ],
    'renewed' => 'With what its role has learned, version :version',

    'cost' => [
        'asks_no_provider' => 'Its skills are worked out here and cost nothing by themselves. Words written by a model are paid for within a budget.',
        'unknown' => 'What it will cost is not known: there is not enough experience in this office.',
        'not_shown' => 'You may not see costs in this office.',
        'estimated' => 'From what this skill cost here before.',
    ],

    'says' => [
        'does_nothing' => 'It could do nothing for you.',
        'asked' => 'When you ask, it may do this: :acts.',
        'asks_first' => 'It needs an approval each time for this: :acts.',
        'begins_nothing' => 'It begins nothing unless somebody asks.',
        'on_schedule' => 'On a schedule, or when something happens, it may do this: :acts.',
        'by_itself' => 'By itself it may begin this: :acts.',
        'never' => 'It never sends, publishes, buys, pays, signs or files anything, and never writes in Odoo.',
        'sees' => 'It works for :companies and sees nothing of any other company.',
        'without' => 'For you it works without this, since you may not see it: :permissions.',
        'pays_nothing' => 'It has no budget, so nothing is paid for its work.',
        'most_run' => 'One piece of its work costs at most :amount.',
        'most_day' => 'In a day it costs at most :amount.',
        'most_month' => 'In a month it costs at most :amount.',
    ],

    'terms' => [
        'duties' => 'Duties', 'goals' => 'Goals', 'instructions' => 'Instructions', 'language' => 'Language', 'tone' => 'Tone', 'skills' => 'Skills', 'permissions' => 'Permissions', 'sources' => 'Sources',
        'level' => 'Level', 'may_begin' => 'What it may begin', 'limits' => 'Limits', 'budget' => 'Budget', 'model' => 'Model', 'schedules' => 'Schedules', 'triggers' => 'What it hears of', 'results' => 'Results',
        'review' => 'Review', 'escalate_to' => 'Who hears of difficulties', 'training' => 'Training', 'activities' => 'Activities', 'brands' => 'Brands',
        'model_policy' => 'Choice of model', 'model_allowed' => 'Only these models', 'training_curriculum' => 'Training programme', 'training_required' => 'What it has to know',
    ],
    'languages' => ['ar' => 'Arabic', 'en' => 'English', 'both' => 'Both languages'],
    'tones' => ['formal' => 'Formal', 'plain' => 'Plain', 'brief' => 'Brief', 'warm' => 'Warm'],
    'sources' => ['figures' => 'Figures', 'records' => 'Records', 'documents' => 'Documents', 'profile' => 'Company profile', 'knowledge' => 'What the office knows', 'public' => 'Public pages'],
    'models' => ['none' => 'No model', 'thrifty' => 'The cheapest that will do', 'balanced' => 'Balanced', 'careful' => 'The most careful'],
    'rhythms' => ['day' => 'Every day', 'workday' => 'Every working day', 'week' => 'Every week', 'month' => 'Every month', 'quarter' => 'Every quarter'],
    'when' => ['day' => 'Every day at :at', 'workday' => 'Every working day at :at', 'week' => 'Every :on at :at', 'month' => 'On day :on of every month at :at', 'quarter' => 'On day :on of every quarter at :at'],
    'weekdays' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'],
    'results' => ['report' => 'Report', 'brief' => 'Brief', 'figures' => 'Figures', 'finding' => 'Finding', 'draft' => 'Draft', 'proposal' => 'Proposal', 'task' => 'Task', 'notice' => 'Notice'],
    'recipients' => ['asker' => 'Whoever asked', 'manager' => 'Its manager', 'responsible' => 'Whoever answers for it', 'reviewer' => 'Its reviewer'],
    'reviews' => ['checks' => 'Checked by rules', 'reviewer' => 'Looked at by its reviewer', 'person' => 'Looked at by a person', 'qualified' => 'Looked at by a qualified person'],
    'risks' => ['routine' => 'Routine work', 'moderate' => 'Work of some weight', 'sensitive' => 'Sensitive work'],
    'skill_version' => ':name, version :n',
    'limits' => ['at_once' => 'Pieces of work at once', 'depth' => 'Steps down a piece may be handed on', 'children' => 'Pieces cut from one', 'attempts' => 'Attempts', 'seconds' => 'Seconds for an attempt', 'pages' => 'Public pages for a piece', 'tokens' => 'Tokens for a piece'],
    'budget' => ['run' => 'For one piece of work', 'day' => 'For a day', 'month' => 'For a month', 'currency' => 'Currency'],
];
