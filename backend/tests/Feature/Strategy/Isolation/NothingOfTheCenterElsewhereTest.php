<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/**
 * Whoever the center of a company is closed to, walking every page of the application that is not the center:
 * the search, the inbox, the approvals, the work, the reports, the trail and whatever is added to them.
 */
final class NothingOfTheCenterElsewhereTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy();
    }

    /** @return iterable<string, array{0: string}> */
    public static function whoeverItIsClosedTo(): iterable
    {
        yield 'who holds one of its two sets of books' => ['half'];
        yield 'who may read everything of it but the center' => ['without'];
        yield 'an adviser from outside' => ['adviser'];
    }

    #[Test]
    #[DataProvider('whoeverItIsClosedTo')]
    public function no_other_page_tells_anything_of_the_center_to_whoever_it_is_closed_to(string $who): void
    {
        $reader = $this->someone($who);
        $this->signIn($reader);
        // Whoever works for a business from outside asks about one of its companies at a time.
        $over = $who === 'adviser' ? 'entities='.$this->twoBooks->id : 'companies=all&entities=all';
        $this->everythingElse($over);
        $before = $this->everythingElse($over);
        $this->fill($this->twoBooks, 200_000);
        $this->noticesOf($this->twoBooks);

        $after = $this->everythingElse($over);
        $moved = array_filter(array_map(static function (array $was, array $is): array {
            [$was, $is] = [Arr::dot($was), Arr::dot($is)];

            return array_map(static fn (string $place): string => $place.': '.mb_substr(json_encode([$was[$place] ?? null, $is[$place] ?? null], JSON_UNESCAPED_UNICODE), 0, 160),
                array_slice(array_keys(array_filter($was + $is, static fn (mixed $_, string|int $place): bool => ($was[$place] ?? null) !== ($is[$place] ?? null), ARRAY_FILTER_USE_BOTH)), 0, 3));
        }, $before, $after));

        $this->assertSame([], array_combine(array_intersect_key(array_keys($before), $moved), $moved));
        $this->assertGreaterThan($who === 'adviser' ? 15 : 200, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));
    }

    /**
     * What waits for a yes is answered at a page of its own as well, by its number and whichever part it is of.
     */
    #[Test]
    public function a_request_of_the_center_is_answered_by_nobody_who_holds_only_part_of_the_books(): void
    {
        $this->fill($this->twoBooks, 200_000);
        $everything = array_keys(Permissions::catalogue());
        $half = $this->userWith($everything, [$this->books['gulf']->id]);
        $whole = $this->userWith($everything, [$this->books['gulf']->id, $this->books['riyadh']->id]);

        foreach (ApprovalOperation::OF_STRATEGY as $operation) {
            DB::table('approvals')->where('id', 200_001)->update(['operation' => $operation]);
            $request = Approval::query()->withoutGlobalScopes()->findOrFail(200_001);

            $this->assertFalse(app(ApprovalGate::class)->mayAnswer($half, $request), $operation);
            $this->assertTrue(app(ApprovalGate::class)->mayAnswer($whole, $request), $operation);
            $this->signIn($whole);
            $this->assertNull($this->ask('GET', '/api/v1/legal/approvals/200001?entities=all')->assertOk()->json('data.payload_withheld_because'), $operation);
            $this->signIn($half);
            $this->ask('GET', '/api/v1/legal/approvals/200001?entities=all')->assertNotFound();

            foreach (['approval', 'refusal', 'withdrawal'] as $act) {
                $this->ask('POST', '/api/v1/legal/approvals/200001/'.$act.'?entities=all', ['payload_digest' => str_repeat('a', 64), 'digest' => str_repeat('a', 64), 'note' => 'Invented']);
            }

            $this->assertSame(Approval::PENDING, DB::table('approvals')->where('id', 200_001)->value('status'), $operation);
        }
    }

    private function someone(string $who): User
    {
        $everything = array_keys(Permissions::catalogue());

        return match ($who) {
            'half' => $this->userWith($everything, [$this->books['gulf']->id]),
            'without' => $this->userWith(array_values(array_filter($everything, static fn (string $one): bool => ! str_starts_with($one, 'strategy.'))), [$this->books['gulf']->id, $this->books['riyadh']->id]),
            'adviser' => $this->engaged(),
        };
    }

    /** One of every kind the center gives notice of. */
    private function noticesOf(LegalEntity $company): void
    {
        foreach (NotificationTypes::catalogue() as $type => $its) {
            if (str_starts_with((string) $its['permission'], 'strategy.')) {
                app(NotificationDispatcher::class)->dispatch(new Candidate(
                    type: $type, companyId: null, dedupeKey: 'invented:'.$type, severity: 'warning', title: 'Invented', titleAr: 'Invented',
                    ageExempt: true, announceOnFirstRun: true, legalEntityId: (int) $company->id,
                ), new DetectionWindow(null, now()->toImmutable()));
            }
        }

        $this->assertGreaterThan(0, Notification::query()->where('user_id', $this->insider->id)->count());
    }

    /** @return array<string, array{0: int, 1: mixed}> */
    private function everythingElse(string $over): array
    {
        $numbers = ['entity' => $this->twoBooks->id, 'legalEntity' => $this->twoBooks->id, 'company' => $this->books['gulf']->id, 'user' => $this->insider->id];
        $answers = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/v1/') || str_starts_with($route->uri(), 'api/v1/strategy/') || isset(self::GROWS_BY_ITSELF[$route->uri()])) {
                continue;
            }

            $given = [];

            foreach ($route->parameterNames() as $name) {
                $given[$name] = $numbers[$name] ?? array_values(preg_grep('/^(?:'.($route->wheres[$name] ?? '.+').')$/', ['200001', '2026', '2026-03', 'x', 'json']))[0] ?? null;
            }

            // An address that takes a word nobody here has is held by the tests of its own part.
            if (in_array(null, $given, true)) {
                continue;
            }

            $address = preg_replace_callback('/\{(\w+)\??\}/', static fn (array $in): string => (string) $given[$in[1]], $route->uri());

            foreach (str_contains($route->uri(), 'search') ? ['&q=Invented', '&q=Harbour'] : [''] as $words) {
                $answer = $this->ask('GET', '/'.$address.'?'.$over.'&from=2026-01-01&to=2027-06-30&currency=KWD'.$words);
                $answers[$address.$words] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? $answer->json() : null];
            }
        }

        return $answers;
    }

    private const GROWS_BY_ITSELF = [
        'api/v1/admin/audit-log' => 'every look adds a line',
        'api/v1/legal/portal/entities/{entity}/activity' => 'a look of the adviser adds a line, and again after some minutes',
    ];
}
