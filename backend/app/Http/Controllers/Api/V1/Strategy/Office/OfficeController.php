<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Office;

use App\Domain\Notifications\Channels\ChannelRegistry;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefReader;
use App\Domain\Strategy\Office\BriefSettings;
use App\Domain\Strategy\Office\LastLook;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Office\WhatWaits;
use App\Domain\Strategy\Office\WhereItBelongs;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Office\LookAtTheTowerRequest;
use App\Http\Requests\Strategy\Office\SetBriefingRequest;
use App\Http\Resources\Strategy\OfficeAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\StrategyBrief;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The control tower, today's briefing, and how and when somebody wants to be told. */
final class OfficeController extends Controller
{
    private const WAITING = 5;

    private const PER_PAGE = 25;

    public function tower(LookAtTheTowerRequest $request, LegalEntity $entity, CompanyKnowledge $knowledge, Tower $tower, WhatWaits $waits, BriefSettings $settings, BriefReader $briefs): JsonResponse
    {
        $reader = $request->user();
        $who = $knowledge->of($entity);
        $answer = $tower->of($who->without($reader), $reader, (int) $request->validated('days', 30), $request->boolean('again'));
        [$waiting, $couldNot] = $waits->of($who, $reader);
        $first = $settings->of((int) $entity->id, $reader)->puts_first;
        $last = self::latest(BriefKinds::DAILY);

        return response()->json(['data' => [
            ...array_diff_key($answer, ['cards' => null, 'failed' => null]),
            'questions' => array_map(static fn (string $one): array => [
                'key' => $one, 'name' => Said::of('strategy_office.tower.'.$one), 'cards' => self::ordered(array_filter($answer['cards'], static fn (array $card): bool => $card['question'] === $one), $first),
            ], WhereItBelongs::QUESTIONS),
            // Parts that could not be asked. What they would have shown is not known, and is not nothing.
            'parts_failed' => $answer['failed'],
            'waiting' => ['first' => array_slice($waiting, 0, self::WAITING), 'count' => count($waiting), 'parts_that_could_not_say' => $couldNot],
            'lines' => $last === null ? [] : $briefs->read($last, $reader)->lines,
            'lines_are_of' => $last?->days_to->toDateString(),
        ]]);
    }

    public function today(Request $request, LegalEntity $entity, CompanyKnowledge $knowledge, BriefReader $briefs, BriefSettings $settings, WhatWaits $waits, LastLook $look): JsonResponse
    {
        $reader = $request->user();
        $last = self::latest(BriefKinds::DAILY);
        [$waiting, $couldNot] = $waits->of($knowledge->of($entity), $reader);
        $grave = LastLook::events((int) $entity->id)->get();
        $marks = $briefs->marks($grave, $reader);

        if ($last !== null) {
            $briefs->seen($last, $reader);
        }

        return response()->json(['data' => [
            'brief' => $last === null ? null : OfficeAnswer::whole($briefs->read($last, $reader, $settings->of((int) $entity->id, $reader)->puts_first), $briefs->marks(collect([$last]), $reader)[$last->id], null),
            'grave' => $grave->map(static fn (StrategyBrief $one): array => [...OfficeAnswer::brief($one, $marks[$one->id]), 'said' => $briefs->read($one, $reader)->facts()[0]['said'] ?? null])->all(),
            // That the list is empty says something only beside how the last look ended.
            'looked' => $look->of((int) $entity->id, $grave->isNotEmpty()),
            'waiting' => ['first' => array_slice($waiting, 0, self::WAITING), 'count' => count($waiting), 'parts_that_could_not_say' => $couldNot],
        ]]);
    }

    public function settings(Request $request, LegalEntity $entity, BriefSettings $settings, ChannelRegistry $channels): JsonResponse
    {
        $its = $settings->of((int) $entity->id, $request->user());

        return response()->json(['data' => [...OfficeAnswer::settings($its, $settings->pausedUntil($its)), 'zone' => $request->user()->effectiveTimezone(), 'channels' => $channels->describe()]]);
    }

    public function update(SetBriefingRequest $request, LegalEntity $entity, BriefSettings $settings): JsonResponse
    {
        [$setting, $problems] = $settings->set((int) $entity->id, $request->user(), $request->validated());

        return $problems === [] ? response()->json(['data' => OfficeAnswer::settings($setting, $settings->pausedUntil($setting))]) : Refusal::because($problems, 'strategy_office');
    }

    public function people(Request $request, LegalEntity $entity, BriefSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->people((int) $entity->id, $request->user())]);
    }

    /** What this reader was sent about briefs, by which way, and whether it arrived. */
    public function sent(Request $request, LegalEntity $entity): JsonResponse
    {
        $page = Notification::query()->where('user_id', $request->user()->id)->where('legal_entity_id', $entity->id)
            // Whoever may no longer read the brief learns nothing more from its notice.
            ->whereIn('matter', StrategyBrief::query()->selectRaw("'strategy_brief:' || id"))
            ->with(['deliveries', 'acknowledger'])->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(static fn (Notification $one): array => [
                'id' => (int) $one->id, 'type' => $one->type, 'title' => $one->title, 'title_ar' => $one->title_ar, 'body' => $one->body, 'body_ar' => $one->body_ar, 'link' => $one->deep_link,
                'sent_at' => $one->created_at?->toIso8601String(), 'read_at' => $one->read_at?->toIso8601String(),
                'acknowledged_at' => $one->acknowledged_at?->toIso8601String(), 'acknowledged_by' => $one->acknowledger?->name,
                'deliveries' => $one->deliveries->map(static fn (NotificationDelivery $way): array => ['channel' => $way->channel, 'outcome' => $way->outcome, 'at' => $way->attempted_at?->toIso8601String()])->all(),
            ], $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public static function latest(string $kind): ?StrategyBrief
    {
        return StrategyBrief::query()->with('legalEntity')->where('kind', $kind)->orderByDesc('days_to')->orderByDesc('edition')->first();
    }

    /**
     * What presses stays first. Among cards that press alike, the reader's own order.
     *
     * @param  array<int, array<string, mixed>>  $cards
     * @param  list<string>  $first
     * @return list<array<string, mixed>>
     */
    private static function ordered(array $cards, array $first): array
    {
        $place = array_flip($first);
        $of = static fn (array $card): int => $place[strtok($card['key'], '.')] ?? count($place);
        usort($cards, static fn (array $a, array $b): int => [Tower::presses($a['state']), $of($a)] <=> [Tower::presses($b['state']), $of($b)]);

        return $cards;
    }
}
