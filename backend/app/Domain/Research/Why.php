<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** Why a page was not read, in one list. The words for each are in `lang/{en,ar}/strategy_fetch.php`. */
final class Why
{
    // Paused.
    public const TURNED_OFF = 'research_is_off';

    public const ALL_PAUSED = 'research_is_paused';

    public const HOST_PAUSED = 'host_is_paused';

    public const HOST_RESTS = 'host_rests_after_errors';

    public const HOST_WAITS = 'host_is_not_asked_so_often';

    public const BEING_READ = 'being_read_already';

    public const BROWSER_BUSY = 'browser_is_busy';

    // Refused.
    public const NOT_AN_ADDRESS = 'not_a_public_address';

    public const ENDLESS = 'address_without_end';

    public const NOT_ENCRYPTED = 'not_encrypted';

    public const LEADS_INSIDE = 'address_is_not_public';

    public const OWN_SYSTEM = 'one_of_our_own_systems';

    public const EXCLUDED = 'host_is_excluded';

    public const PATH_CLOSED = 'part_of_the_site_is_excluded';

    public const ROBOTS = 'robots_file_forbids_it';

    public const ROBOTS_UNREADABLE = 'robots_file_not_readable';

    public const RESERVED = 'site_reserves_its_text';

    public const TOO_LARGE = 'too_large';

    public const A_DOWNLOAD = 'offered_as_a_download';

    public const KIND_NOT_READ = 'kind_of_file_not_read';

    /** A paper whose pages are pictures of a text. A person has to read it. */
    public const PICTURES_OF_TEXT = 'paper_holds_pictures_of_text';

    /** A paper the parser could not open or read. */
    public const PAPER_NOT_READ = 'paper_could_not_be_read';

    public const NOT_WHAT_IT_SAYS = 'not_the_kind_it_says';

    public const LED_ELSEWHERE = 'page_led_to_another_site';

    // Blocked.
    public const LOGIN = 'login';

    public const CAPTCHA = 'captcha';

    public const PAY_WALL = 'pay_wall';

    public const GUARDED = 'bot_defence';

    public const FORBIDDEN = 'forbidden_by_the_site';

    // Gone.
    public const NOT_FOUND = 'not_found';

    public const TAKEN_DOWN = 'taken_down';

    // Failed.
    public const NAME_UNKNOWN = 'host_does_not_resolve';

    public const TIMED_OUT = 'timed_out';

    public const CERTIFICATE = 'certificate_not_accepted';

    public const NO_CONNECTION = 'no_connection';

    public const BROKEN_OFF = 'did_not_complete';

    public const WAY_OUT = 'way_out_not_usable';

    public const SERVER_ERROR = 'server_error';

    public const TOO_OFTEN = 'site_asked_us_to_wait';

    public const NOT_UNDERSTOOD = 'answer_not_understood';

    public const TOO_MANY_REDIRECTS = 'too_many_redirects';

    public const REDIRECT_NOWHERE = 'redirect_without_a_target';

    public const LETTERS_UNKNOWN = 'letters_not_readable';

    public const BROWSER_DOWN = 'browser_does_not_answer';

    public const BROWSER_OPEN = 'browser_without_its_cell';

    // Needs a browser.
    public const A_SCRIPT = 'page_is_written_by_a_script';

    // Over budget. Beside it stands the unit an allowance ran out of.
    public const HOST_DAY = 'pages_of_the_day_for_this_host';

    // Not asked again.
    public const KEPT_COPY = 'kept_copy_is_recent';
}
