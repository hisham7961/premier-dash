<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalFilingSubmission;
use Carbon\CarbonImmutable;

/**
 * What an authority's system answered about a filing when this platform asked it by itself, told once.
 *
 * Whoever asks by hand reads the answer where they asked. It says which filing, and whether it was
 * accepted or rejected or that somebody has to read the answer. Why is read on the filing's page.
 */
final class FilingAnswerNotices
{
    use BidiText;

    /** One that nobody was told of for longer is found on the filing and is no longer news. */
    private const DAYS = 7;

    private const SEVERITY = [LegalFilingSubmission::ACCEPTED => 'info', LegalFilingSubmission::REJECTED => 'danger', LegalFilingSubmission::UNREAD => 'warning'];

    /** @return list<Candidate> */
    public function of(LegalEntity $entity): array
    {
        // Whatever became of a company's account in the meantime. It is told only to whoever holds that company.
        return LegalFilingSubmission::query()->withoutCompanyScope()
            ->where('legal_entity_id', $entity->id)
            ->whereNull('asked_by')
            ->where('asked_at', '>=', CarbonImmutable::now()->subDays(self::DAYS))
            // An answer nobody could read is settled as soon as a person has recorded what was decided.
            ->where(static fn ($answered) => $answered
                ->where('asked_came_to', LegalFilingSubmission::DECIDED)
                ->orWhere(static fn ($unread) => $unread->where('asked_came_to', LegalFilingSubmission::UNREAD)->whereNull('outcome')))
            ->with(['filing' => static fn ($query) => $query->withoutCompanyScope()->with(['form', 'obligation.rule', 'company', 'legalEntity'])])
            ->orderBy('id')
            ->get()
            ->map(fn (LegalFilingSubmission $row): Candidate => $this->notice($row, $entity))
            ->all();
    }

    private function notice(LegalFilingSubmission $row, LegalEntity $entity): Candidate
    {
        $filing = $row->filing;
        $answer = $row->outcome ?? LegalFilingSubmission::UNREAD;
        $called = $filing->form?->named() ?? $filing->obligation?->called() ?? [];
        $said = static fn (string $part, string $language): string => (string) __("monitoring.notice_filing.{$answer}.{$part}", [
            'whose' => self::isolated($filing->whose()->displayName($language)),
            'what' => self::isolated($called[$language] ?? $filing->form_code),
            'period' => PeriodName::between($filing->period_from->toDateString(), $filing->period_to->toDateString(), $language, within: true),
            'on' => $row->outcome_on === null ? '' : PeriodName::day($row->outcome_on->toDateString(), $language),
        ], $language);

        return new Candidate(
            type: NotificationTypes::LEGAL_FILING_ANSWERED,
            companyId: $row->book()->companyId,
            // Another answer that nobody can read is news again. The same one over again is not.
            dedupeKey: "filing_answer:{$row->id}:{$answer}".($row->outcome === null ? ':'.self::whatItSaid($row->lastHeard() ?? []) : ''),
            severity: self::SEVERITY[$answer],
            title: $said('title', 'en'),
            titleAr: $said('title', 'ar'),
            body: $said('body', 'en'),
            bodyAr: $said('body', 'ar'),
            data: ['filing_id' => (int) $filing->id, 'submission_id' => (int) $row->id, 'answer' => $answer],
            deepLink: RecordPage::of(RecordPage::about($filing), (int) $entity->id),
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            // Reading an answer and recording what it says is for whoever may do that.
            alsoRequires: $row->outcome === null ? [Permissions::TAX_PREPARE_RETURNS] : [],
            companyDecides: $row->book()->companyId !== null,
        );
    }

    /** @param  array<string, mixed>  $heard */
    private static function whatItSaid(array $heard): string
    {
        // An answer as it came can hold the moment it was given, and then no two are alike.
        return substr(hash('sha256', (string) json_encode([$heard['outcome'] ?? null, $heard['on'] ?? null, $heard['reason'] ?? null])), 0, 16);
    }
}
