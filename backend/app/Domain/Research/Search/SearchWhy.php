<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Why;

/** Why a search was not made or brought nothing, beside {@see Why}. The words are in `strategy_fetch.search`. */
final class SearchWhy
{
    public const TURNED_OFF = 'turned_off';

    public const NOT_SET_UP = 'browser_is_not_set_up';

    public const NO_LISTS = 'no_lists_entered';

    public const NO_LIST_FOR_THIS = 'no_list_for_this_language_or_place';

    public const LIST_ADDRESS = 'list_address_not_usable';

    public const NO_ADDRESSES = 'no_addresses_given';

    public const NO_KEY = 'no_key';

    public const NO_PRICE = 'no_price';

    public const DAY_IS_FULL = 'searches_of_the_day_used_up';

    public const KEY_REFUSED = 'key_not_accepted';

    public const SERVICE_FAILED = 'service_did_not_answer';

    public const SERVICE_FULL = 'service_allows_no_more';

    public const NO_MODEL = 'no_model_with_search';

    public const NO_BUDGET = 'no_budget';

    /** All research on the web stands still, and somebody has to let it go on. */
    public const STANDS_STILL = 'research_stands_still';

    public const NO_PAYER = 'nobody_answers_for_the_cost';

    public const NOT_THESE_WORDS = 'words_may_not_go_out';

    public const NOT_ALLOWED_TO_PAY = 'only_free_ways_were_asked';

    public const WITHOUT_COUNTRY = 'searched_without_the_country';

    public const WITHOUT_LANGUAGE_AND_COUNTRY = 'searched_without_language_and_country';

    public const ONLY_KNOWN_PLACES = 'only_known_places_were_searched';
}
