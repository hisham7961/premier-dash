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

    // What removing an account would take with it, said before anybody types a password.
    'removal' => [
        'keep' => 'Disable this connection. Nothing is read from Odoo for it again and every mirrored row stays where it is. The connection row cannot be removed while its rows remain: it is what records which Odoo account they came from.',
        'purge_first' => 'Purge the data first, then delete the connection. Both steps need your password and the connection name typed back.',
        'empty' => 'This connection holds nothing. It can be deleted directly.',
        'still_holds' => 'This connection still holds mirrored rows (:count). Disable it to keep them, or purge its data first.',
        'work_too' => 'Purging also deletes work that is yours, not Odoo\'s: :what. None of it can be re-read from Odoo.',
        'work' => [
            'sales_targets' => 'sales targets',
            'inventory_thresholds' => 'stock limits',
            'notification_rules' => 'alert settings',
            'company_tax_settings' => 'tax settings',
            'tax_category_assignments' => 'tax categories',
            'user_company_access' => 'who may open each company',
            'company_business_activities' => 'business activities',
        ],
        'links' => 'This connection is named by legal company links (:count). Purging removes them with the companies they point at, and Odoo cannot restore what it never held:without. The legal entities themselves are kept; only their route to this account\'s books is lost.',
        'links_without' => '; :names would be left with no company at all',
        'links_first' => 'This connection is still named by live legal company links (:count):without. End them in the Legal & Compliance Center, or purge this connection\'s data, which removes them along with the companies they point at.',
        'links_first_without' => ', and :names would be left with no company at all',
        'legal_records' => 'Records that are kept rest on the rows of \':name\' and would lose what they are about: :what. They are kept, so its data cannot be purged. Disable the connection instead: nothing is read from Odoo for it again, and every row stays where it is.',
    ],

    'protocol_pairing_impossible' => 'That Odoo version does not have that endpoint, so every call would answer 404. Choose a protocol the version has, or correct the version.',
    'protocol_needs_more' => 'That protocol needs more than a key. JSON-RPC and XML-RPC authenticate with the database name, a login and the key together, so all three have to be set before the account can speak either.',

    // What each protocol did when the server was asked which ones it speaks.
    'protocol_answer' => [
        'answers' => 'It answers, and this account can be read over it.',
        'not_there' => 'Odoo :series does not have it.',
        'not_there_unnamed' => 'The version of this Odoo does not have it.',
        'not_asked' => 'Not asked. To sign in it needs :what, which this account does not have on record.',
        'same_address' => 'Not asked. The address did not answer, and it is the same one for every protocol.',
        'and' => ' and ',
        'needs' => [
            'api_key' => 'an API key',
            'database_name' => 'the name of the database',
            'auth_login' => 'a login',
        ],
    ],

    // When a key ends, by the version of the Odoo that issues it, and where a user makes one there.
    'key' => [
        'has_an_end' => 'Odoo :series gives the keys of ordinary users an end date, at most :days days ahead unless an administrator of Odoo allows more. It stands beside the key in Odoo.',
        'has_no_end' => 'Keys of Odoo :series have no end date, so none is asked for.',
        'depends_on_the_version' => 'From version 18.0 on, Odoo gives keys an end date, which stands beside the key in Odoo. Older versions give none.',
        'made' => 'The user the key belongs to makes it in Odoo, in their own preferences: under :page, with :button.',
        'made_reading_pressed' => 'The user the key belongs to makes it in Odoo, in their own preferences: under :page, with :reads. Such a key can only read, which is all this platform does.',
        'made_reading_ticked' => 'The user the key belongs to makes it in Odoo, in their own preferences: under :page, with :button. Tick :reads there. Such a key can only read, which is all this platform does.',
        'one_of_the_two' => 'Enter the day on which this key ends, as Odoo shows it, or say that Odoo shows none.',
        'further_ahead_than_usual' => 'That is more than :days days ahead. A key of an ordinary user lasts no longer than that unless an administrator of Odoo allows more. If Odoo shows this day for the key, confirm it.',
        'has_no_end_by_its_server' => 'This server says it is Odoo :series, and keys of that version have no end date. Leave the date out.',
        'has_no_end_by_the_version_entered' => 'Version :series is entered for this account, and keys of that version have no end date. Leave the date out, or correct the version.',
    ],

    // What the connection test says beside its answer.
    'test' => [
        'answered_by_the_demo' => 'No API key is installed for this account, so the demo data answered. Your Odoo server was not contacted.',
        'moved' => 'This Odoo does not have :from, so the account is now read over :to.',
        'reading' => 'Odoo answered. Its companies and what this account\'s user may do are being read now, which takes a minute or two.',
        'unfinished' => 'What should have been read after the last test has not arrived. Check that the background work of this platform is running, then test the connection again.',
    ],

    // Who says yes to an address for the whole installation, for whoever looks at one account.
    'installation_allows' => [
        'person' => ':name has authorised this address for the installation.',
        'person_unnamed' => 'This address was authorised for the installation by somebody whose account is gone.',
        'server' => 'The settings of the server itself allow this address (ODOO_ALLOWED_HOSTS). Nobody has authorised it here by name.',
        'nobody' => 'Nobody has authorised this address for the installation. Until somebody does, nothing is sent to it.',
        'not_this_port' => 'This host is authorised for the installation, but nobody has allowed port :port on it. Until somebody does, nothing is sent to it.',
        'still_the_server' => 'Withdrawn here. The settings of the server still allow this address (ODOO_ALLOWED_HOSTS), so it goes on being read until it is taken out there as well.',
        'but_not_its_ports' => 'What was allowed with it here is closed: :ports.',
        'port_still_the_server' => 'Withdrawn here. The settings of the server open port :port for every host (ODOO_ALLOWED_PORTS), so it stays open until it is taken out there as well.',
    ],

    // Why a port is not put on the list, or not taken off it.
    'port_refused' => [
        'said_twice' => 'The address names port :other and the field beside it port :port. Leave out the one that is not meant.',
        'no_such_port' => 'There is no port :port. A port is a number from 1 to 65535.',
        'another_service' => 'Port :port belongs to another service, and no browser opens it. Odoo is a website, so it does not answer there. Look at the address with which this Odoo opens in a browser.',
        'not_encrypted' => 'This address begins with http, so what answers on port :port is not encrypted. The platform reads an Odoo over https only. Whoever runs this Odoo knows its https address.',
        'set_on_the_server' => 'The settings of the server open port :port for every host (ODOO_ALLOWED_PORTS). It cannot be closed from here.',
        'not_allowed_here' => 'Port :port is not allowed on this host, so there is nothing to withdraw.',
    ],

    'setup' => [
        // Said over the steps of an account that was being read before the last upgrade.
        'carried_over' => 'This account was read before the last upgrade and goes on being read. What is still open below does not stop it: the platform asks for it by itself with the next readings. It stops only if Odoo refuses the account.',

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
            'capabilities_verified' => 'Prove it can read what a synchronisation needs',
            'capabilities' => 'Detect what this server offers',
            'read_only_verified' => 'Confirm read-only access',
            'companies_discovered' => 'Read the list of companies',
            'companies_selected' => 'Choose which companies appear here',
            'activated' => 'Switch from demo data to the live server',
            'synchronised' => 'First synchronisation',
        ],

        'reason' => [
            // Each of these is the *answer* to "why is this step not done". A reason a reader
            // cannot act on is a reason worth rewriting.
            'the_base_url_names_no_host' => 'This account has no server address yet.',
            'somebody_authorised_this_host_here' => 'Somebody has authorised this address for the installation by name.',
            'the_server_itself_allows_this_host' => 'The settings of the server itself allow this address. Nobody has authorised it here by name.',
            'somebody_opened_this_address_inside_the_network' => 'Somebody opened this address inside the network for this account.',
            'this_address_inside_the_network_is_not_open_yet' => 'This address inside the network was asked for and is not open yet. It has to be approved, tested and opened below.',
            'the_host_is_not_on_this_installations_list' => 'This installation has not been told it may reach that address. Authorise it on the Odoo accounts page. No file on the server needs editing.',
            'the_port_is_not_allowed_on_this_host' => 'This installation may reach that host, but not the port in this account\'s address. Allow the port with the host on the Odoo accounts page. No file on the server needs editing.',
            'nobody_has_approved_this_host_for_this_account' => 'The address is allowed on this installation, and nobody has approved it for this particular account. Both have to say yes before anything is read.',
            'no_api_key_is_installed' => 'No API key has been installed for this account.',
            'the_installed_key_has_expired' => 'The installed key has ended. Its user makes a new one in Odoo, and it is installed here.',
            'this_odoo_signs_in_with_a_login' => 'This version of Odoo is read with the login of the user the key belongs to, and none is on record. Give it under Protocol and version.',
            'a_database_name_is_set' => 'A database name is set and will be sent with each request.',
            'this_odoo_signs_in_with_a_database_name' => 'This version of Odoo is read with the name of its database, and none is on record. Enter it in this account\'s settings.',
            'this_installation_needs_no_database_name' => 'No database name is needed. Most Odoo installations serve one database and do not ask for it.',
            'no_successful_live_call_has_been_made' => 'No test of this connection has succeeded yet.',
            'what_this_server_exposes_has_not_been_detected' => 'What this server offers, model by model, has not been read yet.',
            'read_only_access_has_not_been_confirmed_against_this_server' => 'Odoo has not said yet what this account\'s user may do. Test the connection: the answer is read right after it.',
            'the_odoo_user_may_change_records' => 'The Odoo user of this account may change records. This platform changes nothing in Odoo, but anybody who had the key could. Take the rights to write, create and delete away from that user in Odoo, then test the connection again.',
            'the_odoo_user_may_not_read_what_is_needed' => 'The Odoo user of this account may not read some of what a synchronisation needs. Give that user the right to read it in Odoo, then test the connection again.',
            'odoo_did_not_say_what_this_user_may_do' => 'For some kinds of record, Odoo did not say what this account\'s user may do. Test the connection again. If it stays so, somebody who manages this Odoo has to look at that user\'s rights.',
            'no_company_has_been_read_from_this_account' => 'No company has been read from this account yet.',
            'no_company_from_this_account_has_been_selected' => 'The companies are known and none of them is shown here, so no page has anything of this account. Choose at least one.',
            'this_account_is_still_reading_the_demo_dataset' => 'This account is still reading the demo dataset. Nothing you see from it is your own data.',
            'this_account_is_not_switched_on' => 'This account is set up and switched off.',
            'nothing_has_come_across_from_this_account_yet' => 'Nothing has come across from this account yet.',
            'server_reachable' => 'The server has not answered at this address, so nothing below has been established. Test the connection.',
            'authentication' => 'Odoo would not authenticate this account, so nothing below has been established. The connection test says what it answered and where to go next.',
            'field_discovery' => 'Odoo has not described a single model for this account, so a synchronisation has no field map to request anything with. Test the connection to see what it answered instead.',
            'company_access' => 'No company has been read from this account, so there is nothing for a synchronisation to be scoped to. Test the connection.',
            'data_access' => 'Not one record has been read from this account. A synchronisation would ask thirty times and be refused thirty times; test the connection and fix what it reports.',
            'the_connection_has_not_been_probed' => 'Nobody has tested this connection yet, so it has not been shown able to do anything. Test it before the first synchronisation: thirty datasets failing is one problem told thirty times.',
            'a_step_before_this_one_is_not_done' => 'An earlier step has to be done first.',
        ],
    ],

    // What each dataset of a synchronisation is called, in the words of its page.
    'dataset' => [
        'companies' => 'Companies',
        'currencies' => 'Currencies',
        'currency_rates' => 'Exchange rates',
        'accounts' => 'Chart of accounts',
        'journals' => 'Journals',
        'tax_groups' => 'Tax groups',
        'taxes' => 'Taxes',
        'fiscal_positions' => 'Fiscal positions',
        'partners' => 'Customers and suppliers',
        'units_of_measure' => 'Units of measure',
        'product_categories' => 'Product categories',
        'products' => 'Products',
        'subscription_plans' => 'Subscription plans',
        'warehouses' => 'Warehouses',
        'locations' => 'Stock locations',
        'lots' => 'Batches',
        'sales_orders' => 'Sales orders',
        'sales_order_lines' => 'Sales order lines',
        'purchase_orders' => 'Purchase orders',
        'purchase_order_lines' => 'Purchase order lines',
        'invoices' => 'Invoices and bills',
        'accounting_entries' => 'Journal entries',
        'ledger_lines' => 'Ledger lines',
        'invoice_items' => 'Invoice lines',
        'invoice_taxes' => 'Invoice tax lines',
        'payments' => 'Payments',
        'reconciliations' => 'Reconciliations',
        'shipments' => 'Deliveries and receipts',
        'stock_moves' => 'Stock moves',
        'quants' => 'Stock on hand',
        'bank_statements' => 'Bank statements',
        'bank_statement_lines' => 'Bank statement lines',
        'document_papers' => 'Files attached to documents',
    ],

    // Alerts that wait for an account, for whoever would have been told.
    'waiting' => [
        'arriving' => 'Alerts about :companies begin when their books have arrived from Odoo. :arrived of :datasets datasets are here.',
        'lacking' => 'These alerts about :companies are not sent, because Odoo does not give what they are worked out from: :lacking.',
    ],

    // A synchronisation or a comparison somebody asked for and that was not started.
    'refused' => [
        'setup_incomplete' => 'Nothing was read from :account. :reason',
        'comparison_running' => 'A comparison of :account is already running. It goes on from where it stopped, so wait for it to end.',
        'being_read' => ':account is being read right now. A comparison begun now would compare books that are still being written.',
    ],

    // An Odoo inside the company's own network.
    'private' => [
        'not_saved' => 'Nothing was changed.',
        'refused' => [
            'private_destination_off' => 'The server does not allow the address of [:host] inside the network, or no longer does. Nothing was sent.',
            'private_destination_not_approved' => 'The address of [:host] inside the network was asked for and is not open yet. Nothing was sent.',
            'private_destination_changed' => '[:host] leads to another address than the one that was approved. Nothing was sent.',
            'private_destination_revoked' => 'The way to [:host] inside the network was closed or has run out. Nothing was sent.',
        ],
        'ranges' => [
            'not_a_range' => 'This cannot be read as a range. Write it like 10.20.30.0/28, or 10.20.30.15/32 for one address.',
            'too_wide' => 'This names more than 256 addresses. Write a range of /24 or smaller, or /120 or smaller for IPv6.',
            'not_a_private_range' => 'This is not a range that company networks are numbered from.',
            'holds_what_is_never_reached' => 'An address in this range answers cloud servers about themselves and is never reached. Write a smaller range.',
        ],
        'test' => [
            'passed' => 'Odoo answered at this address with a certificate that is trusted.',
            'no_odoo_there' => 'Something answered at this address, and it was not an Odoo.',
        ],
        'problems' => [
            'switched_off' => 'The server does not allow an address inside a private network. Whoever runs the server sets that in its settings file; no page can.',
            'another_host' => 'That is not the host in the address of this account. Correct the address of the account first.',
            'another_request' => 'This request was replaced or the address of the account has changed. Read it again before you decide.',
            'closed_already' => 'Nothing is open here any more. Ask for the address again.',
            'already_approved' => 'This request has been approved already.',
            'already_open' => 'This address is open already.',
            'not_approved' => 'Nobody has approved this address yet.',
            'not_tested' => 'Test the connection first. A test that passed counts for 24 hours.',
            'asked_for_it_yourself' => 'You asked for this address, so somebody else who may approve it decides.',
            'not_https' => 'The address has to begin with https and carry no name or password.',
            'host_is_no_name' => 'Give the account a full host name with a dot, like erp.company.example. A certificate is checked against that name.',
            'port_of_another_service' => 'This port belongs to databases, remote administration or another service. An Odoo is not there.',
            'leads_nowhere' => 'This server finds no address for that name. Its name service, or its hosts file, has to know it.',
            'leads_to_another_address' => 'The name leads to an address that is not among the ones you named. Every address it leads to has to be named.',
            'outside_the_servers_ranges' => 'The address lies outside the ranges the server allows.',
            'not_of_a_company' => 'This address is this machine itself, a public one, or another kind that is never opened here.',
            'metadata' => 'This address answers cloud servers about themselves. It is never reached.',
            'this_server' => 'This address is the server the platform runs on. It is never reached.',
            'beside_this_server' => 'This address stands in the network of the platform\'s own services. Whoever runs the server can name it alone, with /32 or /128, where an Odoo or a gateway stands there.',
            'own_service' => 'A service of the platform itself answers at this address. It is never reached.',
            'certificate_is_a_private_key' => 'What you pasted holds a private key. It was not kept. Paste the certificate alone, and treat that key as known to others.',
            'certificate_is_unreadable' => 'No certificate could be read. Paste it whole, with the lines that begin and end it.',
            'certificate_has_ended' => 'This certificate has ended. Paste the one that is in use.',
            'certificate_is_a_chain' => 'Paste either the certificate of the server alone or that of your own authority, not both.',
            'certificate_names_another_host' => 'This certificate is not for the host of this account.',
            'dns_failure' => 'This server finds no address for that name any more. Nothing was opened.',
            'private_destination_off' => 'The server no longer allows this address. Nothing was opened.',
            'private_destination_changed' => 'The name leads to another address than the one that was approved. Ask again with the new one.',
            'private_destination_revoked' => 'Nothing is open here any more. Ask for the address again.',
            'private_destination_not_approved' => 'Nobody has approved this address yet.',
        ],
    ],

    'failure' => [
        /*
         * One entry per category `App\\Domain\\Sync\\SyncFailure` can report. `title` says what
         * happened; `fix` says what to do about it, and says "nothing to do" where that is the
         * truth rather than inventing a step. Neither names a host, a database, a key or anything
         * Odoo said about a record: the particulars travel in the sanitised fields beside these.
         */
        'not_configured' => [
            'title' => 'This account has no API key',
            'fix' => 'Install an API key for this account. Nothing can be read until one is in place, and the key belongs to this account alone — the other accounts\' keys are never used for it.',
        ],
        'unsafe_host' => [
            'title' => 'The server address is not authorised on this installation',
            'fix' => 'Authorise that address in the Odoo accounts screen, with its port where it names one. This installation only reaches addresses somebody has put on its list, which is what stops a mistyped or substituted address being contacted at all.',
        ],
        'host_not_approved' => [
            'title' => 'The address is not approved for this account',
            'fix' => 'Approve the address for this particular account. Being allowed on the installation and being approved for an account are two separate yeses, so that an address added for one account is not quietly reachable by another.',
        ],
        'address_not_public' => [
            'title' => 'The server address leads into a private network',
            'fix' => 'Give the address at which this Odoo can be reached from the internet. Where it stands inside your own network, the server can allow one such address for one account, which is then asked for and approved under Odoo inside your own network. Nothing was sent.',
        ],
        'private_destination_off' => [
            'title' => 'The server does not allow this address inside the network',
            'fix' => 'Whoever runs the server allows it in the settings file of the server, by a switch and by naming where such an address may lie. No page can do it. Nothing was sent.',
        ],
        'private_destination_not_approved' => [
            'title' => 'This address inside the network is not open yet',
            'fix' => 'It was asked for. On the page of this account it has to be approved, tested and opened. Nothing was sent.',
        ],
        'private_destination_changed' => [
            'title' => 'The server moved to another address inside the network',
            'fix' => 'The name leads to an address nobody approved. Give the server a fixed address, or ask for the new one and have it approved. It is never followed by itself. Nothing was sent.',
        ],
        'private_destination_revoked' => [
            'title' => 'The way to this address inside the network is closed',
            'fix' => 'Somebody closed it, or its time ran out. Ask for the address again on the page of this account. An address on the internet is authorised as a host instead. Nothing was sent.',
        ],
        'forbidden_method' => [
            'title' => 'This platform refused to send that request',
            'fix' => 'Nothing to do on the server. The request was stopped here because it is not a read, and this platform never writes to Odoo. Report it: a read-only integration asking for anything else is a fault in this platform.',
        ],
        'circuit_open' => [
            'title' => 'Calls to this account are paused after repeated failures',
            'fix' => 'Wait. After several failures in a row this platform stops calling an account for a while, so a server that is struggling is not hammered. It resumes by itself. Look at the failure before this one — that is the real cause; this is its consequence.',
        ],
        'dns_failure' => [
            'title' => 'The server address could not be resolved',
            'fix' => 'Check the address for a typo, then check that the name still exists. Nothing answered because nothing was found to ask: no connection was made and no credential was sent.',
        ],
        'tls_failure' => [
            'title' => 'The server\'s certificate could not be verified',
            'fix' => 'Check that the address is the one your Odoo really serves, and that any proxy in front of it presents a valid certificate. This platform will not continue over a connection it cannot verify, because an unverified connection is one somebody can read.',
        ],
        'connection_refused' => [
            'title' => 'The server refused the connection',
            'fix' => 'The address resolved and nothing was listening. If your Odoo is behind a firewall or a maintenance page, this is what it looks like from here. Try again once it is up.',
        ],
        'timeout' => [
            'title' => 'The server did not answer in time',
            'fix' => 'Try again. A single slow answer is usually load at the other end. If every attempt times out, the account\'s timeout may be too short for the amount of history being read — raise it, or read a smaller window first.',
        ],
        'network_failure' => [
            'title' => 'The connection failed on the way',
            'fix' => 'Try again. Something between here and Odoo dropped the connection. If it keeps happening at the same point, it is worth asking whoever runs the network in between.',
        ],
        'auth' => [
            'title' => 'Odoo did not accept the API key',
            'fix' => 'Install a current API key for this account. A key that has been revoked, has expired or belongs to another database is refused in exactly this way. Since version 18 a key of an ordinary user of Odoo lasts at most 90 days, unless somebody there allowed more. Over the two older protocols the login is checked together with the key, so check the login of this account as well.',
        ],
        'database_unknown' => [
            'title' => 'Odoo does not know the database name sent with the request',
            'fix' => 'Correct the database name on this account, or clear it. Most installations serve a single database and need no name at all; sending the wrong one is refused before any data is read.',
        ],
        'permission' => [
            'title' => 'The integration user may not read what was asked for',
            'fix' => 'Grant the Odoo user read access to that model, or switch the feature off. Read access is all this platform ever asks for; it writes nothing.',
        ],
        'company_scope' => [
            'title' => 'The integration user may not read that company',
            'fix' => 'Add the company to the Odoo user\'s allowed companies, or deselect it here. This is a company permission in Odoo and not a model permission — a model the user can read is still refused for a company they cannot.',
        ],
        'rate_limit' => [
            'title' => 'Odoo asked for fewer requests',
            'fix' => 'Nothing to do. This platform waits as long as Odoo asked and then continues. If it happens on every run, lower the number of records read per page for this account.',
        ],
        'server_busy' => [
            'title' => 'Odoo was busy and asked to be asked again',
            'fix' => 'Nothing to do. A record was locked or the server was under load. The next run reads the same window again and nothing between is skipped.',
        ],
        'server_unavailable' => [
            'title' => 'Something in front of Odoo answered instead of Odoo',
            'fix' => 'Try again. A gateway, a load balancer or a maintenance page answered, so Odoo itself never saw the request. If it persists, your Odoo is down rather than refusing.',
        ],
        'unavailable' => [
            'title' => 'Odoo could not be reached',
            'fix' => 'Try again, and check that the server is up. Nothing was read, nothing was written, and the mirror is exactly as it was.',
        ],
        'redirect_to_login' => [
            'title' => 'Odoo redirected to its login page',
            'fix' => 'Issue an API key from THIS database and paste it in. On Odoo Online a key belongs to one user in one database, so a key minted on another database authenticates nothing here — which is exactly what Odoo is saying by sending the login page. The server address and the database are not the problem. Nothing was read.',
        ],
        'redirect_to_database_selector' => [
            'title' => 'Odoo asked which database to use',
            'fix' => 'Put the database name in this account\'s settings. The server hosts more than one database and this request named none, so Odoo answered with its database selector rather than with data. The API key is not the problem and reissuing it will change nothing. Nothing was read.',
        ],
        'redirect_to_another_host' => [
            'title' => 'Something in front of Odoo answered',
            'fix' => 'Check what sits in front of this address: a sign-on portal, a CDN or a maintenance page redirected the request to a different host, so Odoo itself never saw it. This platform does not follow a redirect off the host you authorised, and will not send your key to one. The key and the database are both beside the point until that is dealt with. Nothing was read.',
        ],
        'redirect_elsewhere' => [
            'title' => 'Odoo sent a redirect instead of an answer',
            'fix' => 'Check the server address and install a current API key for this account. The redirect did not point at a login page, a database selector or another host, so this platform will not guess which of those it meant. Nothing was read and nothing is assumed from it.',
        ],
        'redirect_without_a_destination' => [
            'title' => 'A redirect with nowhere to go',
            'fix' => 'Check the server address for this account. A redirect with no destination is not something a working Odoo sends, so whatever is answering on this address is not Odoo. Nothing was read.',
        ],
        'redirected' => [
            'title' => 'Odoo sent a redirect instead of an answer',
            'fix' => 'Install a current API key for this account, and check the server address. An Odoo Online database answers a request it will not authenticate by redirecting to its login page, which is what this is; a proxy in front of Odoo answering instead of Odoo is the other cause. Nothing was read and nothing is assumed from it.',
        ],
        'jsonrpc_envelope' => [
            'title' => 'Odoo answered in the other protocol',
            'fix' => 'Check the server address for this account: it should be the database\'s own address, with no path and no gateway in front rewriting it. This platform posts to /json/2/, whose reply is the result itself, and what came back was a JSON-RPC envelope — the shape of the older /jsonrpc endpoint. Nothing was read, and an empty page was not invented in its place.',
        ],
        'not_a_jsonrpc_reply' => [
            'title' => 'What answered does not speak JSON-RPC',
            'fix' => 'Check the server address of this account, then the protocol. The address should be the one your Odoo answers at, without a path. If it is right, choose another protocol for this account. Nothing was read.',
        ],
        'not_an_xmlrpc_reply' => [
            'title' => 'What answered does not speak XML-RPC',
            'fix' => 'Check the server address of this account, then the protocol. The address should be the one your Odoo answers at, without a path. If it is right, choose another protocol for this account. Nothing was read.',
        ],
        'not_a_field_map' => [
            'title' => 'Odoo answered, with something that is not a field map',
            'fix' => 'Report it with the message and the stage beside this. The server replied to a request for a model\'s fields with a shape this platform does not recognise, and nothing about the model is assumed from it — an empty field map would say Odoo had answered and said nothing, which is a different and untrue thing.',
        ],
        'not_a_count' => [
            'title' => 'Odoo answered, with something that is not a number',
            'fix' => 'Report it with the message and the stage beside this. How many records there are is not known, and it is not nought: reading one as the other is how a connection can look healthy while nothing has been read.',
        ],
        'not_a_page' => [
            'title' => 'Odoo answered, with something that is not a page of records',
            'fix' => 'Report it with the message and the stage beside this. What the model holds is not known, and it is not nothing — an empty page in its place would be a page of records this platform invented.',
        ],
        'endpoint_missing' => [
            'title' => 'Nothing at this address knew the request',
            'fix' => 'Check three settings of this account, in this order. The server address. The database name, because an Odoo that has no database of that name can answer in just this way. The version, because Odoo before 19 has no JSON-2 and is read over one of the two older protocols. An app that is not installed is no reason for this: it is left out and not reported as an error.',
        ],
        'protocol_not_there' => [
            'title' => 'The version of this Odoo does not have the protocol it was asked in',
            'fix' => 'Open Protocol and version on this account, give the login of the user the key belongs to, and let the platform ask the server. Odoo before 19 has no JSON-2. It is read over one of the two older protocols, which sign in with that login and the name of the database besides the key. Nothing was read.',
        ],
        'invalid_field' => [
            'title' => 'Odoo does not have a field this platform asked for',
            'fix' => 'Re-read what the server offers, which rewrites the field map for this account. Odoo renames and removes fields between versions, and the map is per account for exactly that reason.',
        ],
        'invalid_order' => [
            'title' => 'Odoo refused the sort order of the request',
            'fix' => 'Report it. The order is this platform\'s own and does not depend on your data, so a refusal here is a fault in this platform rather than in the account.',
        ],
        'invalid_domain' => [
            'title' => 'Odoo refused the filter of the request',
            'fix' => 'Report it. The filter is this platform\'s own and does not depend on your data, so a refusal here is a fault in this platform rather than in the account.',
        ],
        'odoo_orm_error' => [
            'title' => 'Odoo refused the request as malformed',
            'fix' => 'Re-read what the server offers, then try again. If it continues, report it with the sanitised message beside this: the request is being refused for a reason Odoo has stated and this platform has not yet learned.',
        ],
        'odoo_server_error' => [
            'title' => 'Odoo answered with an error of its own',
            'fix' => 'Look at the sanitised message beside this, and at your Odoo\'s own log for the same moment. The request reached Odoo and Odoo decided against it, so the answer is at that end.',
        ],
        'odoo_error' => [
            'title' => 'Odoo refused the request with an error of its own',
            'fix' => 'Look at the message beside this, and at the log of your Odoo for the same moment. The request reached Odoo and Odoo decided against it. The next synchronisation asks again.',
        ],
        'capability_empty' => [
            'title' => 'Odoo described no field of this kind of record',
            'fix' => 'Test the connection again. If it stays so, look in Odoo at what this account\'s user may see: a user who is shown no field at all has no access to that kind of record.',
        ],
        'missing_required_fields' => [
            'title' => 'This Odoo lacks fields this platform cannot do without',
            'fix' => 'Test the connection again, which reads the fields anew. If they are still missing, this version of Odoo or its installed apps do not have them, and this kind of record is not copied from this account. The message beside this names them.',
        ],
        'invalid_domain_field' => [
            'title' => 'This Odoo lacks a field this platform filters by',
            'fix' => 'Test the connection again, which reads the fields anew. If the field is still missing, report it with the message beside this: this version of Odoo keeps the information elsewhere.',
        ],
        'invalid_order_field' => [
            'title' => 'This Odoo lacks a field this platform sorts by',
            'fix' => 'Test the connection again, which reads the fields anew. If the field is still missing, report it with the message beside this: this version of Odoo keeps the information elsewhere.',
        ],
        'mapping' => [
            'title' => 'A record Odoo returned could not be stored',
            'fix' => 'Nothing on the server. A record came across in a shape this platform did not expect; it is recorded with the record\'s id and nothing else in the dataset is affected. Report it — the other records of that dataset are already stored.',
        ],
        'internal_error' => [
            'title' => 'This platform failed while reading, not Odoo',
            'fix' => 'Report it with the message and the stage beside this. The request did not fail at Odoo\'s end — something here threw while talking to it or while storing what came back — so there is nothing to change on the server, and retrying will not help. Nothing was written and the mirror is exactly as it was.',
        ],
        'unencodable_argument' => [
            'title' => 'This platform could not put the request into words Odoo reads',
            'fix' => 'Report it with the message beside this. The request was stopped here and nothing was sent, so there is nothing to change on the server or in this account.',
        ],
        'mirror_write_failed' => [
            'title' => 'A record could not be stored here',
            'fix' => 'Try again. Odoo answered and this platform could not write what it said into its own database — usually a lock or a moment of contention. Nothing is lost: the next run reads the same window again and nothing between is skipped.',
        ],
        'unknown' => [
            'title' => 'The cause of this failure has not been classified',
            'fix' => 'Look at the sanitised message and the stage beside this. A failure with no category is one this platform has not seen before, and it is reported as unclassified rather than guessed at.',
        ],
    ],

];
