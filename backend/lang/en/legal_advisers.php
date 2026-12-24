<?php

declare(strict_types=1);

/** People from outside the business: how they come in, what is asked of them, and what is refused. */
return [
    'not_saved' => 'Nothing was saved.',
    'not_found' => 'That does not exist, or it is not yours to open.',

    // Said to the adviser, at the door of a page.
    'doors' => [
        'outside_engagement' => 'This is not part of what you are engaged for here.',
        'one_entity_at_a_time' => 'You work for one entity at a time. Choose which one.',
        'no_engagement' => 'You have no engagement that stands today. Ask whoever engaged you.',
        'which_engagement' => 'You are engaged for more than one entity. Choose which one this is about.',
        'engagement_not_begun' => 'This engagement has not begun yet.',
        'engagement_ended' => 'This engagement has ended, so its pages no longer open for you.',
        'engagement_revoked' => 'This engagement was ended by the business, so its pages no longer open for you.',
        'not_assigned' => 'Nothing of this kind has been assigned to you.',
        'no_copies' => 'This engagement lets you read here and not take a copy away.',
        'turned_off' => 'The advisers\' pages are turned off for this entity. What you recorded in them is kept.',
    ],

    // Said to whoever keeps the accounts, where an outside account is treated like any other.
    'accounts' => [
        'invited_and_not_created' => 'An adviser from outside is invited on the advisers page. An account made here would have no invitation and no engagement.',
        'stays_inside' => 'An account of somebody who works here cannot become an outside adviser\'s. Invite them under an account of their own.',
        'stays_outside' => 'An outside adviser\'s account cannot be given a role inside the business. Somebody who joins gets an account of their own.',
        'holds_no_company' => 'An outside adviser is given no company. What they reach is written in their engagement and ends with it.',
        'opened_by_engagement' => 'A permission added here would go on after the engagement ended. Open it in the engagement instead.',
        'role_opens_nothing' => 'What an outside adviser may do is decided by each engagement, so nothing is added to this role.',
    ],

    // What is told in the inbox of the platform. That there is something, and never what it says.
    'notice' => [
        'asked' => [
            'title' => 'An adviser asked for something',
            'body' => 'An adviser engaged for :whose asked for work to be done, or for a paper or a figure that is missing. Open the request to see what it is, and answer it there.',
        ],
        'answered' => [
            'title' => 'Your request was answered',
            'body' => 'There is an answer to what you asked :whose for. Read it on your page, and close the request once you have what you need.',
        ],
    ],

    'role' => [
        'external_accountant' => 'Accountant',
        'external_lawyer' => 'Lawyer',
        'external_auditor' => 'Auditor',
        'external_advisor' => 'Adviser',
    ],

    'discipline' => [
        'accounting' => 'Accounting',
        'tax' => 'Tax',
        'audit' => 'Audit',
        'law' => 'Law',
        'other' => 'Another field',
    ],

    'area' => [
        'obligations' => 'What is due and where it stands',
        'filings' => 'Returns and their forms',
        'tax' => 'Tax positions and registrations',
        'documents' => 'Documents and letters',
        'corporate' => 'The company\'s own records',
        'cases' => 'Cases and risks',
        'rules' => 'The rules and their sources',
        'reports' => 'Compliance reports over every register',
    ],

    'category' => [
        'accounting' => 'Figures from the accounts',
        'payroll' => 'Salaries',
        'owners' => 'Owners and other named people',
        'privileged' => 'Privileged documents',
    ],

    'category_means' => [
        'accounting' => 'Turnover, expenses, tax and bank balances of every company of this entity. Left closed, those figures are withheld wherever they would stand.',
        'payroll' => 'What people are paid. No page an adviser can open shows it today.',
        'owners' => 'Names, shares and identity numbers, and the original files, which can name anybody.',
        'privileged' => 'Papers and notes marked privileged. Left closed, nothing says that there are any.',
    ],

    'state' => [
        'standing' => 'Engaged',
        'not_begun' => 'Not begun',
        'ended' => 'Ended',
        'revoked' => 'Ended early',
    ],

    'invitation_state' => [
        'open' => 'Invited, not opened yet',
        'accepted' => 'Account in use',
        'expired' => 'The link ran out',
        'withdrawn' => 'The invitation was taken back',
        'ended' => 'The link no longer works',
    ],

    'standing_state' => [
        'current' => 'Current',
        'not_begun' => 'Not begun',
        'ended' => 'Ended',
        'withdrawn' => 'Taken off the record',
    ],

    // What ended a colleague's word that an account is the adviser's own.
    'vouching_ended' => [
        'opened' => 'The confirmation ended when a new password was chosen with a link that somebody here had made.',
        'password' => 'The confirmation ended when somebody else gave the account another password.',
        'link' => 'The confirmation ended when a new link into the account was made.',
        'address' => 'The confirmation ended when the name or address the adviser signs in with was changed.',
        'name' => 'The confirmation ended when the name on the account was changed.',
        'taken_back' => 'The confirmation was taken back.',
    ],

    // Another account that opens this one, by where it is.
    'opens_through' => [
        'google_sign_in' => 'A Google account that was linked to this one opens it as well. Ask the adviser whether they linked it themselves.',
        'apple_sign_in' => 'An Apple account that was linked to this one opens it as well. Ask the adviser whether they linked it themselves.',
    ],

    'subject' => [
        'obligation' => 'An obligation',
        'filing' => 'A return',
        'rule_version' => 'A version of a rule',
        'report' => 'A report',
    ],

    'verdict' => [
        'reviewed' => 'Read, with nothing against it',
        'queried' => 'Something has to be answered first',
        'accepted' => 'Accepted as it stands',
    ],

    'verdict_signed' => [
        'rule_version' => 'Signed off by the adviser',
        'report' => 'Approved by the adviser',
    ],

    'assigned' => [
        'obligation' => 'An obligation',
        'filing' => 'A return',
        'document' => 'A document',
        'letter' => 'A letter',
        'data_room' => 'A data room',
        'case' => 'A case',
        'risk' => 'A risk',
        'registration' => 'A registration',
        'report' => 'A report',
        'rule_version' => 'A version of a rule',
        'register' => 'A page about the whole entity',
    ],

    'page' => [
        'compliance_standing' => 'Where compliance stands',
        'tax_position' => 'The tax position',
        'tax_registrations' => 'Every tax registration',
        'tax_thresholds' => 'The registration limits',
        'corporate_file' => 'The entity\'s own file',
        'governance' => 'Decisions and dividends',
        'risk_picture' => 'All risks together',
        'law' => 'The law in force',
    ],

    'page_means' => [
        'compliance_standing' => 'Every obligation with its status, the score, what is missing and what no rule covers.',
        'tax_position' => 'Every tax figure of the entity: the position, its workings, credits, losses, provisions and settlements.',
        'tax_registrations' => 'All places the entity is registered for tax in, with their numbers.',
        'tax_thresholds' => 'How near turnover comes to each limit, and what is expected.',
        'corporate_file' => 'Its identity, owners, capital, places, agreements, books and history. Names stay withheld unless the engagement opens them.',
        'governance' => 'Every decision of the owners and the management, and what was paid out.',
        'risk_picture' => 'The grid of every risk, what could have to be paid and the forecast of it.',
        'law' => 'The rules, their sources and what is about to change. It holds nothing about the business.',
    ],

    'assignment_state' => [
        'standing' => 'Open to the adviser',
        'not_begun' => 'Not begun',
        'ended' => 'Ended',
        'taken_back' => 'Taken back',
    ],

    'assigned_because' => [
        'asked_about' => 'They were asked about it.',
        'handed_over' => 'It was handed to them in answer to a request.',
    ],

    'review_state' => [
        'open' => 'Waiting for the adviser',
        'answered' => 'Answered',
        'withdrawn' => 'No longer asked',
    ],

    // Said of a question or a request that ended with an engagement and not by anybody's hand.
    'withdrawn_because' => [
        'engagement_ended' => 'Taken back because the engagement it was asked under ended.',
        'not_opened' => 'Taken back because this record is no longer open to the adviser.',
    ],

    'request_kind' => [
        'task' => 'Something to be done',
        'missing_data' => 'Something that is missing',
    ],

    'request_state' => [
        'open' => 'Waiting for the business',
        'answered' => 'Answered',
        'closed' => 'Finished with',
        'withdrawn' => 'No longer needed',
    ],

    'task' => [
        'review' => [
            'obligation' => 'Give your verdict on: :name',
            'filing' => 'Give your verdict on the return: :name',
            'rule_version' => 'Read this version of a rule: :name',
            'report' => 'Read a report and say whether you approve it',
        ],
    ],

    // What the pages say about themselves.
    'note' => [
        'a_verdict_changes_nothing' => 'A verdict is kept beside the version it was given on. It closes no obligation, puts no rule in force and files no return.',
        'standing_is_what_we_were_shown' => 'This says what somebody here was shown. No professional register is connected, so it is not a confirmation from the body that issued it.',
        'link_is_passed_on_by_you' => 'This platform sends no mail. Pass the link on yourself, to the person it is for. It is shown once and cannot be shown again.',
        'privileged_notes' => 'Notes marked privileged are shown only to people who may read privileged documents.',
        'the_record_moved' => 'The record has changed since this verdict was given, so the verdict is about an earlier version.',
        'given_outside' => 'Given at a time when no engagement opened this record to the adviser.',
        'no_standing_to_sign' => 'No professional standing in this field is on record for this adviser, so they can read and query but not sign.',
        'whole_accounts' => 'Opening the accounts opens those of every company of this entity.',
        'whose_account' => 'The link that opens an adviser\'s account goes through the hands of a colleague. So a signature of theirs counts only once a second colleague has asked them and confirms here that the account is theirs alone. The confirmation ends when somebody else makes a new link into the account or changes its password, its name or what they sign in with.',
        'signed_before_vouching' => 'Signed before it was asked who confirms that the account is the adviser\'s own.',
    ],

    'invitation' => [
        // One sentence whatever the reason, so that a link says nothing about whose it was.
        'cannot_be_used' => 'This link cannot be used. It may have been used already, have run out or have been taken back. Ask whoever sent it for a new one.',
        'opened' => 'Your account is ready. Sign in with the name and the password you have just chosen.',
    ],

    'problems' => [
        // Engaging.
        'not_an_adviser' => 'Choose an adviser who has been invited and whose account is active.',
        'is_being_let_back_in' => 'This adviser is being let back into their account now. Engage them once that is over.',
        'already_asked' => 'Another engagement of this adviser for this entity is waiting for a decision. Decide on it or take it back first.',
        'discipline_unknown' => 'Say what field the adviser works in.',
        'purpose_too_short' => 'Say what the engagement is for, in at least 10 characters.',
        'no_area' => 'Choose at least one part of the legal centre for the adviser to open.',
        'area_unknown' => 'One of the parts chosen is not one that can be opened to an adviser.',
        'category_unknown' => 'One of the kinds of information chosen is not one that can be opened to an adviser.',
        'needs_both_days' => 'An engagement needs its first and its last day.',
        'begins_in_the_past' => 'The first day has passed. An engagement can begin today at the earliest.',
        'ends_before_it_begins' => 'The last day is before the first.',
        'end_has_passed' => 'The last day has already passed.',
        'end_too_far_away' => 'The last day is further away than access from outside may last. Choose an earlier one and engage them again when it is needed.',
        'more_than_you_hold' => 'You cannot open to an adviser what you may not see or do yourself.',
        'books_you_do_not_hold' => 'Opening the accounts opens those of every company of this entity, and you do not hold them all.',
        'already_engaged' => 'This adviser has an engagement for this entity in those days. End it first, or begin the new one today and it takes the other\'s place.',
        'kind_not_yours_to_give' => 'Your permissions do not cover engaging an adviser.',
        'not_yours_to_hand_on' => 'You were let into this entity yourself in a way that cannot be passed on.',
        'longer_than_your_own' => 'Your own access to this entity ends earlier. You cannot give access that outlasts it.',
        'engagement_waits' => 'The engagement begins once somebody else has approved it.',
        'reason_missing' => 'Say why it ends.',
        'already_ended' => 'This engagement has already ended.',

        // Giving what an adviser sees.
        'nothing_chosen' => 'Choose at least one record.',
        'assigned_after_the_end' => 'The engagement ends before that day. Choose an earlier one.',
        'one_room_at_a_time' => 'Data rooms are assigned one at a time.',
        'assignment_already_ended' => 'This was taken back already.',
        'copy_not_allowed' => 'You may read this here. No copy of it was allowed to you.',

        // Inviting.
        'already_accepted' => 'This adviser has already opened their account, so a new link is not made for them.',
        'link_is_an_owners_to_make' => 'The account behind this link can open more than you can. Ask an owner to make the link.',
        'no_open_invitation' => 'There is no open invitation to take back.',
        'name_is_taken' => 'An account with that sign-in name or address exists already.',
        'name_of_a_closed_account' => 'An account that was switched off has that sign-in name or address. An owner can restore it on the Users page, and the adviser is then engaged under it again. Otherwise enter another one.',

        // Standing.
        'not_your_own' => 'You cannot vouch for yourself.',
        'place_unknown' => 'Choose the country or place that issued it.',
        'standing_has_ended' => 'It has already ended, so nothing can be signed on it.',
        'standing_already_withdrawn' => 'It was taken off the record already.',

        // Whose account it is, said by a colleague.
        'account_not_opened' => 'The adviser has not opened this account yet, so there is nothing to confirm.',
        'account_is_being_recovered' => 'The adviser is being let back into this account now. Confirm it once that is over.',
        'password_was_given_here' => 'The adviser signs in with a password that somebody here gave them. Ask them to choose one of their own first.',
        'you_let_them_in' => 'You made the link or gave the password this account was opened with, so another colleague confirms it.',
        'same_as_who_let_them_in' => 'Between you and whoever let the adviser in, one made the other\'s account or set its password, so you do not count as a second person here. Another colleague confirms it.',
        'you_vouch_already' => 'You have confirmed this already.',
        'no_vouching_stands' => 'There is no confirmation to take back.',

        // Asking for a verdict, and giving one.
        'nobody_vouches' => 'Nobody has confirmed yet that this adviser\'s account is theirs alone, so they cannot be asked for a signature. A colleague who did not make the link confirms it on the adviser\'s page, and somebody else asks for the signature.',
        'only_who_asks_vouches' => 'That this adviser\'s account is theirs alone was confirmed only by you, or by somebody who counts as one person with you. Another colleague has to confirm it as well, or ask for the signature in your place.',
        'your_account_is_not_vouched_for' => 'Your signature cannot be taken yet. Somebody at the business first has to confirm that this account is yours alone. Ask whoever engaged you. Until then you can still say that you have read this, or what has to be answered first.',
        'engagement_not_standing' => 'The engagement does not stand today, so nothing can be asked under it.',
        'area_not_opened' => 'The engagement does not open this part of the legal centre. Engage the adviser for it first.',
        'needs_copies' => 'A file can only be given to an adviser whose engagement lets them take copies.',
        'not_your_report' => 'Only the person who made a report can put it to an adviser.',
        'report_needs_more' => 'This report holds figures that the engagement does not open.',
        'report_not_ready' => 'The file of this report is not ready, or is no longer kept. Make it again first.',
        'subject_unknown' => 'That record does not exist here.',
        'wanted_by_has_passed' => 'The day it is wanted by has passed.',
        'wanted_after_the_end' => 'The engagement ends before the day it is wanted by.',
        'already_asked_this' => 'The adviser has been asked about this already and has not answered yet.',
        'review_is_settled' => 'This was answered or taken back already.',
        'asked_under_an_ended_engagement' => 'The engagement this was asked under has ended, so it can no longer be answered. The business has to ask you again.',
        'record_no_longer_opened' => 'What this is about is no longer open to you, so you cannot give a verdict on it. Ask whoever engaged you.',
        'verdict_unknown' => 'Choose one of the three verdicts.',
        'query_says_nothing' => 'Say what has to be answered first.',
        'record_gone' => 'The record this was about is no longer there.',
        'record_moved' => 'The record has changed since you opened it. Read it again, then give your verdict on what it says now.',
        'no_current_standing' => 'Accepting this is a professional signature, and no standing in your field is on record that was issued in the country this is about and is current today. Ask whoever engaged you to record it.',
        'needs_a_signature' => 'Accepting this puts your name under it, so it is signed and not only answered. Use the signature.',
        'moved_since_asked' => 'What you were asked to sign has changed since you were asked. The business has to ask you again about the version as it is now.',
        'sign_off_not_waiting' => 'The signature this was asked for is no longer waiting. The business has to ask you again.',
        'only_the_one_asked' => 'Only the adviser who was asked can sign this.',
        'state_moved' => 'What this is about has changed since it was asked.',

        // Asking the business for something, and answering.
        'kind_unknown' => 'Say whether something is to be done or something is missing.',
        'not_somebody_you_work_with' => 'You can ask the people who engaged you or who asked you for something.',
        'needed_on_has_passed' => 'The day it is needed by has passed.',
        'request_is_settled' => 'This was answered or closed already.',
        'closing_unknown' => 'Choose one of the periods being closed now. The one you chose is closed already, or its accounts are not open to you.',
        'closing_is_theirs_to_sign' => 'A closing waits for this answer, and you review or approve that closing. Whoever answers has worked on it, so somebody else answers this.',
        'answer_says_nothing' => 'Write an answer, or attach a document that is in the register.',
        'paper_is_privileged' => 'This document is marked privileged, and the engagement does not open those.',
        'paper_has_no_file' => 'This document has no file to hand over.',
        'paper_unknown' => 'Choose a paper of this entity whose file you may open yourself.',

        // Notes.
        'note_says_nothing' => 'The note is empty.',
        'privileged_is_not_open' => 'You may not read privileged documents, so you cannot mark a note as one.',
        'not_your_note' => 'Only whoever wrote a note can change how it is marked.',
        'mark_is_that_already' => 'It is marked that way already.',

        // Somebody who cannot be given work.
        'the_person_has_no_active_account' => 'This person has no active account.',
        'the_person_may_not_read_legal_work' => 'This person may not open the legal centre.',
        'the_person_does_not_reach_this_entity' => 'This person does not reach this entity.',
        'the_person_is_from_outside' => 'This person is an outside adviser.',

        // Said by the approval itself.
        'needs_a_second_person' => 'Somebody other than the person who asked has to approve this.',
        'not_permitted' => 'Your permissions do not cover approving this.',
        'not_pending' => 'This has been decided already.',
        'digest_mismatch' => 'What is being approved is not what was asked. Open it again.',
        'unknown' => 'What this is about no longer exists.',
    ],
];
