<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalEntity;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerRun;
use App\Models\LegalOutwardAttempt;

/**
 * What the legal officer left for people: work it made, a run that did not get through, and an attempt
 * outside that nobody has heard back about.
 *
 * How many of each, and never what any of them says.
 */
final class OfficerNotices
{
    use BidiText;

    /** @return list<Candidate> */
    public function of(LegalEntity $entity, DetectionWindow $window): array
    {
        $since = $window->now->subHours((int) config('premier.notifications.max_event_age_hours', 48));
        $told = [];

        $runs = LegalOfficerRun::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->whereIn('state', LegalOfficerRun::ENDED)
            ->where('finished_at', '>=', $since)
            // A reading of texts or a search it only began has left nobody anything yet.
            ->withCount(['items as made_count' => static fn ($query) => $query->where('part', '=', LegalOfficerItem::MADE)->whereNotIn('kind', ['rule_drafts', 'source_search'])])
            ->orderBy('id')
            ->get();

        foreach ($runs as $run) {
            $through = in_array($run->state, [LegalOfficerRun::FINISHED, LegalOfficerRun::INCOMPLETE], true);

            // A run that got through and made nothing is on its page for whoever looks.
            if ($through && (int) $run->made_count === 0) {
                continue;
            }

            $told[] = $this->notice($entity, $through ? 'made' : (string) $run->state, 'legal_officer_run:'.$run->id, $through ? 'info' : 'warning', [
                'officer_run_id' => (int) $run->id,
                'count' => (int) $run->made_count,
            ], (string) RecordPage::about($run), (array) $run->company_ids === [] ? null : (int) $run->company_ids[0]);
        }

        $attempts = LegalOutwardAttempt::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->where('state', '=', LegalOutwardAttempt::UNKNOWN)
            ->where('created_at', '>=', $since)
            ->orderBy('id')
            ->get();

        foreach ($attempts as $attempt) {
            $told[] = $this->notice($entity, 'unanswered', 'legal_outward_attempt:'.$attempt->id, 'danger', [
                'outward_attempt_id' => (int) $attempt->id,
                'count' => 1,
            ], (string) RecordPage::about($attempt), $attempt->company_id === null ? null : (int) $attempt->company_id);
        }

        return $told;
    }

    /** @param  array<string, mixed>  $data */
    public function stands(array $data): bool
    {
        return isset($data['outward_attempt_id'])
            ? LegalOutwardAttempt::query()->whereKey((int) $data['outward_attempt_id'])->where('state', '=', LegalOutwardAttempt::UNKNOWN)->exists()
            : LegalOfficerRun::query()->whereKey((int) ($data['officer_run_id'] ?? 0))->exists();
    }

    /** @param  array<string, mixed>  $data */
    private function notice(LegalEntity $entity, string $what, string $key, string $severity, array $data, string $page, ?int $company): Candidate
    {
        $body = static fn (string $locale): string => trans_choice('officer.notice.'.$what.'.body', max(1, (int) $data['count']), [
            'whose' => self::isolated($entity->displayName($locale)),
            'count' => (int) $data['count'],
        ], $locale);

        return new Candidate(
            type: NotificationTypes::LEGAL_OFFICER,
            companyId: $company,
            dedupeKey: $key,
            severity: $severity,
            title: (string) __('officer.notice.'.$what.'.title', [], 'en'),
            titleAr: (string) __('officer.notice.'.$what.'.title', [], 'ar'),
            body: $body('en'),
            bodyAr: $body('ar'),
            data: $data,
            deepLink: $page,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
        );
    }
}
