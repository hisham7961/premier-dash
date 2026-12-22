<?php

declare(strict_types=1);

/**
 * Forming a company, closing one, and asking a bank for an account: the steps, where each stands,
 * what shows it, and why something was refused.
 */
return [
    'not_saved' => 'Nothing was saved. This is what stands in the way.',
    'not_found' => 'No such record, or it is not one you can open.',

    'what_this_is' => 'This follows the work and forms or closes nothing by itself. A company exists when its registrar says so, and is gone when its registrar says so.',

    'problems' => [
        // What any record or decision can be refused for is worded in one place.
        ...(require __DIR__.'/legal_governance.php')['problems'],

        'this_company_is_already_formed' => 'This company is already registered.',
        'this_company_was_never_formed' => 'This company is only planned, so there is nothing to close.',
        'this_company_is_already_dissolved' => 'This company has already been dissolved.',
        'this_work_is_already_open' => 'This work is already open for the company.',
        'a_step_is_missing' => 'One of the steps left out is one this work cannot do without.',
        'the_work_is_closed' => 'This work has ended.',
        'the_step_is_finished' => 'This step is already finished. To change it, say what was wrong.',
        'this_step_is_what_the_work_is_for' => 'This step is what the work is for, so it cannot be left out.',
        'an_earlier_step_is_open' => 'A step before this one is not finished. Finish it, or say why it is not needed.',

        // What shows a step.
        'needs_a_paper' => 'Choose the document that shows it.',
        'needs_a_decision' => 'Choose the decision that shows it.',
        'needs_a_registration' => 'Choose the tax registration it led to.',
        'needs_an_open_account' => 'Choose the account the bank opened.',
        'that_is_not_a_tax_registration' => 'That is not a tax registration.',
        'that_registration_is_not_in_force' => 'That registration is not in force.',
        'the_registration_is_still_open' => 'This registration is still open with its authority. Record the day it ended, or say why it is left standing.',
        'the_bank_has_not_opened_it' => 'The bank has not opened this account.',

        // Asking a bank.
        'the_bank_has_answered' => 'This request has already ended. To ask again, make a new one.',
        'not_the_next_state' => 'The request cannot go there from where it is.',
        'nothing_is_decided_yet' => 'The bank has not decided, so there is no reason to keep yet.',

        // Who does it.
        'blocked_states_no_reason' => 'Say what is holding it up.',
        'the_person_has_no_active_account' => 'This person has no active account.',
        'the_person_may_not_read_legal_work' => 'This person cannot open legal records.',
        'the_person_does_not_reach_this_entity' => 'This person cannot open this company.',
        'the_person_is_from_outside' => 'This person is an outside adviser, and the steps stay with the company\'s own people.',
    ],

    'cases' => [
        'incorporation' => 'Forming the company',
        'dissolution' => 'Closing the company',
    ],

    'states' => [
        'open' => 'Under way',
        'finished' => 'Every step finished',
        'given_up' => 'Stopped',
    ],

    'steps' => [
        'name_reservation' => 'Name reserved',
        'constitutional_documents' => 'Memorandum and articles',
        'capital_deposit' => 'Capital deposited',
        'commercial_registration' => 'Entered in the commercial register',
        'licence' => 'Licence issued',
        'tax_registration' => 'Registered for tax',
        'bank_opening' => 'Bank account opened',
        'resolution_to_liquidate' => 'Decision to close the company',
        'liquidator_appointment' => 'Liquidator appointed',
        'creditor_clearance' => 'Creditors settled',
        'tax_clearance' => 'Tax cleared',
        'deregistration' => 'Registration ended',
        'final_deregistration' => 'Removed from the commercial register',
    ],

    'status' => [
        'waiting' => 'Not started',
        'in_progress' => 'Under way',
        'blocked' => 'Held up',
        'awaiting_proof' => 'Done, and nothing here shows it yet',
        'refused' => 'Refused',
        'done' => 'Done',
        'not_needed' => 'Not needed',
    ],

    'proof' => [
        'paper' => 'A document that shows it was done',
        'decision' => 'The decision on record',
        'registered_decision' => 'The decision, registered by its authority, with the document that says so',
        'registration' => 'A tax registration in force',
        'ended_registration' => 'The registration ended by its authority, with the document that says so',
        'open_account' => 'The account the bank opened',
    ],

    'bank' => [
        'requested' => 'Asked for',
        'in_review' => 'With the bank',
        'opened' => 'Opened',
        'refused' => 'Refused',
        'withdrawn' => 'No longer asked for',
    ],
];
