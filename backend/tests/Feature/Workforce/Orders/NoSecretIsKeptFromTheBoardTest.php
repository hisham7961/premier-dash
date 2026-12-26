<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** Whatever way a password or a key is typed into work, it stands nowhere afterwards. The words round it stay. */
final class NoSecretIsKeptFromTheBoardTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    private const string SECRET = 'invented-9Zq4TtRx7';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWork();
    }

    #[Test]
    public function a_secret_typed_into_the_title_the_aim_the_inputs_a_note_a_question_or_an_answer_is_kept_nowhere(): void
    {
        $said = static fn (string $what): string => "{$what} password: ".self::SECRET;
        $office = $this->oursOffice;
        $layla = $this->employ($office);
        $url = "/api/v1/workforce/offices/{$office->id}/orders";
        $post = function (string $to, array $body, ?User $by = null) use ($url): array {
            return (array) $this->callAs($by ?? $this->insider, 'POST', $url.$to, $body)->assertSuccessful()->json('data');
        };

        $first = (int) $post('', ['title' => $said('Open the shop'), 'purpose' => $said('Read the orders'), 'to' => 'd'.$layla->id, 'input' => ['question' => $said('Which orders')], 'expects' => ['result' => $said('A list')], 'expected_outcome' => $said('We know')])['id'];
        $seen = fn (int $id): int => (int) DB::table('workforce_orders')->where('id', $id)->value('lock_version');
        $post("/$first/redirect", ['seen' => $seen($first), 'purpose' => $said('Read the returns'), 'why' => $said('The other shop')]);
        $post("/$first/pause", ['seen' => $seen($first), 'why' => $said('Not now')]);

        // Somebody is given work, asks back, and is answered.
        $theirs = $this->given($this->insider, ['title' => 'Count the boxes'], by: $this->owner);
        self::assertSame([], $this->board()->askBack($theirs, $this->as($this->insider), $said('Is it this one?')));
        self::assertSame([], $this->board()->answer($theirs->refresh(), $this->as($this->owner), $said('It is that one')));

        self::assertStringContainsString('Read the returns', (string) DB::table('workforce_orders')->where('id', $first)->value('purpose'));
        self::assertGreaterThanOrEqual(4, DB::table('workforce_order_notes')->count());
        foreach (['tasks', 'workforce_orders', 'workforce_order_aims', 'workforce_order_notes', 'workforce_events', 'audit_logs', 'in_app_notifications', 'jobs'] as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                self::assertSame(0, DB::table($table.' as one')->whereRaw('one::text like ?', ['%'.self::SECRET.'%'])->count(), $table);
            }
        }
        self::assertSame(4, DB::table('workforce_order_notes')->where('said', 'like', '%password: [redacted]%')->count());
    }
}
