<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Obligations\DutiesByHand;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Status\ObligationJudge;
use App\Models\CountryPack;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A duty somebody adds to a company, beside the ones the rules find.
 *
 * It takes the right to manage duties and a reason. One that is on record already is answered with
 * where it is and is not written a second time, whoever found it first.
 */
final class EntityDutyController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_duties';

    public function __construct(
        AuditLogger $audit,
        private readonly DutiesByHand $duties,
        private readonly EntityClock $clock,
        private readonly ReEvaluation $reEvaluation,
    ) {
        parent::__construct($audit);
    }

    /** What the rules of the company's places describe, and the subjects a duty of its own can be about. */
    public function choices(int $entity): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        $topics = RuleCitation::topics();

        return response()->json(['data' => [
            'places' => array_map(static fn (array $one): array => [
                ...$one['place']->only(['id', 'name', 'name_ar']),
                'is_switched_off' => $one['is_switched_off'],
                'duties' => array_map(static fn (array $duty): array => [
                    'rule_id' => (int) $duty['rule']->id,
                    ...self::named($duty['rule']),
                    'topic' => $duty['topic'],
                    'about' => $topics[$duty['topic']],
                    'periods' => $duty['periods'],
                ], $one['duties']),
                'from_events' => $one['from_events'],
                'unsettled' => $one['unsettled'],
            ], $this->duties->offered($company, $this->clock->today($company))),
            'topics' => array_map(static fn (string $topic): array => ['key' => $topic, ...$topics[$topic]], CountryPack::TOPICS),
            'longest' => ['title' => DutiesByHand::LONGEST_TITLE, 'basis' => DutiesByHand::LONGEST_BASIS],
        ]]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        $said = $request->only(['legal_rule_id', 'period', 'jurisdiction_id', 'topic', 'title', 'title_ar', 'basis', 'due_on', 'legal_document_id']);
        $unread = array_keys(array_filter($said, static fn (mixed $one): bool => $one !== null && ! is_scalar($one)));

        if ($unread !== []) {
            return $this->refused(array_map(static fn (string $field): string => 'not_read:'.$field, $unread));
        }

        [$duty, $problems] = $this->duties->add($company, $said, $this->actor($request));

        if ($problems !== [] || $duty === null) {
            return $this->refused($problems, $duty === null ? [] : ['on_record' => self::shown($duty)]);
        }

        // Its name and its basis are somebody's own words, so they are read on the duty and not here.
        $this->audit->log('legal.obligation.recorded_by_hand', $duty, [], [
            'legal_entity_id' => (int) $company->id,
            'jurisdiction_id' => (int) $duty->jurisdiction_id,
            'legal_rule_id' => $duty->legal_rule_id === null ? null : (int) $duty->legal_rule_id,
            'period_key' => $duty->period_key,
            'due_on' => $duty->due_on?->toDateString(),
            'legal_document_id' => $duty->due_document_id === null ? null : (int) $duty->due_document_id,
        ], $this->actor($request), ObligationJudge::companyOf($duty));

        // The rule that describes it is asked now, and not only in the night.
        if ($duty->legal_rule_id !== null) {
            $this->reEvaluation->afterDuty($company, $duty, $this->actor($request));
        }

        return response()->json(['data' => self::shown($duty)], 201);
    }

    /** @return array<string, mixed> */
    private static function shown(LegalObligation $duty): array
    {
        return [
            'id' => (int) $duty->id,
            'legal_entity_id' => (int) $duty->legal_entity_id,
            'title' => $duty->loadMissing('rule')->called(),
            'period_key' => $duty->period_key,
            'due_on' => $duty->due_on?->toDateString(),
            'origin' => $duty->origin,
            'lifecycle_state' => $duty->lifecycle_state,
            'to' => RecordPage::about($duty),
        ];
    }

    /** @return array{title: string, title_ar: string} */
    private static function named(LegalRule $rule): array
    {
        $title = (string) $rule->title;

        return ['title' => $title, 'title_ar' => trim((string) $rule->title_ar) === '' ? $title : (string) $rule->title_ar];
    }
}
