<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Office;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Voice\Recordings;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Office\BriefSettings;
use App\Domain\Strategy\Office\LastLook;
use App\Domain\Strategy\Office\MeetingDesk;
use App\Domain\Strategy\Office\WhatWaits;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Office\LayAReportBesideRequest;
use App\Http\Requests\Strategy\Office\MeetingConversationRequest;
use App\Http\Requests\Strategy\Office\OpenMeetingRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\OfficeAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyBrief;
use App\Models\StrategyMeeting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The executive office: a meeting of one person over one brief. Another person's meeting is nobody else's to see. */
final class MeetingController extends Controller
{
    private const EARLIER = 20;

    public function __construct(private readonly MeetingDesk $desk, private readonly BriefReader $briefs, private readonly WhatWaits $waits, private readonly Recordings $recordings, private readonly CompanyKnowledge $knowledge, private readonly BriefSettings $settings, private readonly LastLook $look) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $all = $this->of($request->user(), $entity)->with('brief')->orderByDesc('id')->limit(self::EARLIER)->get();

        return response()->json(['data' => $all->filter(static fn (StrategyMeeting $one): bool => $one->brief !== null)
            ->map(static fn (StrategyMeeting $one): array => [...OfficeAnswer::meeting($one, $request->user()), 'brief' => OfficeAnswer::brief($one->brief)])->values()->all()]);
    }

    public function open(OpenMeetingRequest $request, LegalEntity $entity): JsonResponse
    {
        $id = $request->validated('brief_id');
        $brief = $id === null ? OfficeController::latest(BriefKinds::DAILY) : StrategyBrief::query()->find($id);

        if ($brief === null) {
            return Refusal::because([$id === null ? 'no_brief_yet' : 'no_such_brief'], 'strategy_office');
        }

        $meeting = $this->desk->open($brief, $request->user(), $request->validated('language') ?? $this->settings->of((int) $entity->id, $request->user())->language ?? app()->getLocale());

        return $this->told($meeting, $brief, $entity, $request->user(), $meeting->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, LegalEntity $entity, int $meeting): JsonResponse
    {
        $its = $this->of($request->user(), $entity)->findOrFail($meeting);

        return $this->told($its, StrategyBrief::query()->findOrFail($its->brief_id), $entity, $request->user());
    }

    public function conversation(MeetingConversationRequest $request, LegalEntity $entity, int $meeting): JsonResponse
    {
        $its = $this->of($request->user(), $entity)->findOrFail($meeting);

        return $this->after($this->desk->heldIn($its, $request->user(), (int) $request->validated('conversation_id')), $its, $request->user());
    }

    public function report(LayAReportBesideRequest $request, LegalEntity $entity, int $meeting): JsonResponse
    {
        $its = $this->of($request->user(), $entity)->findOrFail($meeting);

        return $this->after($this->desk->layBeside($its, $request->user(), (int) $request->validated('export_id')), $its, $request->user());
    }

    public function end(Request $request, LegalEntity $entity, int $meeting): JsonResponse
    {
        $its = $this->of($request->user(), $entity)->findOrFail($meeting);
        $this->desk->end($its, $request->user());

        return $this->after([], $its, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyMeeting $meeting, User $reader): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => OfficeAnswer::meeting($meeting->refresh(), $reader)]) : Refusal::because($problems, 'strategy_office');
    }

    private function told(StrategyMeeting $meeting, StrategyBrief $brief, LegalEntity $entity, User $reader, int $status = 200): JsonResponse
    {
        $this->briefs->seen($brief, $reader);
        $read = $this->briefs->read($brief, $reader);
        [$waiting, $couldNot] = $this->waits->of($this->knowledge->of($entity), $reader);
        $mayAsk = $reader->hasPermission(Permissions::AI_USE) && $reader->hasPermission(Permissions::STRATEGY_USE_AI);

        return response()->json(['data' => [
            ...OfficeAnswer::meeting($meeting, $reader),
            // With what the points of the answers rest on, as far as it is open to this reader.
            'brief' => [...OfficeAnswer::brief($brief, $this->briefs->marks(collect([$brief]), $reader)[$brief->id]), 'evidence' => EvidenceAnswer::of($read->evidence)],
            'answers' => $this->desk->answers($read, $waiting, $couldNot, LastLook::free((int) $entity->id), ! in_array($this->look->of((int) $entity->id, false)['state'], LastLook::NOT_KNOWN, true)),
            // Whoever asks on asks the assistant, about this company. It writes to nobody and approves nothing.
            'asks' => ['may_ask' => $mayAsk, 'context' => ['kind' => AskedAbout::STRATEGY_COMPANY, 'id' => (string) $entity->id], 'conversation_id' => $meeting->ai_conversation_id],
            'voice' => ['may_speak' => $mayAsk && $reader->hasPermission(Permissions::AI_USE_VOICE), 'hears' => $this->recordings->available(), 'speaks' => false],
        ]], $status);
    }

    private function of(User $person, LegalEntity $entity): Builder
    {
        return StrategyMeeting::query()->where('user_id', $person->id)->where('legal_entity_id', $entity->id);
    }
}
