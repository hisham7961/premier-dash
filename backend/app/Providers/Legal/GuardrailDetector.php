<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\Detectors\ReadsTheMirror;
use App\Domain\Notifications\Detectors\ReportsTruncation;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalGuardrailDecision;
use App\Models\Scopes\GuardrailScope;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use Carbon\CarbonImmutable;

/**
 * A guardrail warned about an operation, held it or refused it.
 *
 * What is said is the kind of operation and what became of it. Not whose, not which report, not
 * which policy and not what was on record: a notification is stored and pushed, and leaves behind
 * the permissions that keep those apart. They are on the page it opens.
 *
 * An operation that simply went ahead under a policy that watches is nobody's news and is not here.
 */
final class GuardrailDetector implements Detector, ReportsTruncation
{
    use ReadsTheMirror;

    public function type(): string
    {
        return NotificationTypes::LEGAL_GUARDRAIL;
    }

    public function detect(DetectionWindow $window): iterable
    {
        // The schedule runs as nobody. Every row read here goes out to one company's readers and
        // nobody else's, which is what the scope would have done.
        $decisions = $this->atMost(
            LegalGuardrailDecision::query()
                ->withoutGlobalScope(GuardrailScope::class)
                ->whereIn('effect', [LegalGuardrailDecision::WARNED, LegalGuardrailDecision::HELD, LegalGuardrailDecision::BLOCKED])
                ->where('decided_at', '>=', $window->appearedSince())
                ->orderByDesc('id'),
            $this->readLimit(),
        );

        foreach ($decisions as $decision) {
            yield $this->about($decision, (string) $decision->effect, CarbonImmutable::instance($decision->decided_at), $window);
        }

        yield from $this->unanswered($window);
    }

    /** @return iterable<Candidate> */
    private function unanswered(DetectionWindow $window): iterable
    {
        $tasks = Task::query()
            ->withoutGlobalScope(TaskScope::class)
            ->where('kind', Task::GUARDRAIL_ESCALATION)
            ->whereIn('state', Task::LIVE)
            ->where('created_at', '>=', $window->appearedSince())
            ->pluck('created_at', 'subject_id');

        $decisions = LegalGuardrailDecision::query()
            ->withoutGlobalScope(GuardrailScope::class)
            ->whereKey($tasks->keys()->all())
            ->get();

        foreach ($decisions as $decision) {
            yield $this->about($decision, 'unanswered', CarbonImmutable::parse($tasks[$decision->id]), $window);
        }
    }

    private function about(LegalGuardrailDecision $decision, string $what, CarbonImmutable $at, DetectionWindow $window): Candidate
    {
        // Null for a legal person with no company: its own grant says who hears of it. The database
        // lets no decision name neither.
        $company = self::companyOf($decision);
        $entity = $decision->legal_entity_id === null ? null : (int) $decision->legal_entity_id;
        // Each of these waits for somebody.
        $waits = in_array($what, [LegalGuardrailDecision::HELD, 'unanswered'], true);
        $said = static fn (string $key, string $locale): string => (string) __('guardrails.alert.'.$what.'.'.$key, [
            'operation' => self::operation((string) $decision->operation, $locale),
        ], $locale);

        return new Candidate(
            type: $this->type(),
            companyId: $company,
            // One policy answering the same way all day is one piece of news.
            dedupeKey: $waits ? "guardrail:{$what}:{$decision->id}" : implode(':', [
                'guardrail', $what, $decision->legal_guardrail_policy_version_id ?? 'none', $decision->operation,
                $company ?? 'entity-'.$entity, $window->businessToday()->toDateString(),
            ]),
            severity: match ($what) {
                LegalGuardrailDecision::WARNED => 'info',
                'unanswered' => 'danger',
                default => 'warning',
            },
            title: $said('title', 'en'),
            titleAr: $said('title', 'ar'),
            body: $said('body', 'en'),
            bodyAr: $said('body', 'ar'),
            data: [
                'legal_guardrail_decision_id' => (int) $decision->id,
                'operation' => (string) $decision->operation,
                'effect' => (string) $decision->effect,
            ],
            // What waits opens where it is answered, and a day's news on the page it is counted on.
            deepLink: ($waits ? RecordPage::about($decision) : '/legal/guardrails').($entity === null ? '' : '?entity='.$entity),
            occurredAt: $at,
            // Null for a company nobody has matched to a legal person yet: then the company decides.
            legalEntityId: $entity,
        );
    }

    /** The company whose operation it was, as the decision wrote it down. */
    private static function companyOf(LegalGuardrailDecision $decision): ?int
    {
        if ($decision->company_id !== null) {
            return (int) $decision->company_id;
        }

        $touched = array_map(intval(...), (array) ($decision->trace['company_ids'] ?? []));

        return $touched === [] ? null : min($touched);
    }

    private static function operation(string $key, string $locale): string
    {
        // The key holds a dot, which the translator would read as a path.
        $all = trans('guardrails.operation', [], $locale);

        return is_array($all) ? (string) ($all[$key] ?? $key) : $key;
    }
}
