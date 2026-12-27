<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

/** One line of an order, a bill or a sale, or of what went back, as far as it can count for something that was agreed. */
final readonly class Dealt
{
    public const string STANDS = 'stands';

    public const string CANCELLED = 'cancelled';

    public const string WAITS = 'waits';

    /**
     * @param  string  $order  the order or bill it is a line of; what went back names its own paper
     * @param  ?string  $article  null where nothing says which article it is
     * @param  ?string  $pieces  always above nought, also of what went back
     * @param  ?string  $net  what the line comes to without tax, above nought too; null where nobody told it
     * @param  string  $state  one of the three; `waits` is ordered and not yet what counts
     * @param  ?string  $takesBack  of what went back on a paper of its own, the order or bill it takes back; null where nobody says which
     * @param  ?int  $creditOf  the term this paper is the credit of: it is no purchase and no return
     */
    public function __construct(
        public string $order, public string $number, public string $on, public ?string $article, public string $name, public ?string $pieces, public ?string $net, public ?string $gross, public ?string $currency,
        public bool $isBack = false, public string $state = self::STANDS, public ?string $country = null, public ?string $channel = null, public ?string $link = null, public ?int $creditOf = null, public ?string $takesBack = null,
    ) {}
}
