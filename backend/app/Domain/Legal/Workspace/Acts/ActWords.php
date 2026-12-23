<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Acts;

use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\PeriodName;
use App\Models\BooksAuditFinding;
use App\Models\ComplianceRecord;
use App\Models\LegalAdviceRequest;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use Illuminate\Database\Eloquent\Model;

/**
 * What a proposed act is about, in both languages.
 *
 * By the kind of record and the day on it. A party's name and a letter's subject are what somebody
 * wrote, and stay on the record for whoever may open it.
 */
final class ActWords
{
    /** @return array{en: string, ar: string} */
    public static function about(Model $record): array
    {
        $said = [];

        foreach (['en', 'ar'] as $locale) {
            $said[$locale] = match (true) {
                $record instanceof LegalObligation => (string) __('legal_acts.about.duty', [
                    'what' => (RuleCitation::topics()[(string) $record->topic] ?? [$locale => (string) $record->topic])[$locale],
                    'period' => (string) $record->period_key,
                ], $locale),
                $record instanceof LegalEntityRegistration => (string) __('legal_acts.about.registration', [
                    'what' => OfficerWords::registration((string) $record->kind, $locale),
                    'day' => $record->effective_to === null ? '' : PeriodName::day($record->effective_to->toDateString(), $locale),
                ], $locale),
                $record instanceof LegalCorrespondence => (string) __('legal_acts.about.letter', ['day' => PeriodName::dayOrWords((string) $record->responseDueOn(), $locale), 'number' => (string) $record->id], $locale),
                $record instanceof ComplianceRecord => (string) __('legal_acts.about.contract', ['number' => (string) $record->id], $locale),
                $record instanceof LegalAdviceRequest => (string) __('legal_acts.about.papers', ['number' => (string) $record->id], $locale),
                $record instanceof BooksAuditFinding => (string) __('legal_acts.about.finding', ['number' => (string) $record->id], $locale),
                default => (string) __('legal_acts.about.something', [], $locale),
            };
        }

        return $said;
    }
}
