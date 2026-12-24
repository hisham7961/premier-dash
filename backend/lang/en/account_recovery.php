<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Letting somebody back into their account
|--------------------------------------------------------------------------
|
| For a colleague who lost their phone and their recovery codes. Read by the administrator who lets
| them in, by whoever has to agree, and by the person themselves on a page with no sign-in.
|
*/

return [
    'not_saved' => 'Nothing was changed.',
    'not_found' => 'There is no such recovery.',

    'in_recovery' => 'This account is being recovered, and nobody can sign in to it until that is over. If you did not ask for this, stop it from the sign-in page.',
    'account_waits' => 'This account is being recovered. Its name, what they sign in with, its role and what it was given stay as they are until that is over. Withdraw the recovery first, or turn the account off.',
    'password_waits' => 'This account is being recovered. Wait until that is over, or withdraw the recovery, before you give it another password.',
    'confirm_first' => 'Confirm with your password and a code from your authenticator app.',
    'set_up_yours_first' => 'Set up two-factor authentication on your own account first. Letting somebody back in takes a code from your authenticator app.',
    'no_recovery_code_here' => 'A recovery code is not enough for this. Enter a code from your authenticator app.',
    'link_cannot_be_used' => 'This link cannot be used. It has run out, was used already or was taken back. Ask whoever gave it to you for another.',
    'link_said_once' => 'The link is shown this once. Give it to the person you checked, yourself. It does not sign anybody in: they set up a new authenticator with it, and then sign in as usual.',
    // By how the person was checked, since that is how these are told to them.
    'number_said_once' => [
        'in_person' => 'Tell them these six digits face to face. The page asks for them before they choose a new password. Do not send them with the link. Like the link, they are shown this once.',
        'video_call' => 'Tell them these six digits on a video call that you start. The page asks for them before they choose a new password. Do not send them with the link. Like the link, they are shown this once.',
        'known_number' => 'Call the number already on record and tell them these six digits. The page asks for them before they choose a new password. Do not send them with the link. Like the link, they are shown this once.',
    ],
    'finished' => 'Your account is open again. Sign in with your password and a code from your new authenticator.',
    'stopped' => 'The recovery was stopped. Your password and your authenticator are as they were.',
    'nothing_to_stop' => 'Nobody is recovering your account.',
    'stop_tried_too_often' => 'This was tried too often from your network. Wait a minute and try again. If it goes on, use another network, or ask the owner or somebody else who may recover accounts to withdraw the recovery.',
    'cannot_be_proven' => 'What you entered does not match. Check your password and the code, and try again.',

    'method' => [
        'recognised' => 'Recognised by somebody who knows them',
        'identity_document' => 'Identity document seen',
        'known_answers' => 'Answers only they would know',
        'manager_confirmed' => 'Confirmed by their manager',
    ],

    'channel' => [
        'in_person' => 'In person',
        'video_call' => 'On a video call you started',
        'known_number' => 'By calling the number already on record',
    ],

    'password_mode' => [
        'confirm' => 'They know their password and enter it',
        'set' => 'They choose a new password, with six digits told to them by voice',
    ],

    'because' => [
        'owner' => 'It is the owner’s account.',
        'administers' => 'The account can administer the platform.',
        'approves' => 'The account can approve in the name of the business.',
        'consolidates' => 'The account reaches the figures of several companies together.',
        'more_than_you' => 'The account reaches more than that of whoever opens the recovery.',
        'password_known' => 'Whoever opens the recovery set the password of the account.',
        'changed_by_somebody_else' => 'In the last fourteen days somebody else set its password or changed the name or address its holder signs in with.',
        'contested_lately' => 'Its holder stopped a recovery in the last thirty days.',
    ],

    'state' => [
        'waiting' => 'Waiting for a second person',
        'ready' => 'Ready for a link',
        'issued' => 'Link given out',
        'begun' => 'Being used',
        'finished' => 'Finished',
        'withdrawn' => 'Withdrawn',
        'contested' => 'Stopped by the account holder',
        'refused' => 'Not agreed to',
        'expired' => 'Ran out',
    ],

    // Whether the person was told by a way that still reaches them, since the platform is shut to them now.
    'person_told' => [
        'sent_push' => 'Sent to their phone',
        'sent_email' => 'Sent by e-mail',
        'sent_push_email' => 'Sent to their phone and by e-mail',
        'on_its_way' => 'On its way',
        'not_taken' => 'It could not be sent.',
        'no_way' => 'None. No service that is connected here reaches them.',
        'call_them' => 'No notice has reached them outside the platform, and they cannot open it now. Call them on the number already on record. Say that their account is being recovered, and that they can stop it from the sign-in page.',
    ],

    'step' => [
        'admin.account_recovery_opened' => 'Opened',
        'admin.account_recovery_approved' => 'Agreed to by a second person',
        'admin.account_recovery_declined' => 'Not agreed to',
        'admin.account_recovery_link_made' => 'Link made',
        'admin.account_recovery_withdrawn' => 'Withdrawn',
        'admin.account_recovery_refused' => 'An attempt was turned away',
        'auth.account_recovery_begun' => 'Link used',
        'auth.account_recovery_finished' => 'New authenticator set up',
        'auth.account_recovery_contested' => 'Stopped by the account holder',
        'auth.account_recovery_expired' => 'Ran out',
        'auth.account_recovery_refused' => 'An attempt with the link was turned away',
    ],

    'problems' => [
        'nobody' => 'There is no such person.',
        'owner_decides' => 'Only the owner sets these times.',
        'yourself' => 'Nobody recovers their own account. Somebody else with this permission has to do it.',
        'account_off' => 'This account is turned off. Turn it on first.',
        'no_second_factor' => 'This account has no two-factor authentication, so there is nothing to recover. Set a new password for them if they forgot theirs.',
        'already_open' => 'A recovery of this account is already open.',
        'opened_too_often' => 'This account was recovered three times in the last seven days. Wait before opening another.',
        'you_opened_too_many' => 'You have opened ten recoveries in the last day. Wait before opening another.',
        'nobody_to_approve' => 'A second person has to agree to this, and nobody else can. Somebody besides you and the account holder needs this permission and two-factor authentication.',
        'owner_confirms_password' => 'The owner enters the password they have. It cannot be changed through a recovery.',
        'not_seen_on_the_telephone' => 'An identity document cannot be seen on a phone call. Choose another way of checking, or meet them.',
        'confirm_again' => 'Confirm again with your password and a new code. Each confirmation is good for one act.',
        'already_over' => 'This recovery is over.',
        'not_waiting' => 'This recovery is not waiting for an answer.',
        'only_who_opened_it' => 'Only whoever opened the recovery and checked the person can make the link.',
        'waits_for_second_person' => 'A second person has to agree first.',
        'takes_two_people_now' => 'Since the recovery was opened, this account has come to need a second person. Withdraw it and open it again, so that somebody else can agree.',
        'opener_left' => 'Whoever opened the recovery can no longer let anybody back in, so no link of it works. Withdraw it and open another.',
        'second_person_left' => 'Whoever agreed can no longer let anybody back in. Withdraw the recovery and open it again, so that somebody else can agree.',
        'being_used' => 'The link is being used right now. Wait until that is over, or withdraw the recovery.',
        'links_used_up' => 'Five links were made for this recovery, and that is the most there can be. Withdraw it and open another.',
        'too_early' => 'The link does not work yet.',
        'password_wrong' => 'That password is not correct.',
        'spoken_number_wrong' => 'These six digits do not go with this link. Check them with whoever gave it to you. After five wrong answers the link stops working.',
        'code_wrong' => 'That code is not correct. Check that the authenticator shows this account, and try the next code.',
        'not_permitted' => 'Your role does not include this.',
        'not_pending' => 'This has already been answered.',
        'digest_mismatch' => 'What you were shown has changed since. Read it again before you answer.',
        'needs_a_second_person' => 'Somebody other than whoever opened the recovery has to answer this.',
        'not_approved' => 'Nobody has agreed to this yet.',
        'expired' => 'The agreement has run out. Withdraw the recovery and open another.',
        'already_consumed' => 'The agreement was used already.',
        'approver_may_not_any_more' => 'Whoever approved this may not approve it any more. Ask for the approval again.',
    ],

    'notice' => [
        'opened' => [
            'yours' => ['title' => 'Your account is being recovered', 'body' => ':by opened a recovery of your account. You were signed out everywhere, and nobody can sign in until it is over. If you did not ask for this, stop it from the sign-in page.'],
            'others' => ['title' => 'An account recovery was opened', 'body' => ':by opened a recovery for :whose.'],
            'waiting' => ['title' => 'An account recovery needs a second person', 'body' => ':by opened a recovery for :whose. Somebody else has to agree before it goes on.'],
        ],
        'approved' => [
            'others' => ['title' => 'The recovery was agreed to', 'body' => 'You can make the link for :whose now.'],
        ],
        'begun' => [
            'yours' => ['title' => 'The link to your account was used', 'body' => 'Somebody used the link to recover your account and is setting up a new authenticator. If it is not you, stop it from the sign-in page.'],
            'others' => ['title' => 'A recovery link was used', 'body' => 'The link for :whose was used, and a new authenticator is being set up.'],
        ],
        'finished' => [
            'yours' => ['title' => 'Your account has a new authenticator', 'body' => 'The recovery is finished and your old recovery codes no longer work. If this was not you, tell whoever looks after the accounts at once.'],
            'others' => ['title' => 'An account recovery is finished', 'body' => ':whose has a new authenticator and new recovery codes.'],
        ],
        'withdrawn' => [
            'yours' => ['title' => 'The recovery of your account was withdrawn', 'body' => 'Your password and your authenticator are as they were.'],
            'others' => ['title' => 'An account recovery was withdrawn', 'body' => ':by withdrew the recovery of :whose.'],
        ],
        'contested' => [
            'yours' => ['title' => 'You stopped the recovery of your account', 'body' => 'Your password and your authenticator are as they were. Change your password if somebody else may know it.'],
            'others' => ['title' => 'An account holder stopped a recovery', 'body' => ':whose did not ask to be let back in. The recovery was opened by :opener. Find out who asked for it.'],
        ],
        'refused' => [
            'yours' => ['title' => 'The recovery of your account was not agreed to', 'body' => 'Your password and your authenticator are as they were.'],
            'others' => ['title' => 'An account recovery was not agreed to', 'body' => ':by did not agree to the recovery of :whose.'],
        ],
        'expired' => [
            'yours' => ['title' => 'The recovery of your account ran out', 'body' => 'Your password and your authenticator are as they were.'],
            'others' => ['title' => 'An account recovery ran out', 'body' => 'The recovery of :whose was not finished in time.'],
        ],
        'somebody' => 'Somebody',
    ],
];
