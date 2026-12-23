<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * The things that happen to a company and that a law may attach a duty to.
 *
 * Each of them is read off a record that is already kept and never typed in on its own: what happened
 * is on the entity's own file, and a second place to write it down would be a second answer.
 */
final class DutyEvent
{
    /** The company came into being, on the day its record says. */
    public const FORMATION = 'formation';

    /** It was registered with an authority. */
    public const REGISTRATION = 'registration';

    public const REGISTRATION_ENDING = 'registration_ending';

    public const LICENCE = 'licence';

    /** The last day of a licence or a certificate is near. */
    public const LICENCE_ENDING = 'licence_ending';

    /** The books hold a first sale to a customer in a country there was none in before. */
    public const FIRST_SALE_INTO_A_MARKET = 'first_sale_into_a_market';

    public const SHARE_TRANSFER = 'share_transfer';

    /** The books hold a first dealing with another of the owner's own entities. */
    public const FIRST_DEALING_WITHIN_THE_GROUP = 'first_dealing_within_the_group';

    /** A report reached the company that a product of its own harmed somebody. */
    public const PRODUCT_REPORT = 'product_report';

    /** The same, where the harm was serious. One nobody has weighed yet leaves the question open. */
    public const SERIOUS_PRODUCT_REPORT = 'serious_product_report';

    /** The company opened a case to take a product back. */
    public const PRODUCT_RECALL = 'product_recall';

    /** Or to put it right where it is. */
    public const PRODUCT_CORRECTION = 'product_correction';

    /** What happens to a product, in the market where it happens. */
    public const ABOUT_A_PRODUCT = [
        self::PRODUCT_REPORT, self::SERIOUS_PRODUCT_REPORT, self::PRODUCT_RECALL, self::PRODUCT_CORRECTION,
    ];

    /** @var list<string> */
    public const ALL = [
        self::FORMATION, self::REGISTRATION, self::REGISTRATION_ENDING, self::LICENCE, self::LICENCE_ENDING,
        self::FIRST_SALE_INTO_A_MARKET, self::SHARE_TRANSFER, self::FIRST_DEALING_WITHIN_THE_GROUP,
        ...self::ABOUT_A_PRODUCT,
    ];

    /** Read where they happened, also in a country the company is not in and only sells to. */
    public const IN_A_MARKET = [self::FIRST_SALE_INTO_A_MARKET, ...self::ABOUT_A_PRODUCT];

    /** Known before the day comes, so that somebody can be told in time. */
    public const STILL_TO_COME = [self::REGISTRATION_ENDING, self::LICENCE_ENDING];

    /** Read out of the books and not off a record somebody made. */
    public const FROM_THE_BOOKS = [self::FIRST_SALE_INTO_A_MARKET, self::FIRST_DEALING_WITHIN_THE_GROUP];

    /** What a rule about renewal may speak of. */
    public const RENEWABLE = ['licence', 'certificate', 'registration'];
}
