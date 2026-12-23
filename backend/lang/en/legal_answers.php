<?php

declare(strict_types=1);

/*
 * The words an answer about the legal centre is written in, where the answer is built here and not by
 * a page: tables the assistant draws, and the steps of a conclusion.
 */
return [
    'severity' => [
        'critical' => 'Critical',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
        'none' => 'None',
    ],

    'determination' => [
        'possible' => 'Possible',
        'established' => 'Established',
        'determined' => 'Ruled on',
    ],

    'duty' => [
        'overdue' => 'Overdue',
        'upcoming' => 'Upcoming',
        'undecided' => 'Could not be evaluated',
    ],

    'nothing_recorded' => '{1} Nothing is recorded about one duty of an earlier period, so nobody can say whether it was done.|[2,*] Nothing is recorded about :count duties of earlier periods, so nobody can say whether they were done.',

    'gap' => [
        'registration_lapsed' => 'A registration that has lapsed',
        'duty_applies_with_no_registration_on_record' => 'A duty applies and no registration is on record',
        'obligation_overdue' => 'A duty is overdue',
        'obligation_undecided' => 'A duty that could not be evaluated',
        'no_legal_coverage' => 'No approved rules for the place',
        'no_jurisdiction_on_record' => 'No place is on record for the entity',
    ],

    'review_state' => [
        'proposed' => 'Read by the platform, not confirmed',
        'confirmed' => 'Confirmed by a person',
    ],

    'risk_numbered' => 'Risk no. :id',
    'words_withheld' => 'The words of this document were not given, for the reason stated.',
    'none_recorded' => 'None recorded',
    'found' => 'Found',
    'not_found' => 'Looked for, not found',
    'page' => 'Page :page',
    'line' => 'line :line',
];
