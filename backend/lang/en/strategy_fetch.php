<?php

declare(strict_types=1);

/** The words for how public pages were read, by the codes the reader gives. */
return [
    // How a page was found.
    'states' => [
        'read' => 'Read',
        'unchanged' => 'Read, and nothing changed',
        'moved' => 'Moved to another address',
        'refused' => 'Not read, by our own rules or the site’s',
        'blocked' => 'The site does not let the page be read',
        'needs_a_browser' => 'Needs a browser to be read',
        'gone' => 'No longer there',
        'failed' => 'Could not be read',
        'paused' => 'Not asked for just now',
        'over_budget' => 'No allowance left',
    ],

    // Why a page was not read.
    'why' => [
        'research_is_off' => 'Reading public pages is turned off on this server.',
        'research_is_paused' => 'Reading public pages is paused for now.',
        'host_is_paused' => 'Somebody paused this site.',
        'host_rests_after_errors' => 'The site answered with errors several times and is left alone for a while.',
        'host_is_not_asked_so_often' => 'The site was asked a moment ago. The page is asked for again later.',
        'being_read_already' => 'The page is being read at this moment.',
        'not_a_public_address' => 'This is not the address of a public page.',
        'address_without_end' => 'The address is one of a series that never ends.',
        'not_encrypted' => 'The page is offered only without encryption.',
        'address_is_not_public' => 'The address does not lead to the public internet.',
        'one_of_our_own_systems' => 'The address belongs to one of your own systems.',
        'host_is_excluded' => 'The site is excluded.',
        'part_of_the_site_is_excluded' => 'This part of the site is excluded.',
        'robots_file_forbids_it' => 'The site asks automated readers not to open this page.',
        'robots_file_not_readable' => 'The site’s rules for automated readers could not be read, so nothing is read there.',
        'site_reserves_its_text' => 'The site reserves its text and does not allow it to be evaluated by machine.',
        'too_large' => 'The page is too large.',
        'offered_as_a_download' => 'The address offers a file to download and no page.',
        'kind_of_file_not_read' => 'Files of this kind are not read.',
        'not_the_kind_it_says' => 'The file is something other than what the site says it is.',
        'login' => 'The page is open only to those who sign in.',
        'captcha' => 'The site asks for proof that a person is reading.',
        'pay_wall' => 'The page has to be paid for.',
        'bot_defence' => 'The site turns automated readers away.',
        'forbidden_by_the_site' => 'The site does not give out this page.',
        'not_found' => 'There is no page at this address.',
        'taken_down' => 'The site says that it took the page down.',
        'host_does_not_resolve' => 'No site was found under this name.',
        'timed_out' => 'The site took too long to answer.',
        'certificate_not_accepted' => 'The site’s certificate is not valid.',
        'no_connection' => 'The site could not be reached.',
        'did_not_complete' => 'The connection broke off.',
        'way_out_not_usable' => 'The proxy this server is to use for research is not set up correctly.',
        'server_error' => 'The site answered with an error of its own.',
        'site_asked_us_to_wait' => 'The site asked to be left alone for a while.',
        'answer_not_understood' => 'The answer of the site could not be understood.',
        'too_many_redirects' => 'The site sends its readers on again and again.',
        'redirect_without_a_target' => 'The site sends its readers on without saying where.',
        'letters_not_readable' => 'The page does not say in which letters it is written.',
        'page_is_written_by_a_script' => 'The page is empty until a script has run.',
        'pages_of_the_day_for_this_host' => 'As many pages as are allowed in a day were asked of this site.',
        'kept_copy_is_recent' => 'The copy kept here is recent enough.',
        'browser_is_busy' => 'The browser is busy with another page. This one is asked for again later.',
        'page_led_to_another_site' => 'A script on the page led on to another site, and that is not followed.',
        'browser_does_not_answer' => 'The browser for such pages does not answer.',
        'browser_without_its_cell' => 'The browser runs without the enclosure it is to keep each page in.',
    ],

    // Why a search was not made, or what it leaves open.
    'search' => [
        'turned_off' => 'It is turned off.',
        'browser_is_not_set_up' => 'No browser is set up on this server.',
        'no_lists_entered' => 'No public list has been entered yet.',
        'no_list_for_this_language_or_place' => 'It does not cover this language, place or kind of page.',
        'list_address_not_usable' => 'The address of the list cannot be used.',
        'no_addresses_given' => 'No addresses of the company were given to look through.',
        'no_key' => 'No key has been entered.',
        'no_price' => 'Nobody has written down what a search costs.',
        'searches_of_the_day_used_up' => 'The searches allowed for one day are used up.',
        'key_not_accepted' => 'The service does not accept the key.',
        'service_did_not_answer' => 'The service did not answer, or not in a way that could be read.',
        'service_allows_no_more' => 'The service allows no more searches for now.',
        'no_model_with_search' => 'No model that can search the web is connected.',
        'no_budget' => 'No budget allows for it.',
        'nobody_answers_for_the_cost' => 'Whoever turned it on no longer has an account here. Somebody has to turn it on anew.',
        'words_may_not_go_out' => 'These words may not leave: they are empty, too long, or hold an address or a long number.',
        'only_free_ways_were_asked' => 'Only the ways that cost nothing were to be asked.',
        'only_known_places_were_searched' => 'Only known lists and addresses were looked through, not the whole web.',
        'no_model_to_translate' => 'No model that could translate is connected.',
        'nothing_left_to_translate' => 'There is nothing left to translate here.',
        'translation_changed_figures' => 'The translation did not keep the figures of the original, so it was thrown away.',
    ],

    // What an allowance ran out of.
    'used_up' => [
        'pages' => 'Pages',
        'bytes' => 'Amount of data',
        'seconds' => 'Time',
        'renders' => 'Pages opened in the browser',
        'searches' => 'Searches',
        'money' => 'Money',
    ],

    // What kind of publisher it is.
    'kinds' => [
        'unknown' => 'Not known',
        'official_statistics' => 'Official statistics',
        'official_body' => 'Official body',
        'directory' => 'Business directory',
        'company_site' => 'Site of a business',
        'catalogue' => 'Catalogue',
        'marketplace' => 'Marketplace',
        'reviews' => 'Reviews',
        'ad_library' => 'Library of advertisements',
        'app_store' => 'App store',
        'video_channel' => 'Video channel',
        'social' => 'Social network',
        'report' => 'Industry report',
        'news' => 'News',
        'trends' => 'Search interest',
    ],

    // What must not be read into it.
    'limits' => [
        'publisher_not_known' => 'Nobody has said yet who publishes here.',
        'entries_made_by_the_listed' => 'Entries are often written by those who are listed.',
        'says_it_of_itself' => 'The publisher speaks about itself.',
        'sellers_say_it' => 'Prices and descriptions are those of the sellers.',
        'opinions_of_those_who_wrote' => 'Ratings are the opinions of those who wrote them.',
        'no_spending_and_no_success' => 'It shows which advertisements ran, neither what was spent nor what came of them.',
        'part_of_it_not_public' => 'Only what is public without signing in is seen.',
        'estimates_of_the_author' => 'Figures are often the estimates of the author.',
        'reported_by_others' => 'It is reported second hand.',
        'relative_interest_and_no_sales' => 'The index is relative interest, neither sales nor a share of the market.',
    ],

    // What is odd about a page.
    'signs' => [
        'has_hidden_text' => 'Holds text that a visitor does not see',
        'speaks_to_machines' => 'Holds sentences meant for programs that read it',
        'names_another_site_as_its_own' => 'Names another site as its real address',
        'says_it_is_another_site' => 'Says it is another site',
        'links_without_end' => 'Leads to addresses that never end',
        'longer_than_is_kept' => 'Longer than what is kept of it',
        'part_of_it_not_readable' => 'Part of it could not be read',
    ],

    // Why a fact is not taken for sure.
    'doubts' => [
        'page_shows_another_price' => 'The page shows visitors another price',
        'far_from_the_last_reading' => 'Far from the price at the last reading',
        'page_says_two_things' => 'The page gives two values for it',
    ],

    // How a site stands with us.
    'standings' => [
        'open' => 'Read',
        'paused' => 'Paused',
        'excluded' => 'Excluded',
    ],

    // Why somebody closed a site to us.
    'closed_because' => [
        'its_terms' => 'Its terms do not allow it',
        'it_asked_us' => 'The site asked us',
        'not_trustworthy' => 'What it says cannot be trusted',
        'harmful' => 'It may do harm',
        'not_needed' => 'It is not needed',
        'being_looked_at' => 'It is being looked into',
    ],

    // How far a word reaches.
    'natures' => [
        'fact' => 'Fact from an official source',
        'statement' => 'Stated by the publisher',
        'claim' => 'Claimed by the publisher',
        'opinion' => 'Opinion',
        'measurement' => 'Counted by the site',
        'estimate' => 'Estimate',
    ],

    // Why something was not saved.
    'not_saved' => 'Nothing was saved.',
    'problems' => [
        'list_address_not_usable' => 'The address of the list cannot be used.',
        'list_is_there_already' => 'This list has been entered already.',
        'list_has_no_place_for_the_words' => 'An open search needs {words} in its address, where the words belong. No other list may have it.',
        'not_a_name' => 'This is not the name of a public site.',
    ],
];
