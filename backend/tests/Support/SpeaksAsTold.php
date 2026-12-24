<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use Closure;

/** A part of the center that says what the test gives it to say. */
final class SpeaksAsTold implements SpeaksInABrief
{
    /** @var (Closure(BriefAsk): ?BriefPart)|null */
    public static ?Closure $says = null;

    public function part(BriefAsk $ask): ?BriefPart
    {
        return self::$says === null ? null : (self::$says)($ask);
    }
}
