<?php

declare(strict_types=1);

/** What the integration center says: what is connected, how it does, and the way to connect it. */
return [
    'connected' => [
        'title' => 'Connected systems',
        'about' => 'What is connected, whether it is read well, and what needs you.',
        'at_a_glance' => 'At a glance',
        'to_do' => 'Needs you',
        'everything' => 'Everything connected',
        'ways' => 'From here',
        'name' => 'System',
        'company' => 'Company',
        'area' => 'Area',
        'state' => 'State',
        'why_column' => 'What is wrong',
        'next' => 'Next step',
        'until' => 'Complete up to',
        'since' => 'Goes back to',
        'missing_column' => 'Missing',
        'named' => ':name, :provider',
        'as_told' => ':told',
        'of_company' => 'What is connected to :company',
        'nothing_connected' => 'Nothing is connected to :company yet.',
        'only_the_books' => 'Beside its books nothing is connected to :company yet.',
        'nothing_to_do' => 'Nothing needs you now.',
        'nothing_missing' => 'Nothing',
        'from_day' => ':day',
        'from_the_beginning' => 'Its beginning',
        'ends_too' => ':told The right to read it ends on :day.',
        'ends_on' => 'The right to read it ends on :day.',
        'method' => 'A system counts as read well only after a reading that came to its end. "Complete up to" is the oldest of the kinds of data that are read of it, and "Goes back to" is the day from which all of them are there.',
        'tiles' => ['to_do' => 'Need you', 'well' => 'Read well', 'of_all' => 'of :all that are read', 'gaps' => 'Read with gaps', 'silent' => 'Not read now', 'unknown' => 'Not known yet'],
        'states' => ['by_file' => 'Brought by file', 'ended' => 'Disconnected'],
        'areas' => [
            'books' => 'Accounting and stock', 'commerce' => 'Shops and marketplaces', 'marketing' => 'Advertising and visits', 'payments' => 'Payments', 'banking' => 'Banks and wallets',
            'logistics' => 'Delivery and warehouses', 'technology' => 'Technology', 'own' => 'Systems of our own', 'file' => 'Files', 'other' => 'Other',
        ],
        'missing' => [
            'never' => ':count kind of data not read whole yet|:count kinds of data not read whole yet',
            'holes' => ':count span of days|:count spans of days',
            'late' => ':count kind of data is late|:count kinds of data are late',
            'kept_aside' => ':count row not taken in|:count rows not taken in',
        ],
        'stock' => ['never' => 'The stock was not read whole yet', 'late' => 'The stock is late'],
        'why' => [
            'look_at_odoo' => "Open Odoo's own page: what it said stands there.",
            'no_file_yet' => 'No file was taken in yet.',
            'bring_a_file' => 'Bring in the first file.',
            'nothing_mirrored' => 'It let us in, and nothing was read from it yet.',
        ],
        'leads' => [
            'connect' => 'Connect a system', 'connect_says' => 'Every provider that can be connected, and what can be brought by file instead.',
            'file' => 'Bring in a file', 'file_says' => 'Bank statements, settlements and tables of any other system.',
            'stops' => 'Stop reading', 'stops_says' => 'Of one account, one provider or the whole company, and let it go on.',
        ],
    ],
    'steps' => [
        'described' => ['title' => 'Name it', 'open' => 'Fields that the provider needs are still empty.', 'proves' => 'It is described. Nothing was asked of the provider yet.'],
        'server' => ['title' => 'Let your server through', 'open' => 'Nothing goes to this server before a second person approves it.', 'proves' => 'A second person approved the server.'],
        'right' => ['title' => 'Give the right to read', 'open' => 'Without it nothing can be asked.', 'proves' => 'The right is stored encrypted and never shown again. Whether it works is known once the account is looked into.'],
        'looked' => ['title' => 'See what is in it', 'open' => 'This asks the provider for the first time.', 'proves' => 'The provider answered: :count source was found.|The provider answered: :count sources were found.'],
        'whose' => [
            'title' => 'Say whose each one is', 'open' => 'Nothing is read of a source that belongs to no company.', 'proves' => ':count source belongs to a company.|:count sources belong to a company.',
            'proves_in_part' => ':count source belongs to a company. Found and given to nobody: :free.|:count sources belong to a company. Found and given to nobody: :free.',
        ],
        'tried' => ['title' => 'Read one page', 'open' => 'One page is read and shown to you. Nothing of it is kept.', 'proves' => 'A page came with this right. That it is right is said by whoever looked at it.'],
        'chosen' => ['title' => 'Choose what is read', 'open' => 'Choose the kinds of data, from which day on, and how often.', 'proves' => ':count kind of data was chosen.|:count kinds of data were chosen.'],
        'on' => ['title' => 'Switch it on', 'open' => 'From then on it is read by itself, first what is new and beside it the days before. Nothing is changed at the provider.', 'proves' => 'It is switched on. It counts as well once a reading came to its end.'],
    ],
];
