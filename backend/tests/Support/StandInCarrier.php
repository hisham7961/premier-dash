<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardCarrier;
use App\Models\User;
use RuntimeException;

/**
 * Stands where a connection to a bank, a portal or anything else outside would be. It has no network and
 * keeps what it was given.
 */
final class StandInCarrier implements OutwardCarrier
{
    /** @var list<OutwardAct> */
    public static array $received = [];

    /** How often something was brought to it, whether or not it answered. */
    public static int $times = 0;

    public static bool $answers = true;

    public static function reset(): void
    {
        self::$received = [];
        self::$times = 0;
        self::$answers = true;
    }

    public function unmet(OutwardAct $act, User $by): array
    {
        return [];
    }

    public function carry(OutwardAct $act): array
    {
        self::$times++;

        if (! self::$answers) {
            throw new RuntimeException('No answer about '.json_encode($act->payload));
        }

        self::$received[] = $act;

        return ['reference' => 'STANDIN-'.self::$times, 'acknowledgement' => ['status' => 'accepted']];
    }
}
