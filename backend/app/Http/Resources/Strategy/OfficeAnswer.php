<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Reporting\ExportNames;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefRead;
use App\Domain\Strategy\Office\BriefSettings;
use App\Domain\Strategy\Office\BriefTelling;
use App\Domain\Strategy\Office\OfficePages;
use App\Domain\Strategy\Office\OfficeTold;
use App\Domain\Strategy\Said;
use App\Models\ReportExport;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefSetting;
use App\Models\StrategyMeeting;
use App\Models\User;

/** What the executive office answers, in one shape for every page and the phone. */
final class OfficeAnswer
{
    /**
     * One brief in a list: what it is and who answered it, and nothing of what it holds.
     *
     * @param  array<string, mixed>|null  $marks
     * @return array<string, mixed>
     */
    public static function brief(StrategyBrief $brief, ?array $marks = null): array
    {
        return [
            'id' => (int) $brief->id, 'kind' => $brief->kind, 'title' => OfficeTold::titleOf($brief), 'slot' => $brief->slot, 'edition' => $brief->edition,
            'from' => $brief->days_from->toDateString(), 'to' => $brief->days_to->toDateString(), 'severity' => $brief->severity,
            'because' => $brief->because, 'made_at' => $brief->made_at->toIso8601String(), 'link' => OfficePages::brief($brief), 'marks' => $marks,
        ];
    }

    /**
     * @param  array<string, mixed>  $marks
     * @return array<string, mixed>
     */
    public static function whole(BriefRead $read, array $marks, ?int $later): array
    {
        $coverage = $read->brief->coverage;

        return [
            ...self::brief($read->brief, $marks), ...$read->jsonSerialize(),
            'evidence' => EvidenceAnswer::of($read->evidence), 'later_edition' => $later,
            'rests_on' => ['profile_version' => $coverage['profile_version'] ?? null, 'sources' => array_map(self::source(...), $coverage['sources'] ?? [])],
        ];
    }

    /**
     * What it was written from, in the words the guardians have for it.
     *
     * @param  array{source: string, state: string, last_read: string|null}  $kept
     * @return array<string, mixed>
     */
    private static function source(array $kept): array
    {
        return [...$kept, 'name' => Said::of('strategy_guard.sources.'.$kept['source']), 'state_said' => Said::of('strategy_guard.standing.'.$kept['state'])];
    }

    /** @return array<string, mixed> */
    public static function settings(StrategyBriefSetting $setting): array
    {
        $rhythms = array_map(static fn (array $one): array => array_diff_key($one, ['since' => null]), BriefSettings::rhythms($setting->rhythms));
        $standIn = $setting->stand_in_id === null ? null : User::query()->find($setting->stand_in_id);

        return [
            'rhythms' => $rhythms, 'puts_first' => $setting->puts_first, 'language' => $setting->language, 'tells_from' => $setting->tells_from,
            'answer_within_hours' => $setting->answer_within_hours, 'paused_until' => $setting->paused_until?->toDateString(),
            'stand_in' => $standIn === null ? null : ['id' => (int) $standIn->id, 'name' => $standIn->name, 'may_still_see_it' => BriefTelling::mayRead($standIn, (int) $setting->legal_entity_id)],
            'kinds' => array_map(static fn (string $kind): array => ['kind' => $kind, 'name' => BriefKinds::named($kind)], BriefKinds::WITH_A_RHYTHM),
            'sections' => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_office.sections.'.$one)], BriefSettings::SECTIONS),
        ];
    }

    /** @return array<string, mixed> */
    public static function meeting(StrategyMeeting $meeting, User $reader): array
    {
        $reports = ReportExport::query()->whereKey($meeting->reports)->where('user_id', $reader->id)->orderBy('id')->get();

        return [
            'id' => (int) $meeting->id, 'brief_id' => (int) $meeting->brief_id, 'language' => $meeting->language, 'conversation_id' => $meeting->ai_conversation_id,
            'opened_at' => $meeting->opened_at->toIso8601String(), 'ended_at' => $meeting->ended_at?->toIso8601String(),
            // The files themselves are opened where every file is, and judged there again.
            'reports' => $reports->map(static function (ReportExport $one): array {
                $name = ExportNames::of($one);

                return ['id' => (int) $one->id, 'name' => $name['en'], 'name_ar' => $name['ar'], 'format' => $one->format, 'status' => $one->status, 'made_at' => $one->created_at?->toIso8601String()];
            })->all(),
            'reports_gone' => count($meeting->reports) - $reports->count(),
        ];
    }
}
