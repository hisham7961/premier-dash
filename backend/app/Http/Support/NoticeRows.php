<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Navigation\PageAccess;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

/** What both clients are told of a notice, wherever one is listed. */
final class NoticeRows
{
    /**
     * @param  Collection<int, Notification>  $notices  with `acknowledger` at hand
     * @param  list<int>  $allowed  the companies the reader may see right now
     * @return list<array<string, mixed>>
     */
    public static function of(Collection $notices, array $allowed, User $reader): array
    {
        $locale = app()->getLocale();
        $answers = ! $reader->isFromOutside();
        $companiesFor = LegalEntityContext::companiesFor(
            $notices->pluck('legal_entity_id')->filter()->map(intval(...))->unique()->values()->all(),
            $allowed,
        );

        $opens = app(PageAccess::class)->openAmong($reader, $notices->pluck('deep_link', 'id')->all());

        return $notices->map(static fn (Notification $n): array => [
            'id' => $n->id,
            'type' => $n->type,
            'severity' => $n->severity,
            'title' => $locale === 'ar' ? ($n->title_ar ?? $n->title) : $n->title,
            'body' => $locale === 'ar' ? ($n->body_ar ?? $n->body) : $n->body,
            'title_en' => $n->title,
            'title_ar' => $n->title_ar,
            'body_en' => $n->body,
            'body_ar' => $n->body_ar,
            'data' => $n->data,
            // A page that is not its reader's is not offered. What the notice says stays.
            'deep_link' => $opens[$n->id] ? $n->deep_link : null,
            'company_id' => $n->company_id,
            'legal_entity_id' => $n->legal_entity_id,
            // One of these has to be selected for the page it opens to show what it is about. What one
            // company keeps or has in its books opens on that company, and on no other of the same entity.
            'companies' => $n->legal_entity_id === null || $n->company_decides
                ? array_values(array_filter([$n->company_id]))
                : ($companiesFor[$n->legal_entity_id] ?? []),
            'level' => $n->level,
            // A notice somebody has to take on, and has not yet. Reading it is not answering it, and nobody
            // from outside takes on what the business has to do.
            'needs_answer' => $answers && $n->acknowledged_at === null
                && NotificationTypes::escalatesTo((string) $n->type) !== null,
            'acknowledged_at' => $n->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $n->acknowledger?->name,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ])->values()->all();
    }
}
