<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksOnDoors;
use Tests\TestCase;

/**
 * The permission a route group declares is the permission the route actually enforces.
 *
 * `Route::prefix(...)->group(...)->middleware('permission:…')` reads as though the group is
 * gated. It is not: the group's closure runs when `group()` is called, so every route inside
 * is registered before the `middleware()` chained after it is ever evaluated, and the
 * declaration is silently discarded.
 *
 * These tests do not inspect the routes file; they sign in as a reader who holds no
 * permission at all and knock on each door.
 */
final class RouteGroupPermissionTest extends TestCase
{
    use KnocksOnDoors;
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function gatedEndpoints(): array
    {
        return [
            'analytics metrics' => ['/api/v1/analytics/metrics'],
            'analytics dimensions' => ['/api/v1/analytics/dimensions'],
            'analytics coverage' => ['/api/v1/analytics/coverage'],
            'analytics query' => ['/api/v1/analytics/query?metrics[]=revenue'],
            'analytics forecast' => ['/api/v1/analytics/forecast?metric=revenue'],
            'statistics catalogue' => ['/api/v1/statistics'],
            'statistics explore' => ['/api/v1/statistics/explore?metrics[]=revenue'],
            'saved analyses' => ['/api/v1/saved-analyses'],
            'reports catalogue' => ['/api/v1/reports'],
            'saved reports' => ['/api/v1/reports/saved'],
            'report schedules' => ['/api/v1/reports/schedules'],
        ];
    }

    #[Test]
    #[DataProvider('gatedEndpoints')]
    public function a_reader_who_holds_no_permission_is_refused(string $uri): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        Sanctum::actingAs($this->userWith([], [$company->id]));

        $this->getJson($uri)->assertForbidden();
    }

    /**
     * Legal routes that cost no more than being allowed to look, although their verb says otherwise.
     *
     * @var array<string, string>
     */
    private const LEGAL_VERBS_THAT_COST_ONLY_LOOKING = [
        // Books kept by hand: a right in them can be given for one legal entity, so each of these is asked
        // of the entity in the address, behind the door. `WhoDoesWhatInTheBooksTest` knocks on every one.
        'api.v1.legal.entities.books.store' => 'books.prepare.',
        'api.v1.legal.entities.books.completeness.balances.store' => 'books.prepare.',
        'api.v1.legal.entities.books.completeness.balances.withdraw' => 'books.prepare.',
        'api.v1.legal.entities.books.closed-accounts.store' => 'books.view_sensitive.',
        'api.v1.legal.entities.books.completeness.approve' => 'books.approve.',
        'api.v1.legal.entities.books.completeness.put-forward' => 'books.review.',
        'api.v1.legal.entities.books.completeness.withdraw' => 'books.approve.',
        'api.v1.legal.entities.books.entries.store' => 'books.prepare.',
        'api.v1.legal.entities.books.entries.update' => 'books.prepare, or books.record for a draft of somebody else.',
        'api.v1.legal.entities.books.entries.destroy' => 'The same.',
        'api.v1.legal.entities.books.entries.reverse' => 'books.record.',
        'api.v1.legal.entities.books.completeness.expectations.store' => 'books.review.',
        'api.v1.legal.entities.books.completeness.expectations.end' => 'books.review.',
        'api.v1.legal.entities.books.completeness.gaps.store' => 'books.prepare or books.review.',
        'api.v1.legal.entities.books.completeness.gaps.accept' => 'books.approve.',
        'api.v1.legal.entities.books.completeness.gaps.settle' => 'books.review.',
        'api.v1.legal.entities.books.quiet-months.store' => 'books.prepare.',
        'api.v1.legal.entities.books.rights.store' => 'admin.manage_users, and the right itself.',
        'api.v1.legal.entities.books.rights.revoke' => 'The same.',
        'api.v1.legal.entities.books.rule.store' => 'An owner alone.',
        'api.v1.legal.entities.books.approve' => 'books.approve.',
        'api.v1.legal.entities.books.close' => 'books.prepare, or books.record.',
        'api.v1.legal.entities.books.hand-in' => 'books.prepare, or books.record.',
        'api.v1.legal.entities.books.return' => 'books.review or books.approve, or whoever handed it in.',
        'api.v1.legal.entities.books.review' => 'books.review.',
        'api.v1.legal.entities.books.withdraw' => 'books.approve.',
        'api.v1.legal.sources.normalise' => 'Tidies an address somebody typed. Nothing is written.',
        'api.v1.legal.packs.rules.versions.simulate' => 'Runs a rule over invented facts. Nothing is written.',
        'api.v1.legal.approvals.reject' => 'Saying no is always possible. The gate asks whether this person may decide.',
        'api.v1.legal.approvals.withdraw' => 'Taking back one\'s own request. The gate asks whose it was.',
        'api.v1.legal.approvals.approve' => 'Each operation names its own authority, and the gate asks for it.',
        'api.v1.legal.approvals.take-back' => 'Whoever gave an approval takes it back. The gate asks whose it was, and the route for the password.',
        'api.v1.legal.closing.periods.store' => 'Preparing the books can be given for one company alone, so it is asked for the company that the request names.',
        'api.v1.legal.closing.checklist.complete' => 'Each step of a close belongs to a different person, and the step names whose it is.',
        'api.v1.legal.closing.checklist.withdraw' => 'The same steps, taken back.',
        'api.v1.legal.closing.missing-data.settle' => 'Whoever was asked for something answers, and need not prepare closings. The workspace asks everybody else for that.',
        'api.v1.legal.closing.review.decide' => 'The reviewer somebody named decides it with nothing but that. The gate asks everybody else for the permission.',
        'api.v1.legal.closing.packages.store' => 'Each kind of package names its own authority, and whoever makes one is asked for it.',
        'api.v1.legal.inbox.tasks.progress' => 'Whoever holds a task says how far along it is. Nobody else may.',
        'api.v1.legal.obligations.escalations.answer' => 'Only the person asked to step in answers, and they need not manage obligations.',
        'api.v1.legal.entities.executive-reviews.store' => 'Starts a reading of what is on record. Each step of it is authorised again for whoever opens it.',

        // An adviser's own pages. They answer nobody without an engagement that stands, and nobody inside has one.
        'api.v1.legal.portal.reviews.verdict' => 'An adviser says what they think of what they were asked to read.',
        'api.v1.legal.portal.reviews.sign-rule' => 'An adviser signs the text of a rule they were asked about. The route asks for the password.',
        'api.v1.legal.portal.reviews.approve-report' => 'An adviser approves a report they were asked about. The route asks for the password.',
        'api.v1.legal.portal.notes.store' => 'An adviser writes a note under their own name.',
        'api.v1.legal.portal.notes.mark' => 'An adviser says whether a note of theirs is privileged.',
        'api.v1.legal.portal.requests.store' => 'An adviser asks for work or for a paper that is missing.',
        'api.v1.legal.portal.requests.close' => 'An adviser closes what they asked for.',
        'api.v1.legal.portal.documents.store' => 'An adviser hands in a paper of theirs.',
    ];

    /**
     * Acts that need one of the serious authorities and do not ask for the password again.
     *
     * @var array<string, string>
     */
    private const SERIOUS_AND_ASKS_NO_PASSWORD = [
        'Asks somebody for a yes. The yes is given with a password, and nothing happens without it' => [
            'api.v1.legal.entities.governance-acts.registrations.withdrawal', 'api.v1.legal.sources.versions.acceptance', 'api.v1.legal.packs.versions.publication',
            'api.v1.legal.packs.merge-reviews.decision', 'api.v1.legal.packs.rules.versions.activation', 'api.v1.legal.sources.coverage.certification',
            'api.v1.legal.filings.external-approval.request',
        ],
        'Asks for it itself, once nothing else is missing. Nobody types a password to be told that sending is off' => [
            'api.v1.legal.filings.submit', 'api.v1.legal.entities.outward.attempts.try',
        ],
        'Reads what became of something that was already handed over' => ['api.v1.legal.filings.submissions.check'],
        'Says no, or that something was read. Nothing comes into force' => [
            'api.v1.legal.sources.review', 'api.v1.legal.sources.versions.reject', 'api.v1.legal.packs.merge-reviews.reject',
            'api.v1.legal.tax-provisions.reject', 'api.v1.legal.tax-credits.reject', 'api.v1.legal.tax-period-results.reject',
            'api.v1.legal.obligations.overrides.reject', 'api.v1.legal.changes.recommendations.reject', 'api.v1.legal.restatements.answer',
            'api.v1.legal.jurisdictions.exchange-rates.refuse',
        ],
        'Writes a draft of a rule. Putting the draft in force is another act, and that one asks' => ['api.v1.legal.changes.recommendations.accept'],
        'Takes back what was allowed. It only narrows what may be read or done' => [
            'api.v1.legal.mailboxes.withdraw', 'api.v1.legal.intercompany-links.revoke', 'api.v1.legal.entities.officer.leave.end',
        ],
        'Puts a name against a rule. The activation that needs the name asks for the password' => ['api.v1.legal.packs.rules.versions.responsibility'],
        'Puts a waiting operation on a work list. Nothing is released' => ['api.v1.legal.guardrails.decisions.escalate'],
        'Tries a policy on what already happened. Nothing is written' => ['api.v1.legal.guardrails.dry-run'],
    ];

    /** The authorities whose use is worth a password: what is in force, what leaves, who may look. */
    private const SERIOUS = [
        'legal.approve_rules', 'legal.approve_actions', 'legal.manage_settings', 'legal.manage_advisors',
        // Taken out of the second one when tax was given permissions of its own.
        'tax.review_calculations', 'tax.approve_returns', 'tax.approve_settings',
    ];

    /**
     * Every legal door, whatever is behind it, with nobody at it and then with somebody who holds
     * nothing. The routes come from the router, so one added tomorrow is knocked on tomorrow.
     */
    #[Test]
    public function no_legal_door_opens_to_nobody_or_to_a_reader_who_holds_nothing(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->withoutMiddleware(ThrottleRequests::class);
        $doors = $this->legalDoors();
        self::assertGreaterThan(200, count($doors));

        foreach ($doors as [$verb, $uri]) {
            self::assertSame(401, $this->json($verb, $uri)->status(), $verb.' '.$uri.' answers somebody who has not signed in');
        }

        $reader = $this->userWith([], [$company->id]);

        foreach ($doors as [$verb, $uri]) {
            $answer = $this->actingAs($reader)->json($verb, $uri);
            self::assertContains($answer->status(), [403, 404], $verb.' '.$uri.' answers '.$answer->status().' to a reader who holds nothing');
        }
    }

    #[Test]
    public function being_allowed_to_look_changes_nothing_at_any_legal_door(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->withoutMiddleware(ThrottleRequests::class);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$company->id]);
        $open = [];

        foreach ($this->legalDoors() as [$verb, $uri, $route]) {
            if ($verb === 'GET') {
                continue;
            }

            $costs = array_filter($route->gatherMiddleware(), static fn (mixed $entry): bool => is_string($entry)
                && str_starts_with($entry, 'permission:') && $entry !== 'permission:'.Permissions::LEGAL_VIEW);

            if ($costs === []) {
                $open[] = (string) $route->getName();

                if (str_contains($uri, '/portal/')) {
                    self::assertContains($this->actingAs($reader)->json($verb, $uri)->status(), [403, 404], $verb.' '.$uri.' answers somebody who works here');
                }

                continue;
            }

            self::assertContains($this->actingAs($reader)->json($verb, $uri)->status(), [403, 404], $verb.' '.$uri.' lets a reader who may only look change something');
        }

        self::assertEqualsCanonicalizing(array_keys(self::LEGAL_VERBS_THAT_COST_ONLY_LOOKING), $open, 'a legal route that changes something costs no permission of its own');
    }

    /**
     * A session left open on a desk can read what its owner may read. It cannot put a rule in force,
     * let something past a check, sign a figure or hand a company's legal records to its readers.
     */
    #[Test]
    public function every_serious_legal_act_asks_for_the_password_again_or_says_why_it_does_not(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->withoutMiddleware(ThrottleRequests::class);

        $excused = array_merge(...array_values(self::SERIOUS_AND_ASKS_NO_PASSWORD));
        $silent = [];
        $asking = [];

        foreach ($this->legalDoors() as [$verb, $uri, $route]) {
            $middleware = $route->gatherMiddleware();
            $serious = array_filter($middleware, static fn (mixed $entry): bool => is_string($entry) && str_starts_with($entry, 'permission:')
                && array_intersect(self::SERIOUS, explode('|', substr($entry, strlen('permission:')))) !== []);

            if (in_array('reauth', $middleware, true)) {
                $asking[] = [$verb, $uri, (string) $route->getName()];
            } elseif ($verb !== 'GET' && $serious !== []) {
                $silent[] = (string) $route->getName();
            }
        }

        self::assertEqualsCanonicalizing($excused, $silent, 'a serious legal act asks nobody for a password. Put `reauth` on the route, or say here why it needs none');

        // Who reaches a legal person follows from the first three, and who speaks for it from the
        // last two, whatever permission they cost.
        foreach (['companies.propose', 'companies.verify', 'companies.unlink', 'governance-acts.record', 'governance-acts.withdraw'] as $grant) {
            self::assertContains('api.v1.legal.entities.'.$grant, array_column($asking, 2));
        }

        // Not only named on the route. Asked, with a token whose password was typed an hour ago.
        $holder = $this->userWithEverything([$company->id]);
        $token = $holder->createToken('desk');
        $token->accessToken->forceFill(['reauth_confirmed_at' => now()->subHour()])->save();
        self::assertGreaterThan(20, count($asking));

        foreach ($asking as [$verb, $uri]) {
            $this->app['auth']->forgetGuards();
            $answer = $this->withToken($token->plainTextToken)->json($verb, $uri);
            self::assertContains($answer->status(), [403, 404], $verb.' '.$uri.' answered '.$answer->status());

            if ($answer->status() === 403) {
                self::assertSame('reauth_required', $answer->json('error'), $verb.' '.$uri);
            }
        }
    }

    /** @return list<array{0: string, 1: string, 2: RoutingRoute}> */
    private function legalDoors(): array
    {
        return self::doorsUnder('legal/');
    }
}
