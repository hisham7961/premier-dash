<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EngagementInForce;
use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Reporting\ExportNames;
use App\Http\Controllers\Concerns\SendsExportedFiles;
use App\Http\Controllers\Controller;
use App\Http\Support\AskableRecords;
use App\Http\Support\Refusal;
use App\Http\Support\RoomDelivery;
use App\Http\Support\RoomView;
use App\Http\Support\Words;
use App\Models\AdviserAssignment;
use App\Models\LegalDataRoomLink;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A report and a data room that were assigned to an adviser, to the adviser.
 *
 * Neither has a page in the centre that an adviser reaches: a report is its maker's, and a room is kept
 * by whoever shares it. One that was not assigned, or no longer is, answers as one that does not exist.
 */
final class AdviserAssignedController extends Controller
{
    use SendsExportedFiles;

    public function __construct(
        private readonly EngagementInForce $engagements,
        private readonly RoomGuests $guests,
        private readonly AuditLogger $audit,
    ) {}

    public function report(Request $request, LegalEntity $entity, int $report, AskableRecords $askable): StreamedResponse|JsonResponse
    {
        [$adviser, $engagement] = $this->standing($request);
        $assignment = $this->assigned($engagement, 'report', $report);
        $file = ReportExport::query()->find($report);
        abort_if($file === null || $file->legalEntityIds() !== [(int) $entity->id], 404);
        $problems = $assignment->may_take_copy ? $askable->problemsGiving($file, $engagement) : ['copy_not_allowed'];

        if ($problems !== []) {
            return Refusal::because($problems, 'legal_advisers', 403);
        }

        $name = ExportNames::of($file)['en'].'-'.$file->created_at?->format('Y-m-d').'.'.self::extensionOf($file);

        return $this->sendExportedFile($file, $name, fn () => $this->audit->log('advisor.report_downloaded', $adviser, [], [
            'legal_entity_id' => (int) $entity->id,
            'engagement_id' => (int) $engagement->id,
            'assignment_id' => (int) $assignment->id,
            'export_id' => (int) $file->id,
            'sha256' => (string) $file->content_sha256,
        ], $adviser));
    }

    public function room(Request $request, LegalEntity $entity, int $room, RoomView $view): Response
    {
        return $this->inside($request, $room, function (LegalDataRoomLink $link, AdviserAssignment $given, bool $takes) use ($view): JsonResponse {
            $this->guests->entered($link);

            return response()->json([
                'data' => $view->forGuest($link) + ['may_take_copies' => $takes],
                'meta' => ['limits' => RoomView::limits(forGuest: true), 'recorded' => Words::text(RoomView::WORDS.'.note.every_opening_is_recorded')],
            ]);
        });
    }

    /** One paper to read on the page, stamped with who is reading it. */
    public function read(Request $request, LegalEntity $entity, int $room, int $paper, RoomDelivery $delivery): Response
    {
        return $this->inside($request, $room, static fn (LegalDataRoomLink $link): Response => $delivery->hand($link, $paper, false));
    }

    /** One to keep, where the room, the assignment and the engagement all allow it. */
    public function take(Request $request, LegalEntity $entity, int $room, int $paper, RoomDelivery $delivery): Response
    {
        return $this->inside($request, $room, static fn (LegalDataRoomLink $link, AdviserAssignment $given, bool $takes): Response => $takes
            ? $delivery->hand($link, $paper, true)
            : Refusal::because(['copy_not_allowed'], 'legal_advisers', 403));
    }

    /** @param  Closure(LegalDataRoomLink, AdviserAssignment, bool): Response  $then  the last is whether a copy may be taken */
    private function inside(Request $request, int $room, Closure $then): Response
    {
        [, $engagement] = $this->standing($request);
        $assignment = $this->assigned($engagement, 'data_room', $room);
        $answer = $this->guests->enterAssigned($assignment, static fn (LegalDataRoomLink $link): Response => $then($link, $assignment, $assignment->may_take_copy && $engagement->may_take_copies)) ?? RoomDelivery::opensNothing();
        $answer->headers->add(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);

        return $answer;
    }

    private function assigned(UserLegalEntityAccess $engagement, string $kind, int $id): AdviserAssignment
    {
        abort_unless(in_array(AdviserAssignment::AREA_OF[$kind], $engagement->areas ?? [], true), 404);

        return AdviserAssignment::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)->where('engagement_id', $engagement->id)
            ->where('subject_kind', $kind)->where('subject_id', $id)->standing()->with('roomLink')->firstOrFail();
    }

    /** @return array{0: User, 1: UserLegalEntityAccess} */
    private function standing(Request $request): array
    {
        /** @var User $adviser */
        $adviser = $request->user();
        $engagement = $this->engagements->current($adviser);
        abort_if($engagement === null, 404);

        return [$adviser, $engagement->setRelation('user', $adviser)];
    }
}
