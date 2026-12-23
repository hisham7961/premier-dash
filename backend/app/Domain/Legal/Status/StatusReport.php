<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\ControlTower;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Obligations\EarlierPeriods;
use App\Domain\Legal\Tower\DutiesInScope;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Carbon\CarbonImmutable;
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

    /** Their day has passed and nothing shows them met. */
    public const OVERDUE = 'overdue';

    /** They fall due within the days the control tower calls soon. */
    public const DUE_SOON = 'soon';

    /** Of periods that were over before anybody looked. Nothing on record says whether they were met. */
    public const NOTHING_RECORDED = 'nothing_recorded';

    /** @var list<string> */
    public const DUE = [self::OVERDUE, self::DUE_SOON, self::NOTHING_RECORDED];

    public function __construct(
        private EntityClock $clock,
        private ConfirmedCritical $critical,
        private MissingFacts $missing,
        private UncoveredRegister $uncovered,
    ) {}

    /**
     * One line for each entity this reader reaches, with what is confirmed wrong ahead of them all.
     *
     * A place and an activity narrow what is counted for each, as they do for one. A legal form is
     * about the entities themselves: the others are not on the list.
     *
     * @param  array{jurisdiction_id?: ?int, activity_code?: ?string, legal_form?: ?string}  $only
     * @return array{confirmed_critical: array<string, mixed>, entities: list<array<string, mixed>>}
     */
    public function overview(array $only = []): array
    {
        $confirmed = $this->critical->perEntity();
        $about = self::about($only);

        return [
            'confirmed_critical' => $this->critical->findings(),
            'entities' => LegalEntity::query()
                ->live()
                ->when(($only['legal_form'] ?? null) !== null, static fn ($q) => $q->ofForm((string) $only['legal_form']))
                ->with('jurisdiction')
                ->orderBy('name')
                ->get()
                ->map(fn (LegalEntity $entity): array => [
                    'id' => (int) $entity->id,
                    'name' => $entity->displayName('en'),
                    'name_ar' => $entity->displayName('ar'),
                    'planned' => $entity->isPlanned(),
                    'confirmed' => $confirmed[(int) $entity->id] ?? 0,
                    ...$this->rollUp($entity, $about),
                ])
                ->all(),
        ];
    }

    /**
     * What several entities owe, as one list in the order of the report. Each duty is judged by the day
     * its own entity is on, and the counts are kept entity by entity.
     *
     * @param  list<LegalEntity>  $entities
     * @param  array{status?: ?string, topic?: ?string, due?: ?string, jurisdiction_id?: ?int, activity_code?: ?string}  $only
     * @return array{rows: list<array<string, mixed>>, total: int, topics: list<string>, confirmed_critical: array<string, mixed>, counted: array<int, array<string, mixed>>}
     */
    public function across(array $entities, array $only, int $page, int $size): array
    {
        $ids = array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $entities);
        $about = self::about($only);
        $rows = self::listed($this->live($ids, $about), $only);
        $confirmed = $this->critical->perEntity($ids);
        [$today, $counted] = [[], []];

        foreach ($entities as $entity) {
            $today[(int) $entity->id] = $this->clock->today($entity)->toDateString();
            $counted[(int) $entity->id] = [
                'confirmed' => $confirmed[(int) $entity->id] ?? 0,
                'planned' => $entity->isPlanned(),
                'today' => $today[(int) $entity->id],
            ] + $this->rollUp($entity, $about);
        }

        return [
            'total' => $rows->clone()->count(),
            'rows' => $this->lines($rows->forPage($page, $size), $today),
            'topics' => $this->live($ids, $about)->distinct()->orderBy('topic')->pluck('topic')->all(),
            'confirmed_critical' => $this->critical->findings($ids),
            'counted' => $counted,
        ];
    }

    /**
     * A place and an activity are what the whole report is about, so every count follows them. A
     * status, a subject and whether the day has passed only narrow its list. What is confirmed wrong
     * is said whatever was asked.
     *
     * Duties of earlier periods that nothing is recorded about are counted, and listed where somebody
     * asks for them or for everything unknown. Two years of months would stand in front of what is
     * open now.
     *
     * @param  array{status?: ?string, topic?: ?string, due?: ?string, jurisdiction_id?: ?int, activity_code?: ?string}  $only
     * @return array<string, mixed>
     */
    public function of(LegalEntity $entity, array $only = []): array
    {
        $zone = $this->clock->zoneOf($entity);
        $today = $this->clock->today($entity)->toDateString();
        $about = self::about($only);
        $ids = [(int) $entity->id];
        $rows = self::listed($this->live($ids, $about), $only);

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
            ...$this->rollUp($entity, $about),
            // The subjects this entity has a duty in, whatever the rows were narrowed to.
            'topics' => $this->live($ids, $about)->distinct()->orderBy('topic')->pluck('topic')->all(),
            'total' => $total,
            'rows' => $this->lines($rows->limit(self::LIMIT), [(int) $entity->id => $today]),
            // How far back somebody looked for duties of periods already over, and what came of it.
            'earlier' => $entity->isPlanned() ? null : EarlierPeriods::told($entity),
            'missing' => $this->missing->register($entity),
            'uncovered' => $this->uncovered->of($entity, $today, $about['places']),
        ];
    }

    /**
     * Every duty still open for one entity, in the order of the report, for a list somebody takes away.
     *
     * @return list<array<string, mixed>>
     */
    public function everyDuty(LegalEntity $entity): array
    {
        return $this->lines($this->live([(int) $entity->id]), [(int) $entity->id => $this->clock->today($entity)->toDateString()]);
    }

    /**
     * What the whole answer is about.
     *
     * @param  array<string, mixed>  $only
     * @return array{places: list<int>|null, activity: string|null}
     */
    private static function about(array $only): array
    {
        return [
            'places' => ($only['jurisdiction_id'] ?? null) === null ? null : Jurisdiction::idsWithin((int) $only['jurisdiction_id']),
            'activity' => $only['activity_code'] ?? null,
        ];
    }

    /**
     * @param  Builder<LegalObligation>  $duties
     * @param  array<string, mixed>  $only
     * @return Builder<LegalObligation>
     */
    private static function listed(Builder $duties, array $only): Builder
    {
        return $duties
            ->when(($only['status'] ?? null) !== null, static fn ($q) => $q->where('compliance_status', $only['status']))
            ->when(($only['topic'] ?? null) !== null, static fn ($q) => $q->where('topic', $only['topic']))
            // As the control tower counts them, so that its count and this list are the same duties.
            ->when(($only['due'] ?? null) === self::OVERDUE, static fn ($q) => DutiesInScope::unmet($q)->pastDueAt(CarbonImmutable::now()))
            ->when(($only['due'] ?? null) === self::DUE_SOON, static fn ($q) => DutiesInScope::unmet($q)
                ->dueWithin(CarbonImmutable::now(), ControlTower::DUE_SOON_DAYS))
            // Of a period that was over before anybody looked. Listed for whoever asks for them, or for all that is unknown.
            ->when(($only['due'] ?? null) === self::NOTHING_RECORDED, static fn ($q) => $q->untold())
            ->when(($only['due'] ?? null) !== self::NOTHING_RECORDED && ($only['status'] ?? null) !== LegalObligation::UNKNOWN, static fn ($q) => $q->exceptUntold());
    }

    /**
     * @param  Builder<LegalObligation>  $duties
     * @param  array<int, string>  $today  the day each entity is on, by its number
     * @return list<array<string, mixed>>
     */
    private function lines(Builder $duties, array $today): array
    {
        return $duties
            ->with([
                'jurisdiction:id,code,name,name_ar', 'rule:id,key,kind,title,title_ar', 'owner:id,name',
                ...StatusView::LOADS, ...StatusView::EVIDENCE_LOADS,
            ])
            ->orderByRaw($this->inOrder())
            ->orderByRaw('due_on is null, due_on asc')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalObligation $row): array => ['legal_entity_id' => (int) $row->legal_entity_id] + self::line($row, $today[(int) $row->legal_entity_id]))
            ->values()
            ->all();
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
                [
                    'en' => 'What earlier periods asked for is looked up once, by the law of then. Where nothing is recorded about it, that is what is said: not that it was done, and not that it was missed.',
                    'ar' => 'ما طلبته الفترات السابقة يُبحث عنه مرة واحدة بحسب قانون ذلك الوقت. وحيث لا يوجد شيء مسجَّل عنه يُقال ذلك كما هو: لا أنه أُدّي ولا أنه فات.',
                ],
            ],
        ];
    }

    /**
     * @param  array{places?: list<int>|null, activity?: string|null}  $about
     * @return array{counts: array<string, int>, score: mixed}
     */
    private function rollUp(LegalEntity $entity, array $about = []): array
    {
        $counts = ComplianceScore::count($this->live([(int) $entity->id], $about));
        $places = array_filter(
            EntityJurisdictions::on($entity, $this->clock->today($entity)->toDateString()),
            static fn (Jurisdiction $place): bool => ($about['places'] ?? null) === null || in_array((int) $place->id, $about['places'], true),
        );
        $covered = count(array_filter($places, static fn (Jurisdiction $place): bool => $place->hasCoverage()));

        return [
            'counts' => array_intersect_key($counts, array_flip([...LegalObligation::STATUSES, 'total', 'applicable', 'uncovered', self::NOTHING_RECORDED])),
            'score' => ComplianceScore::of($counts, $covered, count($places) - $covered),
        ];
    }

    /**
     * @param  list<int>  $entities
     * @param  array{places?: list<int>|null, activity?: string|null}  $about
     * @return Builder<LegalObligation>
     */
    private function live(array $entities, array $about = []): Builder
    {
        return LegalObligation::query()
            ->whereIn('legal_entity_id', $entities)
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            ->when(($about['places'] ?? null) !== null, static fn ($q) => $q->whereIn('jurisdiction_id', $about['places']))
            ->when(($about['activity'] ?? null) !== null, static fn ($q) => $q->whereHas(
                'contributions', static fn ($brought) => $brought->where('activity_code', $about['activity']),
            ));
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
            ...StatusView::summary($row, $today),
            'rests_on' => StatusView::restsOn($row, $today),
            'evidence_awaiting' => $row->evidence->where('review_state', LegalObligationEvidence::AWAITING)->count(),
            'missing' => MissingFacts::of($row),
        ];
    }
}
