<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalRisk;
use App\Models\Scopes\LegalEntityScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A risk's statutory deadline is approaching, or has passed — V4 §21 R21.10.
 *
 * *"Record the discovery date and the statutory deadline as separate dated fields, and raise an
 * alert through the existing notification path as a deadline approaches or passes, without putting
 * the penalty amount in the push body."*
 *
 * ## What is in the push, and what is not
 *
 * The last clause is the whole design. A push notification is read on a lock screen, by whoever is
 * holding the phone, and it leaves this platform's permissions behind entirely — so a push that
 * carried "KWD 5,000 penalty: late VAT return, Al-X Trading" would publish a figure gated behind
 * `legal.view_financial_exposure` and a party gated behind `legal.view_sensitive_parties` to
 * anybody who glanced at the screen.
 *
 * So the candidate carries a record id, a count of days and nothing else that identifies anything.
 * The title is the kind of thing that happened. The risk's own title, its description, its penalty
 * and its counterparty stay behind the authentication, on the screen the deep link opens, where
 * both gates apply. `PushMessage` enforces the same rule on every type; this one simply has nothing
 * to withhold.
 *
 * ## Why the detector resolves a company
 *
 * `NotificationDispatcher` decides who hears a candidate with `canAccessCompany()`, and knows
 * nothing about legal entities. A candidate with no company reaches every reader holding the type's
 * permission — which for a legal deadline would be every `legal.view` holder in the business,
 * including those with no access to the entity the deadline belongs to. So the detector resolves
 * each entity to a company it is VERIFIED against and raises the candidate there. An entity with no
 * verified company raises nothing, which is the honest outcome: there is nobody the dispatcher
 * could deliver to without widening the audience past what the scope allows.
 *
 * ## The module boundary
 *
 * `Notifications` may not depend on `Legal`. It reads `App\Models\LegalRisk`, which is a model
 * rather than a module, and asks it `stillOpen()` and `authoritative()` rather than naming the
 * vocabularies those scopes hold — which is why those scopes exist on the model.
 */
final class LegalDeadlineDetector implements Detector
{
    use BidiText;

    /**
     * How far ahead to look.
     *
     * Each recipient's own rule narrows this through the days threshold, exactly as the expiring-
     * stock detector works; this only decides how far ahead to search. Ninety days because a
     * statutory filing is commonly set a quarter in advance, and a deadline nobody heard about
     * until a fortnight before is one somebody has already failed to plan for.
     */
    private const WINDOW_DAYS = 90;

    /** How far past a deadline to keep saying so. */
    private const OVERDUE_DAYS = 365;

    public function type(): string
    {
        return NotificationTypes::LEGAL_DEADLINE_APPROACHING;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday();
        $companies = $this->companiesByEntity();

        $risks = LegalRisk::query()
            ->withoutGlobalScope(LegalEntityScope::class)
            ->stillOpen()
            ->authoritative()
            ->whereNotNull('statutory_deadline')
            ->whereBetween('statutory_deadline', [
                $today->subDays(self::OVERDUE_DAYS)->toDateString(),
                $today->addDays(self::WINDOW_DAYS)->toDateString(),
            ])
            ->orderBy('statutory_deadline')
            ->get(['id', 'legal_entity_id', 'severity', 'statutory_deadline', 'remediation_state']);

        foreach ($risks as $risk) {
            $companyId = $companies[(int) $risk->legal_entity_id] ?? null;

            if ($companyId === null) {
                /*
                 * No verified company, so there is nobody the dispatcher could deliver this to
                 * without widening the audience past what the entity's scope allows. Silence is
                 * the honest outcome; the risk is still on the register, where a reader of that
                 * entity sees it.
                 */
                continue;
            }

            /*
             * Both ends rebuilt as a date in the business timezone before the subtraction.
             * `statutory_deadline` is cast as a date, so Eloquent hands it back at midnight in the
             * APPLICATION's timezone while `businessToday()` is midnight in the business's — and
             * three hours of offset is enough for the truncation to land a day out. A "due in 0
             * days" alert that fires the day after the deadline is the one failure this whole
             * detector exists to prevent.
             */
            $deadline = CarbonImmutable::parse(
                $risk->statutory_deadline->toDateString(),
                $today->getTimezone(),
            )->startOfDay();

            $days = (int) $today->diffInDays($deadline, absolute: false);
            $passed = $days < 0;

            yield new Candidate(
                type: $this->type(),
                companyId: $companyId,

                /*
                 * Per risk per day. The days remaining change daily and a stale alert saying "due
                 * in fourteen days" three weeks later is worse than none — the same reasoning the
                 * expiring-stock key is built on.
                 */
                dedupeKey: 'legal_deadline:'.$risk->id.':'.$today->toDateString(),

                // A passed statutory deadline is a breach in progress, whatever the severity of the
                // risk behind it; an approaching one is a warning until it is close.
                severity: $passed || $days <= 7 ? 'danger' : 'warning',

                /*
                 * No title, no party, no figure. "A compliance deadline" is the whole of what is
                 * said outside the authentication, and the risk's own words are on the screen the
                 * deep link opens, where both gates apply.
                 */
                title: $passed
                    ? 'A compliance deadline has passed'
                    : "A compliance deadline falls in {$days} days",
                titleAr: $passed
                    ? 'انقضى موعد نظامي للامتثال'
                    : "يحلّ موعد نظامي للامتثال خلال {$days} يوماً",
                body: $passed
                    ? 'A recorded risk passed its statutory deadline '.abs($days).' days ago and is still open.'
                    : 'A recorded risk reaches its statutory deadline on '
                        .self::isolated($risk->statutory_deadline->toDateString()).'.',
                bodyAr: $passed
                    ? 'مخاطرة مسجَّلة انقضى موعدها النظامي قبل '.abs($days).' يوماً ولا تزال مفتوحة.'
                    : 'مخاطرة مسجَّلة يحلّ موعدها النظامي في '
                        .self::isolated($risk->statutory_deadline->toDateString()).'.',

                /*
                 * A record id and two dates. Deliberately no title, no description, no penalty, no
                 * currency and no counterparty: `data` is stored on the notification row and
                 * travels to every client that lists it, and the notifications table has no notion
                 * of either of the register's two narrower grants.
                 */
                data: [
                    'legal_risk_id' => (int) $risk->id,
                    'legal_entity_id' => (int) $risk->legal_entity_id,
                    'statutory_deadline' => $risk->statutory_deadline->toDateString(),
                    'days_remaining' => $days,
                    'severity' => (string) $risk->severity,
                    'remediation_state' => (string) $risk->remediation_state,
                ],

                // The register, which is behind the authentication and applies both gates.
                deepLink: '/legal/risks/'.$risk->id,

                // "Tell me 30 days out" means: tell me when there are at most 30 days left.
                days: $days,
                daysComparison: 'at_most',

                /*
                 * A position rather than an event: the deadline did not happen today, it is simply
                 * still true today. Age-exempting it is what stops a deadline recorded months ago
                 * from being discarded as stale the first time it comes into the window.
                 */
                ageExempt: true,
                announceOnFirstRun: true,
                legalEntityId: (int) $risk->legal_entity_id,
            );
        }
    }

    /**
     * One company per legal entity, for the dispatcher to decide an audience with.
     *
     * The lowest verified company id, chosen for stability rather than for meaning: an entity
     * verified against three companies would otherwise raise its deadline under whichever one the
     * database happened to return first, and the dedupe key would then let the same deadline
     * through again under a different company tomorrow.
     *
     * @return array<int, int>
     */
    private function companiesByEntity(): array
    {
        return DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->groupBy('legal_entity_id')
            ->select(['legal_entity_id', DB::raw('min(company_id) as company_id')])
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->legal_entity_id => (int) $row->company_id,
            ])
            ->all();
    }
}
