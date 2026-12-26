<?php

declare(strict_types=1);

/** The accounts at providers and what is found in them. */
return [
    'account' => [
        'state' => [
            'draft' => 'Not finished',
            'validated' => 'Described, no right yet',
            'authorised' => 'Right given, not tried yet',
            'tested' => 'Read once, not switched on',
            'active' => 'Reading',
            'paused' => 'Paused',
            'needs_authority' => 'The right has ended',
            'disconnected' => 'Disconnected',
            'retired' => 'No longer used',
        ],
        'origin' => [
            'shipped' => 'Comes with the platform',
            'written' => 'Written here',
            'file' => 'Files brought in by hand',
        ],
    ],
    'source' => [
        'state' => [
            'found' => 'Found, given to no company',
            'given' => 'Read for its company',
            'ended' => 'No longer read',
        ],
        'kind' => [
            'store' => 'Store',
            'marketplace' => 'Marketplace',
            'ad_account' => 'Advertising account',
            'web_property' => 'Website measurement',
            'payment_account' => 'Payment gateway account',
            'bank_account' => 'Bank account or wallet',
            'carrier' => 'Carrier account',
            'warehouse' => 'Warehouse',
            'project' => 'Project',
            'app' => 'App',
            'system' => 'System of our own',
            'table' => 'Table from files',
        ],
    ],
];
