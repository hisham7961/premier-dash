<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Models\LegalEvidenceRequest;
use App\Models\LegalSource;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceText;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Asking a person for a text this platform could not read itself.
 *
 * One open request for a source however many times it could not be read, and it closes when a text
 * arrives or when the source starts answering again.
 */
final class EvidenceRequests
{
    /** A failure that may pass by itself. It is asked about only once the source counts as out of reach. */
    private const MAY_PASS = ['did_not_complete', 'server_error', 'host_does_not_resolve'];

    public function askAfter(LegalSource $source, LegalSourceCheck $check, ?LegalSourceText $text): ?LegalEvidenceRequest
    {
        $why = match (true) {
            ! $check->succeeded() => (string) $check->outcome,
            $text !== null && ! in_array($text->state, LegalSourceText::COMPARABLE, true) => (string) $text->state,
            default => null,
        };

        // Of what was found by itself only a paper nobody can read by machine is worth a person's time.
        if ($source->isObserved() && $why !== null && $why !== 'a_picture_of_a_text') {
            return null;
        }

        if ($why === null) {
            $this->withdraw($source);

            return null;
        }

        if (in_array($why, self::MAY_PASS, true) && $source->fresh()?->monitoring_state !== 'unreachable') {
            return null;
        }

        return LegalEvidenceRequest::query()
            ->where('legal_source_id', $source->id)
            ->where('state', LegalEvidenceRequest::OPEN)
            ->first()
            ?? LegalEvidenceRequest::query()->create([
                'legal_source_id' => $source->id,
                'legal_source_check_id' => $check->id,
                'why' => $why,
                'asked_at' => CarbonImmutable::now(),
                'state' => LegalEvidenceRequest::OPEN,
            ]);
    }

    /** A text somebody brought answers whatever was asked. One nobody can read answers nothing. */
    public function answerWith(LegalSourceText $text, User $by): ?LegalEvidenceRequest
    {
        if ($text->state !== LegalSourceText::READ) {
            return null;
        }

        $open = LegalEvidenceRequest::query()
            ->where('legal_source_id', $text->legal_source_id)
            ->where('state', LegalEvidenceRequest::OPEN)
            ->first();

        $open?->forceFill([
            'state' => LegalEvidenceRequest::ANSWERED,
            'answered_by' => $by->id,
            'answered_at' => CarbonImmutable::now(),
            'legal_source_text_id' => $text->id,
        ])->save();

        return $open;
    }

    /** The source answers again, so nobody has to bring its text. */
    private function withdraw(LegalSource $source): void
    {
        LegalEvidenceRequest::query()
            ->where('legal_source_id', $source->id)
            ->where('state', LegalEvidenceRequest::OPEN)
            ->update(['state' => LegalEvidenceRequest::WITHDRAWN, 'answered_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }
}
