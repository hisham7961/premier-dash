<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Guardrails\Finding;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\Detector;
use App\Domain\Notifications\Detectors\ReadsTheMirror;
use App\Domain\Notifications\Detectors\ReportsTruncation;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\Scopes\GuardrailScope;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A guardrail warned about an operation, held it or refused it, or one went ahead over a confirmed
 * breach that nobody wrote a policy about.
 *
 * What is said is the kind of operation and what became of it. Not whose, not which report, not
 * which policy and not what was on record: a notification is stored and pushed, and leaves behind
 * the permissions that keep those apart. They are on the page it opens.
 *
 * What the platform advises of its own accord is told once for a breach, however many operations go
 * ahead over it, and to the people who can put it right. An operation that went ahead under a policy
 * that only watches is nobody's news: somebody asked for that silence.
 */
final class GuardrailDetector implements Detector, ReportsTruncation
{
    use ReadsTheMirror;

    /** What went ahead over a breach where no policy says anything. */
    private const ADVISED = 'advised';

    private const UNANSWERED = 'unanswered';

    public function __construct(private readonly LegalEntityContext $entities) {}

    public function type(): string
    {
        return NotificationTypes::LEGAL_GUARDRAIL;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $decisions = $this->atMost(
            self::decisions()
                ->where('decided_at', '>=', $window->appearedSince())
                ->where(static fn (Builder $said): Builder => $said
                    ->whereIn('effect', [LegalGuardrailDecision::HELD, LegalGuardrailDecision::BLOCKED])
                    ->orWhere(static fn (Builder $warned): Builder => $warned
                        ->where('effect', '=', LegalGuardrailDecision::WARNED)
                        ->whereNotNull('legal_guardrail_policy_version_id')))
                ->orderByDesc('id'),
            $this->readLimit(),
        );

        foreach ($decisions as $decision) {
            yield $this->about($decision, (string) $decision->effect, CarbonImmutable::instance($decision->decided_at), $window);
        }

        yield from $this->advised($window);
        yield from $this->unanswered($window);
    }

    /**
     * The breach confirmed last is the news. The ones before it were, when it was their turn, and one
     * that has been put right in the meantime is not any more.
     *
     * @return iterable<Candidate>
     */
    private function advised(DetectionWindow $window): iterable
    {
        // One for each set of breaches, so that a busy afternoon is not read row by row.
        $first = self::decisions()
            ->where('decided_at', '>=', $window->appearedSince())
            ->where('effect', '=', LegalGuardrailDecision::WARNED)
            ->whereNull('legal_guardrail_policy_version_id')
            ->groupBy('legal_entity_id', 'findings_digest')
            ->selectRaw('min(id)');

        foreach (self::decisions()->whereIn('id', $first)->orderBy('id')->get() as $decision) {
            $breach = $this->breachBehind($decision);

            if ($breach !== null) {
                yield $this->about($decision, self::ADVISED, CarbonImmutable::instance($decision->decided_at), $window, $breach);
            }
        }
    }

    private function breachBehind(LegalGuardrailDecision $decision): ?string
    {
        if ($decision->legal_entity_id === null) {
            return null;
        }

        $over = collect($decision->trace['considered'] ?? [])->where('posture', GuardrailMode::WARN)->groupBy('source')
            ->map(static fn ($records): array => $records->pluck('id')->all());

        return $this->entities->runOnly((int) $decision->legal_entity_id, static function () use ($over): ?string {
            $risk = LegalRisk::query()->whereKey($over->get(Finding::RISK, []))->stillOpen()
                ->orderByDesc('attested_at')->orderByDesc('id')->value('id');
            $duty = LegalObligation::query()->whereKey($over->get(Finding::OBLIGATION, []))
                ->where('lifecycle_state', '=', LegalObligation::REJECTED)->max('id');

            $named = array_filter([
                $risk === null ? null : Finding::RISK.'-'.$risk,
                $duty === null ? null : Finding::OBLIGATION.'-'.$duty,
            ]);

            return $named === [] ? null : implode(':', $named);
        });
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

        foreach (self::decisions()->whereKey($tasks->keys()->all())->get() as $decision) {
            yield $this->about($decision, self::UNANSWERED, CarbonImmutable::parse($tasks[$decision->id]), $window);
        }
    }

    /**
     * The schedule runs as nobody. Every row read here goes out to one company's readers and nobody
     * else's, which is what the scope would have done.
     *
     * @return Builder<LegalGuardrailDecision>
     */
    private static function decisions(): Builder
    {
        return LegalGuardrailDecision::query()->withoutGlobalScope(GuardrailScope::class);
    }

    private function about(LegalGuardrailDecision $decision, string $what, CarbonImmutable $at, DetectionWindow $window, ?string $breach = null): Candidate
    {
        // Null for a legal person with no company: its own grant says who hears of it. The database
        // lets no decision name neither.
        $company = self::companyOf($decision);
        $entity = $decision->legal_entity_id === null ? null : (int) $decision->legal_entity_id;
        // Each of these is about one thing, and opens on it. The rest is a day's news.
        $itsOwn = in_array($what, [LegalGuardrailDecision::HELD, self::UNANSWERED, self::ADVISED], true);
        $said = static fn (string $key, string $locale): string => (string) __('guardrails.alert.'.$what.'.'.$key, [
            'operation' => self::operation((string) $decision->operation, $locale),
        ], $locale);

        return new Candidate(
            type: $this->type(),
            companyId: $company,
            dedupeKey: match (true) {
                $breach !== null => "guardrail:{$what}:{$entity}:{$breach}",
                $itsOwn => "guardrail:{$what}:{$decision->id}",
                // One policy answering the same way all day is one piece of news.
                default => implode(':', [
                    'guardrail', $what, $decision->legal_guardrail_policy_version_id ?? 'none', $decision->operation,
                    $company ?? 'entity-'.$entity, $window->businessToday()->toDateString(),
                ]),
            },
            severity: match ($what) {
                LegalGuardrailDecision::WARNED => 'info',
                self::UNANSWERED => 'danger',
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
            deepLink: ($itsOwn ? RecordPage::about($decision) : '/legal/guardrails').($entity === null ? '' : '?entity='.$entity),
            occurredAt: $at,
            // Null for a company nobody has matched to a legal person yet: then the company decides.
            legalEntityId: $entity,
            // Whoever keeps the registers can put a breach right. To the rest it would be a worry.
            alsoRequires: $what === self::ADVISED ? [Permissions::LEGAL_MANAGE_OBLIGATIONS] : [],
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
