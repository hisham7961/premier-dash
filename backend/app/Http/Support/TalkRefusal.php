<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Workforce\Talk\MeetingDesk;
use App\Domain\Workforce\Talk\TalkWords;
use Illuminate\Http\JsonResponse;

/** Why something said, met about or asked was refused. A reason of another piece keeps the words of that piece. */
final class TalkRefusal
{
    /** @param  non-empty-list<string>  $problems */
    public static function because(array $problems): JsonResponse
    {
        $refusal = Refusal::because($problems, 'workforce_talk', match (true) {
            array_intersect($problems, ['not_yours_to_do', 'not_yours_to_give', 'not_permitted']) !== [] => 403,
            in_array(MeetingDesk::CHANGED, $problems, true) => 409,
            default => 422,
        });

        return $refusal->setData(['details' => array_map(TalkWords::both(...), array_values(array_unique($problems)))] + $refusal->getData(true));
    }
}
