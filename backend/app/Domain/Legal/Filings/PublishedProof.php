<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whether what is described here of an authority's form or taxonomy was ever proven right.
 *
 * Approving a version says that somebody read it and takes it into use. It does not say that the
 * authority takes what is made with it. Only an acceptance says that, in the authority's own words
 * and on record, and for a taxonomy only where a maintained validator had found the document valid.
 * What was invented for trying the software is nobody's, and no acceptance proves it.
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
        $version = match ($document?->kind) {
            LegalFilingArtifact::FORM => $submission->filing?->form,
            LegalFilingArtifact::INSTANCE => $document->validation['outcome'] === FilingChecks::VALID ? $document->taxonomy : null,
            default => null,
        };

        if ($version !== null && ! $version->isInvented() && $version->proven_on === null) {
            $version->forceFill(['proven_on' => $submission->outcome_on])->save();
        }
    }

    /**
     * The filings that prove it, of those whoever is asking may open.
     *
     * @return Collection<int, LegalFiling>
     */
    public static function behind(LegalFormDefinition|LegalTaxonomy $version): Collection
    {
        if ($version->proven_on === null) {
            return new Collection;
        }

        $documents = LegalFilingArtifact::query()->select('id')->when(
            $version instanceof LegalTaxonomy,
            static fn (Builder $query) => $query->where('taxonomy_id', '=', $version->id)->where('validation->outcome', '=', FilingChecks::VALID),
            static fn (Builder $query) => $query->where('kind', '=', LegalFilingArtifact::FORM)
                ->whereIn('legal_filing_id', LegalFiling::query()->select('id')->where('form_definition_id', '=', $version->id)),
        );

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
