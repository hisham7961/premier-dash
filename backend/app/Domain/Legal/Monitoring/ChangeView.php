<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\WhoHasIt;
use App\Models\LegalChangeImpact;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceText;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A change in an official text as every client is given it.
 *
 * The law half is the same for everybody. The impact is read through the reader's own grant, so two
 * readers of one change see one text and each their own entities.
 */
final class ChangeView
{
    public const LOADS = [
        'source.jurisdiction:id,code,level,name,name_ar,country_code',
        'beforeVersion:id,version_label,effective_from',
        'reader:id,name',
        'decider:id,name',
        'approval:id,status,requested_by,payload_digest,expires_at',
    ];

    /**
     * @param  Collection<int, LegalSourceChange>  $changes
     * @return list<array<string, mixed>>
     */
    public static function many(Collection $changes): array
    {
        $tasks = Task::query()->withoutGlobalScope(TaskScope::class)
            ->where('subject_type', (new LegalSourceChange)->getMorphClass())
            ->where('kind', Task::SOURCE_REVIEW)
            ->whereIn('subject_id', $changes->modelKeys())
            ->with('assignee:id,name')
            ->orderBy('id')
            ->get()
            ->keyBy('subject_id');
        $concerned = LegalChangeImpact::query()
            ->whereIn('legal_source_change_id', $changes->modelKeys())
            ->selectRaw('legal_source_change_id, count(*) as entities')
            ->groupBy('legal_source_change_id')
            ->pluck('entities', 'legal_source_change_id');

        return $changes->map(static fn (LegalSourceChange $change): array => self::summary(
            $change,
            $tasks->get($change->id),
            (int) ($concerned[$change->id] ?? 0),
        ))->values()->all();
    }

    /** @return array<string, mixed> */
    public static function whole(LegalSourceChange $change): array
    {
        $change->loadMissing([
            ...self::LOADS, 'afterText', 'beforeText', 'suggestion',
            'recommendations.rule', 'recommendations.ruleVersion.rule', 'recommendations.draftedVersion:id,version_label,status', 'recommendations.proposer:id,name', 'recommendations.decider:id,name',
        ]);

        return self::many(new Collection([$change]))[0] + [
            'comparison' => $change->comparison,
            'before' => $change->beforeText instanceof LegalSourceText ? self::text($change->beforeText) : null,
            'after' => $change->afterText instanceof LegalSourceText ? self::text($change->afterText) : null,
            // Written by a model and read by nobody: beside the reading, and never in place of it.
            'suggestion' => $change->suggestion === null ? null : [
                'en' => $change->suggestion->words,
                'ar' => $change->suggestion->words_ar,
                'model' => $change->suggestion->model,
                'written_at' => $change->suggestion->written_at->toIso8601String(),
            ],
            'recorded_version_id' => $change->recorded_version_id === null ? null : (int) $change->recorded_version_id,
            'recommendations' => $change->recommendations->sortBy('id')->map(self::recommendation(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function recommendation(LegalChangeRecommendation $row): array
    {
        $version = $row->ruleVersion;

        return [
            'id' => (int) $row->id,
            'kind' => Worded::of('recommendation', $row->kind),
            'state' => Worded::of('recommendation_state', $row->state),
            'from' => Worded::of('recommendation_from', $row->provenance),
            'confidence' => $row->confidence === null ? null : (string) $row->confidence,
            'rule' => $version === null ? null : [
                'id' => (int) $version->legal_rule_id,
                'key' => $version->rule?->key,
                'title' => $version->rule?->title,
                'title_ar' => $version->rule?->title_ar,
                'version_id' => (int) $version->id,
                'version_label' => $version->version_label,
                'status' => $version->status,
                'rate' => $version->rule?->kind === RuleOutcome::RATE ? ($version->outcome['rate'] ?? null) : null,
            ],
            'article' => $row->article,
            'what' => $row->what,
            'proposed' => $row->proposed,
            'proposed_by' => $row->proposer?->name,
            'decided_by' => $row->decider?->name,
            'decided_at' => $row->decided_at?->toIso8601String(),
            'decision_note' => $row->decision_note,
            'drafted_version_id' => $row->drafted_version_id === null ? null : (int) $row->drafted_version_id,
            'drafted' => $row->draftedVersion?->only(['id', 'version_label', 'status']),
        ];
    }

    /**
     * How a copy came and what was read in it, never its words.
     *
     * @return array<string, mixed>
     */
    public static function text(LegalSourceText $text): array
    {
        return [
            'id' => (int) $text->id,
            'came_from' => $text->came_from,
            'from' => Worded::of('text_from', $text->came_from),
            'obtained_at' => $text->obtained_at->toIso8601String(),
            'original_name' => $text->original_name,
            'content_type' => $text->content_type,
            'bytes' => $text->bytes,
            'pages' => $text->pages,
            'state' => Worded::of('text_state', $text->state),
            'truncated' => $text->truncated,
            // What stands on them is not among the words, because a law is never read from a picture.
            'picture_pages' => $text->picture_pages,
            // What the text tries to say to an assistant. Nothing acts on it, and whoever reads the
            // source is told that it is there.
            'flags' => $text->flags ?? [],
            'addresses_an_assistant' => $text->addressesAnAssistant(),
            'file_digest' => $text->file_digest,
            'is_intact' => $text->isIntact(),
        ];
    }

    /** @return array<string, mixed> */
    private static function summary(LegalSourceChange $change, ?Task $task, int $entities): array
    {
        /** @var LegalSource $source */
        $source = $change->source;
        $found = $change->comparison ?? [];

        return [
            'id' => (int) $change->id,
            'source' => [
                'id' => (int) $source->id,
                'review_state' => Worded::of('review_state', $source->review_state),
                'name' => $source->name,
                'name_ar' => $source->name_ar,
                'country_code' => $source->country_code,
                'trust_tier' => $source->trust_tier,
                // Where it is not, a comparison names the official text it was made with.
                'is_authoritative' => $source->isAuthoritative(),
                'jurisdiction' => $source->jurisdiction?->only(['id', 'code', 'name', 'name_ar']),
            ],
            'detected_at' => $change->detected_at->toIso8601String(),
            'found_by' => Worded::of('found_by', $change->found_by),
            'before_version' => $change->beforeVersion === null ? null : [
                'id' => (int) $change->beforeVersion->id,
                'version_label' => $change->beforeVersion->version_label,
                'effective_from' => $change->beforeVersion->effective_from?->toDateString(),
            ],
            'size' => array_map(intval(...), array_intersect_key($found, array_flip(['changed', 'added', 'removed']))),
            'kind' => Worded::of('change_kind', $change->change_kind),
            'takes_effect_on' => $change->takes_effect_on?->toDateString(),
            'reading_note' => $change->reading_note,
            'read_by' => $change->reader?->name,
            'read_at' => $change->read_at?->toIso8601String(),
            'state' => Worded::of('change_state', $change->state),
            'approval' => $change->approval === null ? null : [
                'id' => (int) $change->approval->id,
                'status' => $change->approval->status,
                'requested_by' => (int) $change->approval->requested_by,
            ],
            'decided_by' => $change->decider?->name,
            'decided_at' => $change->decided_at?->toIso8601String(),
            'decision_note' => $change->decision_note,
            'task' => $task === null ? null : [
                'id' => (int) $task->id,
                'state' => $task->state,
                'target_on' => $task->target_on?->toDateString(),
                'assignee' => $task->assigned_deployment_id === null ? $task->assignee?->only(['id', 'name']) : ['id' => null, 'name' => (string) WhoHasIt::named($task, Auth::user())],
            ],
            // Only the entities this reader reaches are counted, so the number is not the whole of it
            // for everybody and the client says "yours".
            'entities_concerned' => $entities,
        ];
    }
}
