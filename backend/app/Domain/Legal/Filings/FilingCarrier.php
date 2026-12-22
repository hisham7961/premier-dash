<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardCarrier;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingEndpoint;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** One approved document on its way to one authority's own address, by the connection there is to it. */
final class FilingCarrier implements OutwardCarrier
{
    private ?string $bytes = null;

    public function __construct(
        private readonly FilingConnectors $connectors,
        private readonly LegalFilingEndpoint $endpoint,
        private readonly LegalFilingArtifact $document,
    ) {}

    public function unmet(OutwardAct $act, User $by): array
    {
        $this->bytes = (string) Storage::disk((string) config('premier.exports.disk', 'local'))->get((string) $this->document->export?->file_path);

        return array_values(array_filter([
            $this->connectors->has((string) $this->endpoint->connector) ? null : 'no_connector',
            // Of the bytes in hand, and not of the ones that were looked at a moment ago.
            hash('sha256', $this->bytes) === $this->document->content_sha256 ? null : 'file_not_as_approved',
        ]));
    }

    public function carry(OutwardAct $act): array
    {
        return $this->connectors->get((string) $this->endpoint->connector)->send($this->endpoint, new FilingEnvelope(
            bytes: (string) $this->bytes,
            format: (string) $this->document->format,
            sha256: (string) $this->document->content_sha256,
            about: (array) $act->payload,
            idempotencyKey: hash('sha256', $act->subjectId.':'.$this->document->content_sha256),
        ));
    }
}
