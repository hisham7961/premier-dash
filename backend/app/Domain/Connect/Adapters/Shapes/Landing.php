<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

/** Where an advertisement leads, as far as it is kept: the page of the shop, without what follows the way to it. */
final class Landing
{
    /** What stands behind the question mark names campaigns, visitors and vouchers. None of it is taken. */
    public static function path(mixed $address): ?string
    {
        $told = is_string($address) ? parse_url(trim($address)) : false;

        return is_array($told) && in_array(strtolower($told['scheme'] ?? ''), ['http', 'https'], true) && isset($told['host']) ? mb_substr($told['path'] ?? '/', 0, 500) : null;
    }
}
