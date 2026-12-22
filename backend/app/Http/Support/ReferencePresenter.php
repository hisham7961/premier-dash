<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;

/** What a form and a taxonomy have in common, as a client needs it. Public knowledge, nobody's data. */
final class ReferencePresenter
{
    /** @return array<string, mixed> */
    public static function row(LegalFormDefinition|LegalTaxonomy $row): array
    {
        $waiting = $row->status === $row::DRAFT ? $row->requestWaiting() : null;
        $standing = $waiting === null ? (string) $row->status : 'waiting';
        $labels = [
            $row::DRAFT => ['en' => 'Draft', 'ar' => 'مسوّدة'],
            'waiting' => ['en' => 'Waiting for approval', 'ar' => 'بانتظار الاعتماد'],
            $row::APPROVED => ['en' => 'Approved', 'ar' => 'معتمد'],
            $row::RETIRED => ['en' => 'Withdrawn', 'ar' => 'مسحوب'],
        ][$standing];

        return [
            'id' => (int) $row->id,
            'authority_id' => (int) $row->authority_id,
            'authority' => $row->authority?->name,
            'authority_ar' => $row->authority?->name_ar ?? $row->authority?->name,
            'jurisdiction' => $row->jurisdiction?->code,
            'code' => (string) $row->code,
            'version' => (string) $row->version,
            'title' => (string) $row->title,
            'title_ar' => (string) $row->title_ar,
            'published_at' => (string) $row->published_at,
            // The periods it is for, by the day a period ends.
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'status' => (string) $row->status,
            'status_label' => $labels['en'],
            'status_label_ar' => $labels['ar'],
            'approved_by' => $row->approval?->decider?->signInLabel(),
            'approved_at' => $row->approval?->decided_at?->toIso8601String(),
            'request_id' => $waiting === null ? null : (int) $waiting->id,
            'may_change' => $standing === $row::DRAFT,
        ];
    }
}
