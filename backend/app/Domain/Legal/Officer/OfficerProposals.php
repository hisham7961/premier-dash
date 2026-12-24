<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\Jurisdiction;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerStep;
use App\Models\LegalRisk;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the officer suggests about the gaps it found, and what a person made of each suggestion.
 *
 * One suggestion for one gap, however many runs find it. What somebody declined is not suggested
 * again while the gap is still the same one; it comes back only after the gap went away and returned.
 */
final class OfficerProposals
{
    /** What a suggestion is worded from. Loaded by whoever is about to say one. */
    public const SAID_FROM = ['jurisdiction', 'obligation.rule:id,title,title_ar'];

    public const ACCEPTED = 'legal.officer_proposal.accepted';

    public const DECLINED = 'legal.officer_proposal.declined';

    /** @var array<string, int>|null */
    private ?array $places = null;

    public function __construct(
        private readonly TaskBoard $board,
        private readonly RiskRegister $risks,
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Put forward what was found, and let go of what is not there any more.
     *
     * @param  list<array{gap: string, key: string, needs_permission: string, obligation_id?: ?int, rule_version_id?: ?int, jurisdiction?: ?string, topic?: ?string, detail?: ?string}>  $found
     */
    public function putForward(OfficerTurn $turn, string $kind, array $found): void
    {
        $lookedBefore = (int) LegalOfficerStep::query()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('step', '=', $turn->step->step)
            ->where('legal_officer_run_id', '<', $turn->run->id)
            ->whereIn('state', [LegalOfficerStep::DONE, LegalOfficerStep::NOTHING, LegalOfficerStep::PARTLY])
            ->max('legal_officer_run_id');

        foreach ($found as $gap) {
            $last = LegalOfficerProposal::query()
                ->where('legal_entity_id', '=', $turn->entity->id)
                ->where('kind', '=', $kind)
                ->where('gap_key', '=', $gap['key'])
                ->orderByDesc('id')
                ->first();

            if ($last instanceof LegalOfficerProposal && ($last->isWaiting() || (int) $last->last_seen_run_id >= max(1, $lookedBefore))) {
                $last->forceFill(['last_seen_run_id' => $turn->run->id])->save();
                $turn->saw($last->isWaiting() ? 'suggestion_still_waiting' : 'suggestion_already_decided', 1);

                continue;
            }

            $turn->make('proposal', LegalOfficerItem::AS_A_PROPOSAL, fn (): int => (int) LegalOfficerProposal::query()->create([
                'legal_entity_id' => (int) $turn->entity->id,
                'legal_officer_run_id' => (int) $turn->run->id,
                'last_seen_run_id' => (int) $turn->run->id,
                'kind' => $kind,
                'gap' => $gap['gap'],
                'gap_key' => $gap['key'],
                'legal_obligation_id' => $gap['obligation_id'] ?? null,
                'legal_rule_version_id' => $gap['rule_version_id'] ?? null,
                'jurisdiction_id' => $this->placeOf($gap['jurisdiction'] ?? null),
                'topic' => $gap['topic'] ?? null,
                'detail' => $gap['detail'] ?? null,
                'needs_permission' => $gap['needs_permission'],
            ])->id);
        }

        $gone = LegalOfficerProposal::query()
            ->waiting()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('kind', '=', $kind)
            ->whereNotIn('gap_key', array_column($found, 'key'))
            ->update(['state' => LegalOfficerProposal::LAPSED, 'updated_at' => now()]);

        $turn->saw('suggestion_not_needed_any_more', $gone);
    }

    /**
     * Take it up: a remedy becomes a task, and a risk goes on the register as whoever takes it up rates
     * it, with who deals with it, by when and how.
     *
     * @param  array{severity?: ?string, likelihood?: ?string, assigned_to?: ?User, target_on?: ?string, confidence?: mixed, statutory_deadline?: ?string, remediation_plan?: ?string, required_closure_documents?: list<string>}  $given
     * @return array{0: ?LegalOfficerProposal, 1: list<string>}
     */
    public function accept(LegalOfficerProposal $proposal, array $given, User $by): array
    {
        return $this->decide($proposal, $by, function (LegalOfficerProposal $held) use ($given, $by): array {
            [$made, $problems] = $held->kind === LegalOfficerProposal::RISK
                ? $this->asARisk($held, $given, $by)
                : $this->asATask($held, $given, $by);

            if ($made === null) {
                return $problems;
            }

            $held->forceFill([
                'state' => LegalOfficerProposal::ACCEPTED,
                $made instanceof LegalRisk ? 'legal_risk_id' : 'task_id' => $made->getKey(),
            ]);

            return [];
        }, self::ACCEPTED);
    }

    /** @return array{0: ?LegalOfficerProposal, 1: list<string>} */
    public function decline(LegalOfficerProposal $proposal, ?string $note, User $by): array
    {
        return $this->decide($proposal, $by, static function (LegalOfficerProposal $held) use ($note): array {
            $held->forceFill(['state' => LegalOfficerProposal::DECLINED, 'decision_note' => $note === null || trim($note) === '' ? null : trim($note)]);

            return [];
        }, self::DECLINED);
    }

    /**
     * What it says, in both languages: the gap, what would close it and what it is about.
     *
     * @return array{title: array{en: string, ar: string}, act: array{en: string, ar: string}}
     */
    public static function say(LegalOfficerProposal $proposal): array
    {
        $said = [];

        foreach (['en', 'ar'] as $locale) {
            $with = self::about($proposal, $locale);
            $group = 'proposal.'.$proposal->kind.'.'.$proposal->gap;
            $said['title'][$locale] = (string) __('officer.'.$group.'.title', $with, $locale);
            $said['act'][$locale] = (string) __('officer.'.$group.'.act', $with, $locale);
        }

        return $said;
    }

    /** @return array<string, string> */
    private static function about(LegalOfficerProposal $proposal, string $locale): array
    {
        $place = $proposal->jurisdiction;
        // A duty is called what its rule calls it, and a gap with no duty behind it by its subject.
        $called = $proposal->obligation?->called()
            ?? ($proposal->topic === null ? null : RuleCitation::topics()[$proposal->topic] ?? ['en' => $proposal->topic, 'ar' => $proposal->topic]);

        return [
            'place' => $place === null ? OfficerWords::plain('nowhere_stated', $locale) : (string) ($locale === 'ar' ? $place->name_ar : $place->name),
            'subject' => $called[$locale] ?? OfficerWords::plain('nothing_stated', $locale),
            'period' => (string) ($proposal->obligation?->period_key ?? OfficerWords::plain('nothing_stated', $locale)),
            'what' => OfficerWords::registration($proposal->detail, $locale),
        ];
    }

    /**
     * @param  callable(LegalOfficerProposal): list<string>  $settle
     * @return array{0: ?LegalOfficerProposal, 1: list<string>}
     */
    private function decide(LegalOfficerProposal $proposal, User $by, callable $settle, string $action): array
    {
        return DB::transaction(function () use ($proposal, $by, $settle, $action): array {
            $held = LegalOfficerProposal::query()->with(['legalEntity', ...self::SAID_FROM])->whereKey($proposal->id)->lockForUpdate()->first();

            if (! $held instanceof LegalOfficerProposal || ! $held->isWaiting()) {
                return [null, ['suggestion_is_settled']];
            }

            // Whoever decides it holds what the act itself takes, and not only the right to read this page.
            if (! $by->hasPermission((string) $held->needs_permission)) {
                return [null, ['needs_somebody_else']];
            }

            $problems = $settle($held);

            if ($problems !== []) {
                return [null, $problems];
            }

            $held->forceFill(['decided_by' => $by->id, 'decided_at' => now()])->save();

            $this->audit->log($action, $held, ['state' => ['from' => LegalOfficerProposal::PROPOSED, 'to' => (string) $held->state]], [
                'gap' => (string) $held->gap,
                'made_by_run' => (int) $held->legal_officer_run_id,
                'task_id' => $held->task_id === null ? null : (int) $held->task_id,
                'legal_risk_id' => $held->legal_risk_id === null ? null : (int) $held->legal_risk_id,
                'has_note' => filled($held->decision_note),
            ], $by);

            return [$held, []];
        });
    }

    /** @return array{0: ?Task, 1: list<string>} */
    private function asATask(LegalOfficerProposal $proposal, array $given, User $by): array
    {
        $locale = self::localeOf($given['assigned_to'] ?? $by);
        $said = self::say($proposal);

        return $this->board->openFor($proposal, Task::GENERAL, [
            'title' => mb_substr($said['title'][$locale], 0, 255),
            'detail' => $said['act'][$locale],
            'target_on' => $given['target_on'] ?? null,
            'origin' => Task::BY_A_PERSON,
        ], $by, $given['assigned_to'] ?? null);
    }

    /** @return array{0: ?LegalRisk, 1: list<string>} */
    private function asARisk(LegalOfficerProposal $proposal, array $given, User $by): array
    {
        $said = self::say($proposal);

        return $this->risks->record([
            'legal_entity_id' => (int) $proposal->legal_entity_id,
            'jurisdiction_id' => $proposal->jurisdiction_id === null ? null : (int) $proposal->jurisdiction_id,
            'legal_obligation_id' => $proposal->legal_obligation_id === null ? null : (int) $proposal->legal_obligation_id,
            'legal_rule_version_id' => $proposal->legal_rule_version_id === null ? null : (int) $proposal->legal_rule_version_id,
            'title' => $said['title']['en'],
            'title_ar' => $said['title']['ar'],
            'description' => $said['act']['en'],
            'description_ar' => $said['act']['ar'],
            // How bad and how likely are what a person says. Nothing here has worked either out.
            'severity' => $given['severity'] ?? null,
            'likelihood' => $given['likelihood'] ?? null,
            'confidence' => $given['confidence'] ?? null,
            'responsible_user_id' => isset($given['assigned_to']) ? (int) $given['assigned_to']->id : null,
            'statutory_deadline' => $given['statutory_deadline'] ?? null,
            'remediation_plan' => $given['remediation_plan'] ?? null,
            'required_closure_documents' => $given['required_closure_documents'] ?? [],
            'provenance' => 'observed',
            'detected_on' => $this->clock->today($proposal->legalEntity)->toDateString(),
        ], $by);
    }

    public static function localeOf(User $reader): string
    {
        return in_array($reader->locale, ['en', 'ar'], true) ? (string) $reader->locale : (string) config('app.locale', 'en');
    }

    private function placeOf(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $this->places ??= Jurisdiction::query()->pluck('id', 'code')->all();

        return $this->places[$code] ?? null;
    }
}
