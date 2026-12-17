<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\ExecutiveBriefDetector;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §39's daily executive brief: what it says, what it refuses to say, and whose it is.
 *
 * The composition is tested against a real {@see InsightEngine} driven by stub detectors, because
 * the questions here are about the brief and not about any one finding: how five findings become a
 * sentence naming three, what an urgent one does to the title, and what a check that could not run
 * adds. Building a fixture that trips five real detectors at five chosen severities would be a
 * fixture about the detectors, and each of those already has its own test.
 *
 * One test runs the registered engine end to end on a stale sync checkpoint, so the wiring - the
 * engine the container builds, the detectors it was given, the permission each declares - is proved
 * rather than assumed.
 */
final class ExecutiveBriefTest extends TestCase
{
    use RefreshDatabase;

    private const MORNING = '2026-07-15 07:25:00';

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::MORNING, 'Asia/Kuwait'));

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = $connection;
        $this->company = $first;
    }

    // ------------------------------------------------------- what the brief says

    #[Test]
    public function the_worst_three_are_named_and_the_rest_are_counted(): void
    {
        $this->reader();

        $candidate = $this->only($this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%', weight: 30.0),
            $this->insight('two', Insight::URGENT, 'Receivables are up 40%', weight: 40.0),
            $this->insight('three', Insight::NOTABLE, 'Margin is down 3 points', weight: 3.0),
            $this->insight('four', Insight::NOTABLE, 'A customer has stopped ordering', weight: 1.0),
            $this->insight('five', Insight::INFORMATIONAL, 'Stock is worth more than last month'),
        )));

        // Worst first, and within a severity the heavier effect first: the engine's own order,
        // not a second opinion about it.
        self::assertSame(
            'Receivables are up 40%; Revenue is down 30%; Margin is down 3 points. 2 more on the page.',
            $this->readable((string) $candidate->body),
        );
        self::assertSame('Executive brief: 2 urgent', $this->readable($candidate->title));
        self::assertSame('danger', $candidate->severity);
        self::assertSame('/insights', $candidate->deepLink);
        self::assertSame('executive_brief:2026-07-15', $candidate->dedupeKey);
    }

    #[Test]
    public function a_check_that_could_not_run_is_counted_on_the_face_of_the_brief(): void
    {
        $this->reader();

        $candidate = $this->only($this->brief($this->engineReporting(
            $this->insight('one', Insight::NOTABLE, 'A customer has stopped ordering'),
            $this->refusing('two'),
            $this->refusing('three'),
        )));

        // Without this a reader is told one finding and left to assume the other checks came
        // back clean, which is the difference §39 asks the screen to keep.
        self::assertSame(
            'A customer has stopped ordering. 2 checks could not be run, and the page says why.',
            $this->readable((string) $candidate->body),
        );
        self::assertSame(2, $candidate->data['not_checked']);
        self::assertSame('warning', $candidate->severity);
        self::assertSame('Executive brief: 1 to look at', $this->readable($candidate->title));
    }

    #[Test]
    public function the_payload_carries_the_counts_and_the_fingerprints_the_page_uses(): void
    {
        $this->reader();

        $candidate = $this->only($this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
            $this->insight('two', Insight::NOTABLE, 'Margin is down 3 points'),
            $this->insight('three', Insight::INFORMATIONAL, 'Stock is worth more'),
            $this->withheld('four'),
        )));

        self::assertSame('2026-07-15', $candidate->data['date']);
        self::assertSame('2026-07-01', $candidate->data['period_start']);
        self::assertSame('2026-07-15', $candidate->data['period_end']);
        self::assertSame(3, $candidate->data['found']);
        self::assertSame(1, $candidate->data['urgent']);
        self::assertSame(1, $candidate->data['notable']);
        self::assertSame(1, $candidate->data['informational']);
        self::assertSame(0, $candidate->data['not_checked']);
        // A check this reader's permissions do not open is counted apart from one that could
        // not run: the first is a fact about the role and the second about the data.
        self::assertSame(1, $candidate->data['withheld']);
        self::assertSame(['one', 'two', 'three'], $candidate->data['kinds']);

        // The identity the insights endpoint returns beside each card, computed the same way,
        // so a line of the brief can be matched to the finding it names.
        $expected = (new Insight(
            kind: 'one',
            severity: Insight::URGENT,
            title: ['en' => 'Revenue is down 30%', 'ar' => 'الإيراد منخفض'],
            body: ['en' => 'Body', 'ar' => 'النص'],
            subject: 'one',
        ))->fingerprint(['start' => '2026-07-01', 'end' => '2026-07-15']);

        self::assertCount(3, $candidate->data['fingerprints']);
        self::assertSame($expected, $candidate->data['fingerprints'][0]);
    }

    #[Test]
    public function a_brief_of_nothing_but_informational_findings_is_not_dressed_as_a_warning(): void
    {
        $this->reader();

        $candidate = $this->only($this->brief($this->engineReporting(
            $this->insight('one', Insight::INFORMATIONAL, 'Stock is worth more than last month'),
        )));

        self::assertSame('info', $candidate->severity);
        self::assertSame('Executive brief: 1 to look at', $this->readable($candidate->title));
    }

    #[Test]
    public function the_arabic_brief_is_arabic_and_keeps_its_figures_whole(): void
    {
        $this->reader();

        $candidate = $this->only($this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
            $this->insight('two', Insight::NOTABLE, 'Margin is down'),
            $this->insight('three', Insight::NOTABLE, 'A customer has stopped ordering'),
            $this->insight('four', Insight::NOTABLE, 'Stock has run out'),
        )));

        self::assertMatchesRegularExpression('/\p{Arabic}/u', $candidate->titleAr);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $candidate->bodyAr);
        self::assertStringNotContainsString('more on the page', (string) $candidate->bodyAr);

        // The counts are data inside a sentence of Arabic, so each is wrapped in isolate marks
        // and cannot be reordered by the layout engine around it.
        self::assertStringContainsString("\u{2068}1\u{2069}", $candidate->titleAr);
        self::assertStringContainsString("\u{2068}1\u{2069}", (string) $candidate->bodyAr);
    }

    // ------------------------------------------------------ when nothing is sent

    #[Test]
    public function nothing_found_is_nothing_sent(): void
    {
        $this->reader();

        self::assertSame([], $this->brief($this->engineReporting()));
    }

    #[Test]
    public function checks_that_could_not_run_do_not_raise_a_brief_of_their_own(): void
    {
        $this->reader();

        // A business with no budgets configured would otherwise be told every morning, for ever,
        // that the budget check did not run. The screen says it; the channel does not.
        self::assertSame([], $this->brief($this->engineReporting(
            $this->refusing('one'),
            $this->refusing('two'),
        )));
    }

    #[Test]
    public function a_reader_with_no_company_gets_no_brief(): void
    {
        $this->userWith([Permissions::DASHBOARD_VIEW], []);

        self::assertSame([], $this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
        )));
    }

    #[Test]
    public function a_reader_without_the_dashboard_permission_is_not_asked_about(): void
    {
        $this->userWith([Permissions::SALES_VIEW], [$this->company->id]);

        self::assertSame([], $this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
        )));
    }

    #[Test]
    public function an_inactive_account_gets_no_brief(): void
    {
        $user = $this->reader();
        $user->forceFill(['is_active' => false])->save();

        self::assertSame([], $this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
        )));
    }

    // -------------------------------------------------------- one brief per reader

    #[Test]
    public function each_reader_gets_their_own_brief_and_only_their_own(): void
    {
        $first = $this->reader();
        $second = $this->reader();

        $candidates = $this->brief($this->engineReporting(
            $this->insight('one', Insight::URGENT, 'Revenue is down 30%'),
        ));

        self::assertCount(2, $candidates);
        self::assertEqualsCanonicalizing(
            [(int) $first->id, (int) $second->id],
            array_map(static fn (Candidate $one): ?int => $one->onlyForUserId, $candidates),
        );

        // Addressed to one person each. A brief is assembled from what that reader may see, so
        // one delivered to the wrong account would disclose figures their role closes.
        foreach ($candidates as $candidate) {
            self::assertNotNull($candidate->onlyForUserId);
            self::assertNull($candidate->companyId);
        }
    }

    #[Test]
    public function a_check_behind_a_permission_is_in_one_readers_brief_and_withheld_from_the_other(): void
    {
        $sees = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::FINANCE_VIEW_EXPENSES],
            [$this->company->id],
        );
        $doesNot = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->company->id]);

        $candidates = $this->brief(new InsightEngine([
            $this->stub('costs', Permissions::FINANCE_VIEW_EXPENSES, [
                $this->one('costs', Insight::URGENT, 'Costs are up 60%'),
            ]),
            $this->stub('always', null, [$this->one('always', Insight::NOTABLE, 'Something else')]),
        ]));

        $byUser = [];

        foreach ($candidates as $candidate) {
            $byUser[(int) $candidate->onlyForUserId] = $candidate;
        }

        self::assertStringContainsString(
            'Costs are up 60%',
            $this->readable((string) $byUser[(int) $sees->id]->body),
        );
        self::assertStringNotContainsString(
            'Costs are up 60%',
            $this->readable((string) $byUser[(int) $doesNot->id]->body),
        );
        self::assertSame(0, $byUser[(int) $sees->id]->data['withheld']);
        self::assertSame(1, $byUser[(int) $doesNot->id]->data['withheld']);
    }

    // --------------------------------------------------------------- the wiring

    #[Test]
    public function the_registered_engine_produces_a_real_brief(): void
    {
        $this->reader();

        // Figures two days old, which `stale_data` reports and no permission closes. Through the
        // engine the container builds, from the detectors it was given.
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'model' => 'sale.order',
            'step_key' => 'sales_orders',
            'consecutive_failures' => 0,
            // From `now()`, as the sync itself writes it. A checkpoint built in another zone
            // measures its own age against a clock it was not written by.
            'last_success_at' => now()->subDays(2),
            'backfill_complete' => true,
            'total_records' => 0,
        ]);

        $candidate = $this->only(iterator_to_array(
            app(ExecutiveBriefDetector::class)->detect($this->window())
        ));

        self::assertSame(NotificationTypes::EXECUTIVE_BRIEF, $candidate->type);
        self::assertStringContainsString('Figures are 2 days old', $this->readable((string) $candidate->body));
        self::assertSame('danger', $candidate->severity);
        self::assertContains('stale_data', $candidate->data['kinds']);
        self::assertSame(1, $candidate->data['found']);
    }

    #[Test]
    public function the_brief_is_a_type_an_owner_can_switch_off(): void
    {
        $catalogue = NotificationTypes::catalogue()[NotificationTypes::EXECUTIVE_BRIEF];

        // §39 asks for an *optional* brief, and `configurable` is what the rules screen reads.
        self::assertTrue($catalogue['configurable']);
        self::assertSame(Permissions::DASHBOARD_VIEW, $catalogue['permission']);
        self::assertSame([], $catalogue['thresholds']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $catalogue['name_ar']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $catalogue['push_body_ar']);
    }

    // -------------------------------------------------------------- fixtures

    /** @return list<Candidate> */
    private function brief(InsightEngine $engine): array
    {
        return array_values(iterator_to_array(
            (new ExecutiveBriefDetector($engine))->detect($this->window())
        ));
    }

    /** @param  list<Candidate>  $candidates */
    private function only(array $candidates): Candidate
    {
        self::assertCount(1, $candidates);

        return $candidates[0];
    }

    private function window(): DetectionWindow
    {
        $now = CarbonImmutable::now();

        return new DetectionWindow($now->subMinutes(10), $now, isFirstRun: false);
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::DASHBOARD_VIEW], [$this->company->id]);
    }

    /** An engine holding one stub detector per outcome, in the order given. */
    private function engineReporting(Insight|Detector ...$outcomes): InsightEngine
    {
        $detectors = [];

        foreach ($outcomes as $outcome) {
            $detectors[] = $outcome instanceof Detector
                ? $outcome
                : $this->stub($outcome->kind, null, [$outcome]);
        }

        return new InsightEngine($detectors);
    }

    private function insight(string $kind, string $severity, string $title, float $weight = 0.0): Insight
    {
        return $this->one($kind, $severity, $title, $weight);
    }

    private function one(string $kind, string $severity, string $title, float $weight = 0.0): Insight
    {
        return new Insight(
            kind: $kind,
            severity: $severity,
            title: ['en' => $title, 'ar' => 'الإيراد منخفض'],
            body: ['en' => 'Body', 'ar' => 'النص'],
            weight: $weight,
            subject: $kind,
        );
    }

    /** A detector that answers that its check could not be run. */
    private function refusing(string $kind): Detector
    {
        return $this->stub($kind, null, Unavailable::notSynchronised('the figures this reads'));
    }

    /** A detector behind a permission the reader in question does not hold. */
    private function withheld(string $kind): Detector
    {
        return $this->stub($kind, Permissions::FINANCE_VIEW_EXPENSES, []);
    }

    /**
     * @param  list<Insight>|Unavailable  $outcome
     */
    private function stub(string $kind, ?string $permission, array|Unavailable $outcome): Detector
    {
        return new class($kind, $permission, $outcome) implements Detector
        {
            /** @param  list<Insight>|Unavailable  $outcome */
            public function __construct(
                private readonly string $kind,
                private readonly ?string $permission,
                private readonly array|Unavailable $outcome,
            ) {}

            public function key(): string
            {
                return $this->kind;
            }

            public function permission(): ?string
            {
                return $this->permission;
            }

            public function detect(MetricContext $context, User $user): array|Unavailable
            {
                return $this->outcome;
            }
        };
    }

    private function readable(string $text): string
    {
        return str_replace(["\u{2068}", "\u{2069}"], '', $text);
    }
}
