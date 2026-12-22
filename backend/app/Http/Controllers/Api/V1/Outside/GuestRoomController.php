<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Outside;

use App\Domain\Legal\DataRooms\RoomGuests;
use App\Http\Controllers\Controller;
use App\Http\Support\RoomDelivery;
use App\Http\Support\RoomView;
use App\Http\Support\Words;
use App\Models\LegalDataRoomLink;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A room of papers, for whoever holds a link to it. They have no account and sign in to nothing.
 *
 * The word of the link comes in a header and never in an address, where a log, a history or the next
 * page would keep it. It says which room this is about: no address here names one, so there is no
 * number to change.
 */
final class GuestRoomController extends Controller
{
    private const KEY = 'X-Room-Key';

    public function __construct(private readonly RoomGuests $guests) {}

    public function show(Request $request, RoomView $view): Response
    {
        return $this->inside($request, function (LegalDataRoomLink $link) use ($view): JsonResponse {
            $this->guests->entered($link);

            return response()->json([
                'data' => $view->forGuest($link),
                'meta' => ['limits' => RoomView::limits(forGuest: true), 'recorded' => Words::text(RoomView::WORDS.'.note.every_opening_is_recorded')],
            ]);
        });
    }

    /** One paper to read on the page, stamped with who is reading it. */
    public function read(Request $request, int $document, RoomDelivery $delivery): Response
    {
        return $this->inside($request, static fn (LegalDataRoomLink $link): Response => $delivery->hand($link, $document, false));
    }

    /** One paper to keep, where that was agreed to, and one fewer of the copies left. */
    public function take(Request $request, int $document, RoomDelivery $delivery): Response
    {
        return $this->inside($request, static fn (LegalDataRoomLink $link): Response => $delivery->hand($link, $document, true));
    }

    /** @param  Closure(LegalDataRoomLink): Response  $then */
    private function inside(Request $request, Closure $then): Response
    {
        $answer = $this->guests->enter((string) $request->headers->get(self::KEY, ''), $then) ?? RoomDelivery::opensNothing();
        $answer->headers->add(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);

        return $answer;
    }
}
