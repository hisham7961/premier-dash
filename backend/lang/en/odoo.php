<?php

declare(strict_types=1);

/*
 * The guided Odoo setup, in words.
 *
 * §13's P2 asks for "clear Arabic and English errors and status messages", and these are the status
 * half. Each step says what it is; each reason says what is standing in the way, in the terms the
 * owner would use rather than the column the answer came from.
 */
return [

    'setup' => [
        'state' => [
            'done' => 'Done',
            'waiting' => 'Next',
            'blocked' => 'Waiting on an earlier step',
        ],

        'step' => [
            'host_authorized' => 'Authorise the server address',
            'host_approved' => 'Approve that address for this account',
            'credential' => 'Install the API key',
            'database_name' => 'Database name, where one is needed',
            'connection_tested' => 'Test the connection',
            'capabilities' => 'Detect what this server offers',
            'read_only_verified' => 'Confirm read-only access',
            'companies_discovered' => 'Read the list of companies',
            'companies_selected' => 'Choose the companies to keep',
            'activated' => 'Switch from demo data to the live server',
            'synchronised' => 'First synchronisation',
        ],

        'reason' => [
            // Each of these is the *answer* to "why is this step not done". A reason a reader
            // cannot act on is a reason worth rewriting.
            'the_base_url_names_no_host' => 'This account has no server address yet.',
            'the_host_is_not_on_this_installations_list' => 'This installation has not been told it may reach that address. Authorise it here — no server file needs editing.',
            'nobody_has_approved_this_host_for_this_account' => 'The address is allowed on this installation, and nobody has approved it for this particular account. Both have to say yes before anything is read.',
            'no_api_key_is_installed' => 'No API key has been installed for this account.',
            'the_installed_key_has_expired' => 'The installed key has expired. Odoo 19 issues keys for at most three months; install a new one.',
            'a_database_name_is_set' => 'A database name is set and will be sent with each request.',
            'this_installation_needs_no_database_name' => 'No database name is needed. Most Odoo installations serve one database and do not ask for it.',
            'no_successful_live_call_has_been_made' => 'No live call has succeeded yet, so the server’s version is unknown.',
            'what_this_server_exposes_has_not_been_detected' => 'What this server offers, model by model, has not been read yet.',
            'read_only_access_has_not_been_confirmed_against_this_server' => 'Read-only access has not been confirmed against this server. This platform never writes to Odoo; what is checked here is that it can read what it needs.',
            'no_company_has_been_read_from_this_account' => 'No company has been read from this account yet.',
            'no_company_from_this_account_has_been_selected' => 'The companies are known and none has been selected. Nothing is kept until one is.',
            'this_account_is_still_reading_the_demo_dataset' => 'This account is still reading the demo dataset. Nothing you see from it is your own data.',
            'this_account_is_not_switched_on' => 'This account is set up and switched off.',
            'nothing_has_come_across_from_this_account_yet' => 'Nothing has come across from this account yet.',
            'a_step_before_this_one_is_not_done' => 'An earlier step has to be done first.',
        ],
    ],

];
