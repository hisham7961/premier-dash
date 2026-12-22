<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Illuminate\Database\Eloquent\Builder;

/**
 * For one entity: what is met, on what evidence, since when, how fresh that is, and what is unknown.
 *
 * Read, never stored. Every line is an obligation the engine derived or a person recorded, and
 * every figure on it can be followed to the rule version and the record behind it.
 */
final readonly class StatusReport
{
    /** Breaches first, then what may become one, then what nobody knows. What is fine comes last. */
    private const ORDER = [
        LegalObligation::NON_COMPLIANT, LegalObligation::AT_RISK, LegalObligation::UNDER_REVIEW,
        LegalObligation::UNKNOWN, LegalObligation::PENDING, LegalObligation::COMPLIANT,
        LegalObligation::NOT_APPLICABLE,
    ];

    public const LIMIT = 200;

    public function __construct(
        private EntityClock $clock,
        private ConfirmedCritical $critical,
        private MissingFacts $missing,
        private UncoveredRegister $uncovered,
    ) {}

    /**
     * One line for each entity this reader reaches, with what is confirmed wrong ahead of them all.
     *
     * @return array{confirmed_critical: array<string, mixed>, entities: list<array<string, mixed>>}
     */
    public function overview(): array
    {
        $confirmed = $this->critical->perEntity();

        return [
            'confirmed_critical' => $this->critical->findings(),
            'entities' => LegalEntity::query()
                ->live()
                ->with('jurisdiction')
                ->orderBy('name')
                ->get()
                ->map(fn (LegalEntity $entity): array => [
                    'id' => (int) $entity->id,
                    'name' => $entity->displayName('en'),
                    'name_ar' => $entity->displayName('ar'),
                    'planned' => $entity->isPlanned(),
                    'confirmed' => $confirmed[(int) $entity->id] ?? 0,
                    ...$this->rollUp($entity),
                ])
                ->all(),
        ];
    }

    /**
     * @param  array{status?: ?string, topic?: ?string}  $only
     * @return array<string, mixed>
     */
    public function of(LegalEntity $entity, array $only = []): array
    {
        $zone = $this->clock->zoneOf($entity);
        $today = $this->clock->today($entity)->toDateString();

        $rows = $this->live($entity)
            ->when(($only['status'] ?? null) !== null, fn ($q) => $q->where('compliance_status', $only['status']))
            ->when(($only['topic'] ?? null) !== null, fn ($q) => $q->where('topic', $only['topic']));

        $total = $rows->clone()->count();

        return [
            'confirmed_critical' => $this->critical->findings([(int) $entity->id]),
            'legal_entity' => [
                'id' => (int) $entity->id,
                'name' => $entity->displayName('en'),
                'name_ar' => $entity->displayName('ar'),
                'planned' => $entity->isPlanned(),
            ],
            'today' => $today,
            'timezone' => $zone,
            ...$this->rollUp($entity),
            // The subjects this entity has a duty in, whatever the rows were narrowed to.
            'topics' => $this->live($entity)->distinct()->orderBy('topic')->pluck('topic')->all(),
            'total' => $total,
            'rows' => $rows
                ->with([
                    'jurisdiction:id,code,name,name_ar', 'rule:id,key,kind,title,title_ar', 'owner:id,name',
                    ...StatusView::LOADS, ...StatusView::EVIDENCE_LOADS,
                ])
                ->orderByRaw($this->inOrder())
                ->orderByRaw('due_on is null, due_on asc')
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get()
                ->map(static fn (LegalObligation $row): array => self::line($row, $today))
                ->all(),
            'missing' => $this->missing->register($entity),
            'uncovered' => $this->uncovered->of($entity, $today),
        ];
    }

    /**
     * How the report was put together, said with it.
     *
     * @return array<string, mixed>
     */
    public static function method(): array
    {
        return [
            'statuses' => LegalObligation::STATUSES,
            'labels' => LegalObligation::LABELS,
            'boundary' => LegalObligation::BOUNDARY,
            'near_days' => ObligationJudge::nearDays(),
            'running_out_days' => StatusView::RUNNING_OUT_DAYS,
            'steps' => [
                [
                    'en' => 'A duty is met only while accepted evidence shows it and the rule behind it is approved for the period.',
                    'ar' => 'لا يُعد الالتزام مستوفى إلا ما دام دليل مقبول يُظهر ذلك وكانت قاعدته معتمدة للفترة.',
                ],
                [
                    'en' => 'Evidence stops counting when it expires, when its file changes, or when the rule it was accepted under changes.',
                    'ar' => 'يسقط الدليل إذا انتهت صلاحيته، أو تغيّر ملفه، أو تغيّرت القاعدة التي قُبل في ظلها.',
                ],
                [
                    'en' => 'What cannot be decided is counted as unknown and kept out of the share of duties met.',
                    'ar' => 'ما لا يمكن البتّ فيه يُحسب غير معروف ويبقى خارج نسبة الالتزامات المستوفاة.',
                ],
            ],
        ];
    }

    /** @return array{counts: array<string, int>, score: mixed} */
    private function rollUp(LegalEntity $entity): array
    {
        $counts = ComplianceScore::count($this->live($entity));
        $places = EntityJurisdictions::on($entity, $this->clock->today($entity)->toDateString());
        $covered = count(array_filter($places, static fn (Jurisdiction $place): bool => $place->hasCoverage()));

        return [
            'counts' => array_intersect_key($counts, array_flip([...LegalObligation::STATUSES, 'total', 'applicable', 'uncovered'])),
            'score' => ComplianceScore::of($counts, $covered, count($places) - $covered),
        ];
    }

    /** @return Builder<LegalObligation> */
    private function live(LegalEntity $entity): Builder
    {
        return LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED);
    }

    private function inOrder(): string
    {
        $cases = '';

        foreach (self::ORDER as $place => $status) {
            $cases .= sprintf(" when '%s' then %d", $status, $place);
        }

        return 'case compliance_status'.$cases.' end';
    }

    /** @return array<string, mixed> */
    private static function line(LegalObligation $row, string $today): array
    {
        return [
            'id' => (int) $row->id,
            'title' => $row->called(),
            'topic' => (string) $row->topic,
            'jurisdiction' => $row->jurisdiction === null ? null : [
                'code' => (string) $row->jurisdiction->code,
                'name' => $row->jurisdiction->displayName('en'),
                'name_ar' => $row->jurisdiction->displayName('ar'),
            ],
            'period_key' => (string) $row->period_key,
            'due_on' => $row->due_on?->toDateString(),
            'due_timezone' => $row->due_timezone,
            'lifecycle_state' => (string) $row->lifecycle_state,
            'applicability' => (string) $row->applicability,
            'owner' => $row->owner?->name,
            ...StatusView::summary($row),
            'rests_on' => StatusView::restsOn($row, $today),
            'evidence_awaiting' => $row->evidence->where('review_state', LegalObligationEvidence::AWAITING)->count(),
            'missing' => MissingFacts::of($row),
        ];
    }
}
