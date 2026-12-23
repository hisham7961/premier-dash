<?php

declare(strict_types=1);

/*
 * The parts of the compliance center: what each is called, which are on, and what each stands on.
 * The names are those of the two clients' menus, and `CapabilityRegisterTest` holds them together.
 */
return [
    'not_turned_on' => ':part is not turned on here. What was recorded in it is kept, and somebody who manages the center’s settings can turn it on.',
    'not_turned_on_for' => ':part is not turned on for :name. What was recorded in it is kept, and somebody who manages the center’s settings can turn it on.',
    'takes_nothing_new' => ':part is turned off here. What is on it can still be read, and what was paid or ended can still be recorded. Nothing new is begun on it until somebody who manages the center’s settings turns it on.',
    'takes_nothing_new_for' => ':part is turned off for :name. What is on it can still be read, and what was paid or ended can still be recorded. Nothing new is begun on it until somebody who manages the center’s settings turns it on.',

    'not_saved' => 'Nothing was changed.',
    'not_found' => 'That company was not found.',

    'problems' => [
        'unknown_part' => 'There is no such part of the center.',
        'always_on' => 'Other parts stand on this one, so it is always on.',
        'unknown_place' => 'That place is not on record.',
        'an_entity_or_a_place' => 'Choose one company or one place, not both.',
        'no_reason' => 'Say why it is turned off, in a sentence. Whoever opens the register later reads it.',
        'may_not_see_what_stays' => 'Turning a tax register off takes being able to see what stays owed on it. Ask somebody who can see amounts of tax.',
        'a_change_is_already_waiting' => 'A change of this is already waiting for approval. It has to be decided or taken back first.',
        'changed_since_it_was_asked' => 'What it would replace has changed since this was asked for. Refuse it and ask again.',
    ],

    // A register that is off and is still read.
    'resting' => [
        'as_before' => 'What is recorded here stays owed until it is paid, reversed, cancelled or settled another way. What is not recorded goes on being estimated.',
        'without_estimates' => 'What is recorded here stays owed until it is paid, reversed, cancelled or settled another way. A period that begins after it was turned off is not estimated for a tax whose registration is on record as ended.',
    ],
    'decided_for' => [
        'entity' => 'This company',
        'place' => 'A place',
        'installation' => 'Every company',
    ],
    'act' => [
        'turned_on' => 'Turned on',
        'turned_off' => 'Turned off',
        'left_to_the_rest' => 'Left to what holds for the others',
    ],

    // Read before a register is turned off.
    'stays' => [
        'kept' => 'Nothing below leaves the tax records, the statements or the cash forecast when the register is turned off. Each stays until it is paid, or until a document records that it was reversed, cancelled or settled another way.',
        'law' => 'Whether a tax is due is for the law and the authority to say. Turning a register off says nothing about it.',
        'whom' => 'Only companies you can open are listed. The decision holds for the others as well.',
        'one' => 'The decision is about this company only.',
        'estimates' => 'Estimates can stop only for a tax whose registration is on record as ended, and only for periods that begin after today.',
        'nobody' => 'None of the companies you can open is reached by this decision.',
    ],

    'name' => [
        'overview' => 'Control tower',
        'status' => 'Compliance status',
        'discovery' => 'What applies',
        'entities' => 'Entities',
        'governance' => 'Governance',
        'onboarding' => 'Add a company',
        'jurisdictions' => 'Countries & places',
        'rules' => 'Rules',
        'sources' => 'Official sources',
        'taxPosition' => 'Tax position',
        'otherTaxes' => 'Other taxes',
        'taxLedger' => 'Tax ledger',
        'taxRegistrations' => 'Tax registrations',
        'thresholds' => 'Registration limits',
        'filings' => 'Government filings',
        'tax' => 'Tax settings',
        'audit' => 'Financial audit',
        'closing' => 'Financial closing',
        'industries' => 'Industries',
        'products' => 'Products & markets',
        'technology' => 'Digital & technology',
        'crossBorder' => 'Cross-border',
        'expansion' => 'Expansion',
        'simulator' => 'Simulator',
        'risks' => 'Risks',
        'cases' => 'Cases',
        'controls' => 'Controls & registers',
        'documents' => 'Documents',
        'correspondence' => 'Correspondence',
        'calendar' => 'Calendar',
        'inbox' => 'My work',
        'approvals' => 'Approvals',
        'monitoring' => 'Monitoring',
        'workspace' => 'Legal assistant',
        'officer' => 'Legal officer',
        'advisors' => 'Advisers',
        'dataRoom' => 'Data rooms',
        'settings' => 'Center settings',
        'guardrails' => 'Guardrails',
    ],

    // Who can do something about it.
    'kind' => [
        'law' => 'The law of the place',
        'person' => 'A qualified person',
        'subscription' => 'A paid service',
        'authority' => 'An authority',
        'connection' => 'A connection',
    ],

    'needs' => [
        'official_texts' => [
            'name' => 'The official text',
            'who' => 'Somebody who records it from where the authority published it, and a second person who accepts it.',
            'until_then' => 'Nothing is said to be the law of that place.',
        ],
        'approved_rules' => [
            'name' => 'An approved rule',
            'who' => 'A person qualified in the law of the place, who reads the official text and approves the rule made from it.',
            'until_then' => 'No duty, rate, limit or deadline is stated for that place. The page says that it is not known.',
        ],
        'official_forms' => [
            'name' => 'The authority’s own form',
            'who' => 'Somebody who records the form or the taxonomy as the authority published it, and a second person who approves it.',
            'until_then' => 'A filing can be planned and its documents gathered. No form is filled in.',
        ],
        'qualified_review' => [
            'name' => 'A qualified person’s judgement',
            'who' => 'A lawyer, an accountant or a tax adviser allowed to sign where the company is.',
            'until_then' => 'The answer stays a draft for that person. Nothing here is legal or tax advice.',
        ],
        'permission_to_read' => [
            'name' => 'Permission to read a source over the network',
            'who' => 'Somebody who manages the center’s settings, for one source at a time.',
            'until_then' => 'A change in the text is noticed only when somebody records it.',
        ],
        'authority_papers' => [
            'name' => 'The document the authority issued',
            'who' => 'Whoever applied to the authority, by adding its certificate, licence or receipt.',
            'until_then' => 'It is shown as asked for, and never as granted.',
        ],
        'authority_connection' => [
            'name' => 'A connection to the authority’s system',
            'who' => 'The authority, which grants the access, and somebody who builds and proves the connection. None is supplied.',
            'until_then' => 'Nothing is sent from here. A person hands it in and records the receipt.',
        ],
        'corporate_register' => [
            'name' => 'A commercial or ownership register',
            'who' => 'The authority that keeps the register, which grants access to it.',
            'until_then' => 'What is recorded was checked by a person and not by the register.',
        ],
        'einvoicing_network' => [
            'name' => 'An electronic invoicing network',
            'who' => 'The tax authority or its accredited provider.',
            'until_then' => 'Invoices are checked for missing details. None is cleared or reported.',
        ],
        'ip_office' => [
            'name' => 'An intellectual property office',
            'who' => 'The office, which grants access to its register.',
            'until_then' => 'Rights and their renewals are the ones somebody recorded.',
        ],
        'sanctions_lists' => [
            'name' => 'An official sanctions list',
            'who' => 'Somebody who uploads the list, or a service that supplies it.',
            'until_then' => 'Nobody is compared with anything, and nobody is said to be clear.',
        ],
        'insurer_records' => [
            'name' => 'The insurer’s records',
            'who' => 'The insurer.',
            'until_then' => 'Policies are the ones somebody recorded, and nobody confirmed them.',
        ],
        'payroll_system' => [
            'name' => 'A payroll system',
            'who' => 'Whoever runs payroll. Employees and pay are not read from Odoo.',
            'until_then' => 'Work and pay are what somebody recorded by hand.',
        ],
        'taxonomy_validator' => [
            'name' => 'A maintained checker for tagged reports',
            'who' => 'Somebody who installs one that is licensed and kept up to date.',
            'until_then' => 'A tagged report is prepared and is not said to be valid.',
        ],
        'language_model' => [
            'name' => 'A language model',
            'who' => 'Whoever administers the assistant, with a provider’s key and a spending limit.',
            'until_then' => 'Documents and changed texts are read by a person. Nothing is put into plain words.',
        ],
        'web_search' => [
            'name' => 'A model that searches the web',
            'who' => 'Whoever administers the assistant, with a provider that searches the web for its model and what each search costs.',
            'until_then' => 'Nobody looks for where a law is published. Sources and authorities are the ones somebody adds by hand.',
        ],
        'books' => [
            'name' => 'Books that can be read',
            'who' => 'Whoever administers Odoo, with a key that only reads. Where a company is not on Odoo, whoever keeps its books, who types its entries or brings them in from a file.',
            'until_then' => 'There is no figure from the books, which is not the same as nought.',
        ],
        'odoo_account' => [
            'name' => 'An Odoo account that has been read once in full',
            'who' => 'Whoever administers Odoo, with a key that only reads.',
            'until_then' => 'There is no figure out of Odoo, which is not the same as nought. The entries of a company that is not on Odoo count without it. They say less: not the tax on a line, not who the customer is, and not what the bank shows.',
        ],
        'mail_service' => [
            'name' => 'A mail service',
            'who' => 'Whoever runs the company’s mail. None is supplied.',
            'until_then' => 'Letters are the ones somebody adds. No mailbox is read.',
        ],
        'outgoing_mail' => [
            'name' => 'A service that sends mail',
            'who' => 'Whoever runs the company’s mail. None is supplied.',
            'until_then' => 'An invitation and the link to a room are passed on by whoever makes them. The platform sends neither.',
        ],
        'professional_register' => [
            'name' => 'A professional body’s register',
            'who' => 'The body that licenses accountants or lawyers in the place, where it lets its register be asked.',
            'until_then' => 'A licence is recorded as somebody here was shown it. The body that issued it was not asked.',
        ],
    ],

    'standing' => [
        'there' => 'In place',
        'missing' => 'Not here yet',
        'each_time' => 'Given each time',
    ],

    // How far a place is supported. A closed list, and a word is earned by what is on record.
    'support' => [
        'nothing_held' => ['name' => 'Nothing held', 'means' => 'Nothing is on record about the law of this place.'],
        'software_tested' => ['name' => 'Software tried', 'means' => 'The pages were tried with invented rules. No law of this place is on record.'],
        'texts_held' => ['name' => 'Texts held', 'means' => 'Official texts are on record. No rule made from them is approved, so nothing is worked out from them.'],
        'rules_approved' => ['name' => 'Rules approved', 'means' => 'Rules a qualified person approved are in force here. No filing made under them is on record as accepted by the authority.'],
        'certified' => ['name' => 'Certified', 'means' => 'A qualified person signed for the texts and rules as they stand, and a filing made here was accepted by the authority, with the authority’s own paper on record.'],
    ],

    // Whether what is described here of the authorities of a place was ever accepted by one of them.
    'published' => [
        'forms' => [
            'none' => 'Not verified. No form of an authority has been approved for use here.',
            'invented' => 'Not verified. The forms approved here were invented for trying the software.',
            'described' => 'Not verified. No filing made on one of the forms is on record as accepted by the authority.',
            'proven' => 'Verified. The authority accepted a filing made on one of the forms, and its answer is on record.',
        ],
        'taxonomies' => [
            'none' => 'Not verified. No taxonomy of an authority has been approved for use here.',
            'invented' => 'Not verified. The taxonomies approved here were invented for trying the software.',
            'described' => 'Not verified. No document written in one of the taxonomies is on record as accepted by the authority.',
            'proven' => 'Verified. The authority accepted a document written in one of the taxonomies, and its answer is on record.',
        ],
    ],

    // How an invented form or taxonomy is named, wherever it is named.
    'invented_name' => ':name, invented for trying the software',
];
