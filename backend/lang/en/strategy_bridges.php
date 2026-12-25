<?php

declare(strict_types=1);

return [
    // A sentence that was put into words elsewhere, in both languages.
    'as_said' => ':text',
    'not_saved' => 'The work was not changed.',

    'books' => [
        'none' => 'No company on Odoo is confirmed as this company, and no entries of its own books were brought in.',
        'not_confirmed' => 'A company on Odoo is proposed as this company, and nobody has confirmed it yet.',
        'not_all_yours' => 'This company has books in more companies than you were given, so its figures are not told in part.',
    ],

    'law' => [
        'activity_not_verified' => 'The activity ":activity" is not a verified activity of this company, so what a licence allows it there has to be confirmed.',
        'not_permitted' => ':about: not permitted. :text (read on :day)',
        'capped' => ':about: permitted up to :percent%. :text (read on :day)',
        'depends' => ':about: permitted under limits. :text (read on :day)',
        'open' => ':about: looked into on :day, and the answer is still open.',
        'asked' => ':about: :text (read on :day)',
        'risk' => 'Possible risk: :text (read on :day)',
        'cost' => ':about, as read on :day',
        'read_long_ago' => 'Some of this was last read on :day, more than :days days ago. Whether it has changed since is not known.',
        'only_above' => 'No approved rules of :place itself are on record. The rules named here are those of what it is part of.',
        'missing' => [
            'nobody_has_researched_it' => ':about: nobody has researched it.',
            'nobody_has_reviewed_it' => ':about: researched, and nobody has reviewed it yet.',
            'two_versions_claim_the_day' => ':about: two versions of the rule claim the same day, so neither is used.',
            'no_approved_rule_states_it' => ':about: no approved rule states it.',
        ],
        'rule' => 'A rule is in force: :title.',
        'rule_states' => ':title: :states',
        'more_rules' => 'More rules in force there: :count. They are listed in the compliance center.',
        'two_versions' => ':title: two versions of the rule claim the same day, so neither is used.',
        'late' => 'Duties of this company there that are past their day: :count.',
        'limit_passed' => 'This company has passed the limit of :title.',
        'tax_owed' => ':tax still owed on record, :from to :to',
    ],

    'between' => [
        'not_linked' => 'Nobody has approved that these two companies are looked at together, so what each side recorded was not compared.',
        'link_waits' => 'Looking at these two companies together was asked for and waits for approval.',
        'agreed' => ':kind, recorded by :ours with :theirs, since :from.',
        'agreed_until' => ':kind, recorded by :ours with :theirs, from :from to :to.',
        'ended' => ':kind, recorded by :ours with :theirs, ended on :day.',
        'lacks' => ':kind, recorded by :ours with :theirs: :text',
        'tax_waits' => ':kind, recorded by :ours with :theirs: whether tax is withheld on what is paid waits for a review.',
        'price_settled' => 'Price of :kind, :ours with :theirs: a file is approved up to :to.',
        'price_waits' => 'Price of :kind, :ours with :theirs: the file is a draft that nobody has approved.',
        'price_ended' => 'Price of :kind, :ours with :theirs: the approved file ended on :to.',
        'price_moved' => 'Price of :kind, :ours with :theirs: what the approved file was worked out from has changed since.',
    ],

    'kinds' => [
        'goods' => 'Goods', 'services' => 'Services', 'loan' => 'Loan', 'shared_expense' => 'Shared cost',
        'management_fee' => 'Management fee', 'royalty' => 'Royalty', 'dividend' => 'Dividend',
    ],

    'work' => [
        'untitled' => 'Work on a strategy record',
        'yours' => 'To do: :title',
        'nobody_holds' => 'Nobody holds this work: :title',
        'left_behind' => 'Whoever holds this work can no longer do it: :title',
    ],

    'problems' => [
        'unknown_kind' => 'There is no such kind of work.',
        'unknown_state' => 'Work has no such state.',
        'this_kind_is_about_something_else' => 'This kind of work belongs to another kind of record.',
        'this_kind_names_somebody' => 'Say who does it: this work does not wait for whoever comes.',
        'this_work_is_not_yours_to_give' => 'You do not have permission to give this work to somebody.',
        'somebody_has_to_give_it' => 'Work that is given to a person names who gave it.',
        'this_person_cannot_hold_it' => 'This person cannot hold the work: they do not reach the company, or may not see work of this kind.',
        'the_person_has_no_active_account' => 'This person has no active account.',
        'the_person_may_not_read_legal_work' => 'This person may not see work of this kind.',
        'the_person_may_not_read_this_area' => 'This person may not see work of this kind.',
        'the_person_does_not_reach_this_entity' => 'This person does not reach this company.',
        'the_person_is_from_outside' => 'Somebody from outside cannot hold this work.',
        'only_whoever_gives_it_may' => 'Calling this work off or moving its day is for whoever may give it out.',
        'target_on_is_no_day' => 'The day it is wanted by is no date.',
        'not_a_date' => 'The day it is wanted by is no date.',
        'one_is_open_already' => 'Work of this kind is open on this record already, and it is not as it was asked for here.',
        'title_is_blank' => 'Say in a few words what there is to do.',
        'blocked_states_no_reason' => 'Say what is holding it up.',
        'an_employee_has_this_work' => 'An AI employee has this work and begins it itself. Give it to a person to do it by hand.',
        'it_waits_for_an_approval' => 'This work waits for an approval. It goes on once that is given.',
        'its_parts_are_still_open' => 'Parts of this work are still open in the workforce center.',
        'the_reviewer_says_whether_it_is_finished' => 'Somebody reviews this work, and their word finishes it.',
        'the_reviewer_did_the_work' => 'They review this work, so they do not do it as well.',
        'this_kind_closes_on_evidence' => 'Say what was done before it is closed.',
        'already_done' => 'This work is finished. What comes next is new work.',
        'already_cancelled' => 'This work is finished. What comes next is new work.',
        'evidence_is_for_finished_work' => 'What was done is told when the work is finished.',
    ],
];
