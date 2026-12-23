<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Filings\PublishedLibrary;
use App\Domain\Legal\Filings\PublishedProof;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;
use App\Models\User;

/** What a form, a layout and a taxonomy have in common, as a client needs it. Public knowledge, nobody's data. */
final class ReferencePresenter
{
    /** @return array<string, mixed> */
    public static function row(LegalFormDefinition|LegalFormLayout|LegalTaxonomy $row): array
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
            // Made up to try the software. Nothing made with it is proof of anything.
            'test_only' => $row->isInvented(),
            'title' => (string) $row->title,
            'title_ar' => (string) $row->title_ar,
            'published_at' => (string) $row->published_at,
            // The periods it is for, by the day a period ends.
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'status' => (string) $row->status,
            'status_label' => $labels['en'],
            'status_label_ar' => $labels['ar'],
            'approved_by' => $row->approval?->decider?->name,
            'approved_at' => $row->approval?->decided_at?->toIso8601String(),
            'request_id' => $waiting === null ? null : (int) $waiting->id,
            'may_change' => $standing === $row::DRAFT,
            // The day its authority first accepted something made with it. Approved here is not proven.
            'proven_on' => $row->proven_on?->toDateString(),
        ];
    }

    /** @return array<string, mixed> a layout among others: also which form it is of and what kind of file it describes */
    public static function layout(LegalFormLayout $layout): array
    {
        return [
            ...self::row($layout),
            'form_definition_id' => (int) $layout->form_definition_id,
            'form' => $layout->form->named()['en'],
            'form_ar' => $layout->form->named()['ar'],
            'kind' => (string) $layout->kind,
            'format' => $layout->format(),
            'place_count' => count($layout->places),
        ];
    }

    /**
     * One version on its own page: also who wrote it, who asked for it to be approved, how many
     * others may take it into use, and what has proven it.
     *
     * @return array<string, mixed>
     */
    public static function whole(LegalFormDefinition|LegalFormLayout|LegalTaxonomy $row, User $reader): array
    {
        $waiting = $row->status === $row::DRAFT ? $row->requestWaiting()?->load('requester') : null;

        return [
            ...self::row($row),
            'written_by' => User::withTrashed()->whereKey($row->writers ?? [])->orderBy('name')->pluck('name')->all(),
            'asked_by' => $waiting?->requester?->name,
            'asked_at' => $waiting?->requested_at?->toIso8601String(),
            // Before anybody has asked, as it would be if this reader did.
            'may_approve' => $row->status === $row::DRAFT
                ? PublishedLibrary::othersWhoMayApprove($row, (int) ($waiting?->requested_by ?? $reader->id))
                : null,
            'proven_by' => self::provenBy($row),
        ];
    }

    /** @return list<array<string, mixed>> the filings that prove it, of those this reader may open */
    private static function provenBy(LegalFormDefinition|LegalFormLayout|LegalTaxonomy $row): array
    {
        return PublishedProof::behind($row)
            ->map(static fn (LegalFiling $filing): array => [
                'id' => (int) $filing->id,
                'legal_entity' => $filing->legalEntity?->name,
                'legal_entity_ar' => $filing->legalEntity?->name_ar ?? $filing->legalEntity?->name,
                ...FilingPresenter::period($filing->period_from, $filing->period_to),
            ])
            ->all();
    }
}
