<?php

declare(strict_types=1);

/* What an office remembers: the parts of a company's profile, the words of its states, and what stood in the way. */
return [
    'not_saved' => 'Nothing changed.',
    'not_found' => 'That was not found.',

    'sections' => [
        'identity' => 'Identity of the company', 'activities' => 'Activities', 'brands' => 'Brands', 'offers' => 'Products and services', 'markets' => 'Markets', 'segments' => 'Customer groups', 'channels' => 'Sales channels',
        'positioning' => 'Positioning', 'goals' => 'Goals', 'limits' => 'Limits', 'exclusions' => 'What the company stays out of', 'assets' => 'Sites and channels', 'aliases' => 'Other names', 'operations' => 'Operations',
    ],

    'words' => [
        'layer' => ['company' => 'Company', 'work' => 'Department', 'employee' => 'Employee', 'person' => 'My preferences', 'public' => 'Common knowledge'],
        'kind' => ['fact' => 'Fact', 'instruction' => 'Instruction', 'observation' => 'Observation', 'inference' => 'Conclusion', 'draft' => 'Draft', 'correction' => 'Correction', 'lesson' => 'Lesson', 'preference' => 'Preference', 'law' => 'Public law', 'concept' => 'Concept', 'template' => 'Template', 'work' => 'Finished work'],
        'state' => ['proposed' => 'Waiting for approval', 'approved' => 'In use', 'coming' => 'Holds from a later day', 'refused' => 'Refused', 'expired' => 'No longer valid', 'replaced' => 'Replaced by a correction', 'withdrawn' => 'Withdrawn'],
        'authority' => ['source' => 'From the record itself', 'reviewed' => 'Reviewed by a person', 'person' => 'Said by a person', 'employee' => 'Concluded by an employee'],
        'visibility' => ['office' => 'Everybody in the office', 'department' => 'The department', 'close' => 'Those who answer for it'],
        'confidence' => ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'],
        'out_of_date' => [
            'is_over' => 'Its last day is over.',
            'the_source_says_something_else_now' => 'Its source says something else now.',
            'figures_of_an_earlier_day' => 'Figures of an earlier day. Read the current ones in the reports.',
        ],
        'withheld' => ['forgotten' => 'The text was removed.', 'source_is_closed' => 'The text rests on a record that is gone or not open to you.'],
        'forgotten' => ['private' => 'Private', 'wrong' => 'Wrong', 'not_needed' => 'No longer needed', 'asked_for' => 'Somebody asked for it', 'by_term' => 'The agreed time was over', 'its_source' => 'What it came from was removed'],
        'purpose' => ['recall' => 'Used for work', 'search' => 'Searched', 'opened' => 'Opened', 'preview' => 'Previewed'],
        'preference' => ['language' => 'Language', 'format' => 'Format of reports', 'briefing' => 'Briefing schedule', 'priority' => 'Priority', 'working_rule' => 'Way of working', 'decision' => 'Decision I made'],
        'why_nothing' => ['employee_may_not_look' => 'This employee may not look anything up at the moment.'],
    ],

    // Said beside the words themselves, to a person and to a model alike.
    'told' => [
        'applies_to' => '(applies to: :to)',
        'work' => 'Finished work, in the words it was asked for and without its result: :title',
    ],

    'problems' => [
        'not_permitted' => 'You may not do that here.',
        'not_found' => 'That was not found.',
        'part_of_the_books' => 'Only some of the books behind this office are open to you.',
        'off' => 'The workforce center is off here.',
        'office_does_not_work' => 'The office is paused or off, so employees add nothing.',
        'policy_forbids' => 'A rule of the office forbids keeping this.',
        'held_up' => 'This employee is stopped and adds nothing.',
        'kind_not_known' => 'Choose one of the kinds offered.',
        'place_not_known' => 'Choose the company, a department or an employee, and who may read it.',
        'place_not_there' => 'That department or employee is not one you can write to.',
        'say_about_what' => 'Say what it is about.',
        'say_something' => 'Write what should be remembered.',
        'too_long' => 'The text is too long. Shorten it or split it in two.',
        'holds_a_secret' => 'The text looks like it holds a password, a key or a private link. Take it out and save again.',
        'its_person_says_it' => 'A preference can only be saved by the person it belongs to.',
        'one_of_two_languages' => 'Choose Arabic or English.',
        'too_many' => 'You have saved as many preferences as there is room for. Remove one first.',
        'the_source_says_it' => 'This already stands in the company’s records and is read there. There is no need to save it again.',
        'a_figure_is_read' => 'Figures are read from the reports each time. Save what you conclude from them instead.',
        'source_is_gone' => 'The record this comes from is gone or not open to you.',
        'source_moved_on' => 'The record this comes from has changed since. Read it again and propose a new version.',
        'is_over' => 'The last day is over. Set a later one.',
        'days_not_in_order' => 'The last day is before the first.',
        'not_seen_yet' => 'The day it was seen is still to come.',
        'waits_already' => 'The same text waits for approval already. Approve it there.',
        'begins_later' => 'A correction holds at once, so that something holds on every day. Correct the last day of the present text first, then add the new one with its first day.',
        'said_already' => 'The same text is saved already. To change what it applies to or how long it holds, correct the saved one.',
        'decided_already' => 'Somebody decided this already.',
        'does_not_hold' => 'It is not in use, so there is nothing to end.',
        'not_ones_own' => 'Somebody else has to approve what you proposed.',
        'reads_like_an_order' => 'The text reads like an instruction to a system. Read it, and confirm that you did before you approve it.',
        'replaced_already' => 'It was replaced or ended in the meantime. Open the current version.',
        'forgotten_already' => 'The text was removed already.',
        'legal_hold' => 'A legal hold stands on this or on something that belongs to it. It stays until the hold is released.',
        'say_why' => 'Say why it has to be kept.',
        'a_person_agrees_to_these' => 'Only observations and drafts can be accepted without a person.',
        'names_a_company' => 'The text names a company or brand. Common knowledge names none.',
        'names_a_person' => 'The text holds an email address or a phone number. Take it out.',
    ],
];
