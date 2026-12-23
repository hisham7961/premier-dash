<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whether what is described here of an authority's form, taxonomy or layout was ever proven right.
 *
 * Approving a version says that somebody read it and takes it into use. It does not say that the
 * authority takes what is made with it. Only an acceptance says that, in the authority's own words
 * and on record, and for a taxonomy only where a maintained validator had found the document valid.
 * What was invented for trying the software is nobody's, and no acceptance proves it. A real form in an
 * invented layout is not proven by one either: the authority was never handed that file.
 */
final class PublishedProof
{
    /** What an acceptance proves is written on the version it proves. The first day stays. */
    public static function from(LegalFilingSubmission $submission): void
    {
        if ($submission->outcome !== LegalFilingSubmission::ACCEPTED || $submission->outcome_source !== LegalFilingSubmission::EVIDENCE) {
            return;
        }

        $document = $submission->artifact;
        $versions = match ($document?->kind) {
            LegalFilingArtifact::FORM => $document->layout?->isInvented() === true ? [] : [$submission->filing?->form, $document->layout],
            LegalFilingArtifact::INSTANCE => $document->validation['outcome'] === FilingChecks::VALID ? [$document->taxonomy] : [],
            default => [],
        };

        foreach (array_filter($versions) as $version) {
            if (! $version->isInvented() && $version->proven_on === null) {
                $version->forceFill(['proven_on' => $submission->outcome_on])->save();
            }
        }
    }

    /**
     * The filings that prove it, of those whoever is asking may open.
     *
     * @return Collection<int, LegalFiling>
     */
    public static function behind(LegalFormDefinition|LegalFormLayout|LegalTaxonomy $version): Collection
    {
        if ($version->proven_on === null) {
            return new Collection;
        }

        $made = LegalFilingArtifact::query()->select('id');
        $documents = match ($version::class) {
            LegalTaxonomy::class => $made->where('taxonomy_id', '=', $version->id)->where('validation->outcome', '=', FilingChecks::VALID),
            LegalFormLayout::class => $made->where('layout_id', '=', $version->id),
            default => $made->where('kind', '=', LegalFilingArtifact::FORM)
                ->where(static fn (Builder $query) => $query->whereNull('layout_id')->orWhereIn('layout_id', LegalFormLayout::query()->real()->select('id')))
                ->whereIn('legal_filing_id', LegalFiling::query()->select('id')->where('form_definition_id', '=', $version->id)),
        };

        return LegalFiling::query()
            ->with(['legalEntity', 'authority'])
            ->whereIn('id', LegalFilingSubmission::query()->select('legal_filing_id')
                ->where('outcome', '=', LegalFilingSubmission::ACCEPTED)
                ->where('outcome_source', '=', LegalFilingSubmission::EVIDENCE)
                ->whereIn('artifact_id', $documents))
            ->orderByDesc('period_to')
            ->orderByDesc('id')
            ->get();
    }
}
