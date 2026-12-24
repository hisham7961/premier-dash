<?php

declare(strict_types=1);

/*
 * Texts of the law that were found by themselves, where they were looked for, and what somebody makes of them.
 */
return [
    'not_saved' => 'Nothing was changed.',

    'standing' => [
        'observed' => 'Found by itself. Nobody has said yet what it is, and nothing is cited from it.',
    ],

    'how' => [
        'site_map' => 'In the list of pages the site gives itself',
        'feed' => 'In the site’s news',
        'page' => 'A link on the site',
        'search' => 'A search',
    ],

    'known_by' => [
        'named_authority' => 'A public body named in an approved text gives this as its site',
        'accepted_source' => 'An accepted official source is published there',
        'listed_site' => 'A person listed it as a public body’s site',
    ],

    'site' => [
        'official' => 'A public body publishes there',
        'refused' => 'The law is not read there',
    ],

    'state' => [
        'waiting' => 'Waiting its turn',
        'running' => 'Walking the sites',
        'done' => 'Finished',
        'stopped' => 'Stopped',
    ],

    'cause' => [
        'schedule' => 'Its turn had come',
        'person' => 'Somebody asked',
        'company' => 'It was asked for a company',
    ],

    'why' => [
        'no_official_site' => 'No site of a public body of this place is known. Name one, or accept an official source, and it is walked.',
        'no_site_read' => 'None of the sites could be read, so nothing is known of what they publish. They are tried again another day.',
        'place_switched_off' => 'This place was switched off before its turn came.',
        'the_company_does_not_want_it' => 'The company it was asked for took back its wish before its turn came.',
        'research_stands_still' => 'Research on the web was paused, or the site is being left alone for now. What was found before that is kept.',
        'limit_reached' => 'The limit for this work was reached. The next walk goes on from here.',
        'took_too_long' => 'The time for one walk was over. The next walk goes on from here.',
        'cut_off' => 'The work was cut off. What was found before that is kept.',
    ],

    'find' => [
        'observed' => 'New, and only observed',
        'known' => 'Known already',
        'refused' => 'Not kept',
    ],

    'refused' => [
        'not_reached' => 'One search reads five sites, those that waited longest. The turn of this one comes with the next.',
        'another_language' => 'It is in a language the company it was looked for did not ask for.',
        'put_off' => 'No site was asked, because research was paused, a limit was reached, or the site is being left alone for now.',
        'not_an_address' => 'Not an address anybody could open.',
        'law_not_read_there' => 'Somebody ruled this site out for the law, or it is outside the sites this installation may read the law from.',
        'not_a_public_body' => 'Nobody has said that a public body publishes on this site.',
        'body_of_another_place' => 'The site belongs to a public body of another place.',
    ],

    'doubt' => [
        'several_days' => 'The text names more than one day where it speaks of taking effect.',
        'counted_from_another_day' => 'The day is counted from another one, such as the day of publication, and has to be worked out.',
        'not_said_plainly' => 'A day stands beside the words on taking effect, and the text does not plainly say that this is the day.',
        'day_or_month' => 'The day is written so that day and month can be read either way.',
    ],

    'limit' => [
        'pages_a_day' => 'Pages read in a day',
        'megabytes_a_day' => 'Megabytes taken in in a day',
        'renders_a_day' => 'Pages opened in the browser in a day',
        'searches_a_day' => 'Searches in a day',
        'pages_a_walk' => 'Pages read in one walk',
        'days_between_walks' => 'Days between two walks of one place',
        'places_a_day' => 'Places walked in a day',
        'days_between_looks' => 'Days between two looks at a page that was found',
    ],

    'against' => [
        'same' => 'It says what the approved rule says',
        'differs' => 'It says something else than the approved rule',
        'several' => 'Several approved rules speak of this',
        'later' => 'A rule on this is approved and not yet in force',
        'new' => 'No approved rule says anything on this',
    ],

    'field' => [
        'claim' => 'What the rule says',
        'conditions' => 'What it depends on',
        'topic' => 'Subject',
        'rule_kind' => 'Kind of rule',
    ],

    'problems' => [
        'no_official_site' => 'No site of a public body of this place is known yet. Name one first.',
        'place_switched_off' => 'This place is switched off.',
        'looked_for_already' => 'This is being looked for already. What turns up appears here.',
        'the_company_does_not_want_it' => 'This company’s own settings leave this place or subject out.',
        'not_observed' => 'This source is no longer one that is only observed. Load the page again to see how it stands.',
        'missing:reason' => 'Say why it is set aside.',
        'not_a_site' => 'Write the name of a site, such as law.example.org, and a start page on that same site if there is one.',
        'site_needs_a_place' => 'Choose the place whose public body publishes there.',
        'site_is_listed' => 'This site is listed already.',
    ],
];
