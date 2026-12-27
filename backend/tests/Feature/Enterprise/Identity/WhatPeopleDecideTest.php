<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Identity\IdentityChanged;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Fabric\Identity\WhatItTouches;
use App\Domain\Fabric\Keep\Forget;
use App\Models\AuditLog;
use App\Models\ConnectSource;
use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** Yes, no, another, split, join and back again: what a person decided holds against every rule, and nothing of it is lost. */
final class WhatPeopleDecideTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise();
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function what_a_person_refused_is_not_asked_again_until_one_of_the_two_says_something_else(): void
    {
        $this->twoAlike();
        $question = $this->questions($this->ours)->sole();
        $this->does(fn (Things $things) => $things->reject($question, $this->decides($question->fabric_entity_id)));

        $this->assertSame(0, $this->look($this->ours, 'product')->proposed);
        // Another price is no other article.
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose night creme', 'price' => '4', 'seen_at' => now()->addMinute()->toIso8601String()]);
        $this->assertSame(0, $this->look($this->ours, 'product')->proposed);

        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose night cream', 'price' => '4', 'seen_at' => now()->addMinutes(2)->toIso8601String()]);
        $this->assertSame(1, $this->look($this->ours, 'product')->proposed);
        $this->assertContains('refused_before', array_column($this->questions($this->ours)->sole()->against, 'code'));

        // A code that is equal on both sides now is certain to a rule, and still only a question where somebody said no.
        $this->offers($this->of['store'], 'p1', ['name' => 'Rose night cream', 'sku' => 'RNC', 'seen_at' => now()->addMinutes(3)->toIso8601String()]);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose night cream', 'sku' => 'RNC', 'seen_at' => now()->addMinutes(3)->toIso8601String()]);
        $this->look($this->ours, 'product');
        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
        $this->assertSame('same_sku', $this->questions($this->ours)->sole()->rule);
    }

    #[Test]
    public function in_a_chain_the_one_that_was_refused_stays_out_whatever_comes_later(): void
    {
        [$a, $b, $c] = [$this->of['store'], $this->of['storeTwo'], $this->of['carrier']];
        $this->offers($a, 'a', ['name' => 'Rose cream', 'sku' => 'RC-1']);
        $this->offers($b, 'b', ['name' => 'Rose cream', 'sku' => 'RC-1', 'barcode' => self::BAR_CODE]);
        $this->offers($c, 'c', ['name' => 'Rose creme', 'sku' => 'X-77']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $this->does(fn (Things $things) => $things->reject($question, $this->decides($question->fabric_entity_id)));
        $hangs = $this->hanging($this->ours, 'product');
        $this->assertCount(2, array_unique($hangs));

        // A fourth one that is certainly the third and certainly the second does not bring them together.
        $d = $this->of['table'];
        $this->offers($d, 'd', ['name' => 'Something', 'sku' => 'X-77', 'barcode' => self::BAR_CODE]);
        $this->look($this->ours, 'product');
        $now = $this->hanging($this->ours, 'product');

        $this->assertSame($now["source:{$a->id}|p:a"], $now["source:{$b->id}|p:b"]);
        $this->assertNotSame($now["source:{$b->id}|p:b"], $now["source:{$c->id}|p:c"]);
        $this->assertCount(2, array_unique($now));
        $this->assertSame(['refused_before'], array_column($this->questions($this->ours)->sole()->against, 'code'));
    }

    #[Test]
    public function yes_brings_everything_of_the_other_along_and_taking_it_back_brings_back_what_was(): void
    {
        Event::fake([IdentityChanged::class]);
        $this->offers($this->of['store'], 'p1', ['name' => 'Rose night cream', 'sku' => 'A-1']);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose night creme', 'sku' => 'B-1']);
        $this->offers($this->of['carrier'], 'r1', ['name' => 'Parcel 7', 'sku' => 'B-1']);
        $this->sells($this->of['storeTwo'], '1', ['total' => '30'], [['key' => 'a', 'product_key' => 'q1', 'quantity' => 1, 'total' => '30']]);
        $this->look($this->ours, 'product');
        $before = $this->hanging($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $asked = $question->only(['origin', 'key', 'rule', 'evidence', 'against', 'fabric_entity_id']);

        $touches = $this->does(fn (Things $things) => $this->app->make(WhatItTouches::class)->of($question));
        $this->assertSame([1, [['dataset' => 'order_lines', 'currency' => 'KWD', 'amount' => '30.000000', 'rows' => 1]]], [$touches['keys'], $touches['money']]);

        $change = $this->does(fn (Things $things) => $things->link($question, $this->decides($question->fabric_entity_id)));
        $this->assertCount(1, array_unique($this->hanging($this->ours, 'product')));
        $this->assertCount(0, $this->questions($this->ours));
        Event::assertDispatched(IdentityChanged::class, static fn (IdentityChanged $told): bool => $told->change === (int) $change->id && count($told->things) === 2);
        $entry = AuditLog::query()->where('action', 'enterprise.identity.link')->sole();
        $this->assertSame([(int) $this->owner->id, (int) $this->ours->id], [(int) $entry->user_id, (int) $entry->legal_entity_id]);
        $this->assertStringNotContainsString('laid side by side', (string) json_encode($entry->context), 'what was typed stands with the change');

        $this->does(fn (Things $things) => $things->undo($change, $this->decides($change->fabric_entity_id, 'They are two sizes')));
        $this->assertSame($before, $this->hanging($this->ours, 'product'));
        $this->assertSame($asked, $this->questions($this->ours)->sole()->only(array_keys($asked)), 'and it is asked again');
        $this->assertSame(0, $this->look($this->ours, 'product')->proposed);

        $this->refused('undone_already', fn (Things $things) => $things->undo($change->refresh(), $this->decides($change->fabric_entity_id)));
        $this->assertGreaterThan(count($before) + 1, DB::table('fabric_entity_links')->count(), 'nothing was removed');
    }

    #[Test]
    public function what_was_split_stays_apart_against_the_rule_that_joined_it_and_comes_back_when_that_is_undone(): void
    {
        foreach (['store', 'storeTwo'] as $at => $store) {
            $this->offers($this->of[$store], 'p'.$at, ['sku' => 'ABC', 'name' => 'Rose cream']);
        }

        $this->look($this->ours, 'product');
        $before = $this->hanging($this->ours, 'product');
        $thing = array_values($before)[0];
        $link = $this->questions($this->ours, FabricEntityLink::LINKED)->last();
        $this->refused('not_these_links', fn (Things $things) => $things->split($this->thing($thing), [], $this->decides($thing)));
        $change = $this->does(fn (Things $things) => $things->split($this->thing($thing), [(int) $link->id], $this->decides($thing)));

        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
        $this->look($this->ours, 'product');
        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
        $this->assertCount(0, $this->questions($this->ours));

        $this->does(fn (Things $things) => $things->undo($change, $this->decides($thing)));
        $this->assertSame($before, $this->hanging($this->ours, 'product'));
        $this->assertCount(0, $this->questions($this->ours, FabricEntityLink::REJECTED));
    }

    #[Test]
    public function what_a_rule_joined_is_taken_back_for_good_and_a_later_decision_goes_first(): void
    {
        $this->offers($this->of['store'], 'p1', ['name' => 'Rose cream', 'sku' => 'A-1']);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Oak table', 'sku' => 'B-1']);
        $this->look($this->ours, 'product');
        $before = $this->hanging($this->ours, 'product');
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Oak table', 'sku' => 'A-1', 'seen_at' => now()->addMinute()->toIso8601String()]);
        $this->assertSame(1, $this->look($this->ours, 'product')->joined);
        $byRule = FabricEntityChange::query()->withoutLegalEntityScope()->sole();
        $this->assertNull($byRule->made_by);

        $keep = $byRule->fabric_entity_id;
        $split = $this->does(fn (Things $things) => $things->split($this->thing($keep), [$this->questions($this->ours, FabricEntityLink::LINKED)->firstWhere('key', 'p:q1')->id], $this->decides($keep)));
        $this->refused('decided_on_since', fn (Things $things) => $things->undo($byRule, $this->decides($keep)));
        $this->does(fn (Things $things) => $things->undo($split, $this->decides($keep)));

        // What the split held is there again under other numbers, so the older change is told by what it left.
        $this->refused('decided_on_since', fn (Things $things) => $things->undo($byRule, $this->decides($keep)));
        $again = $this->does(fn (Things $things) => $things->split($this->thing($keep), [$this->questions($this->ours, FabricEntityLink::LINKED)->firstWhere('key', 'p:q1')->id], $this->decides($keep)));
        $this->look($this->ours, 'product');
        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
        $this->assertCount(2, $before);
        $this->assertNotNull($again->other_entity_id);
    }

    #[Test]
    public function a_joined_thing_brings_along_what_had_joined_it_and_leaves_with_it(): void
    {
        foreach (['a' => 'store', 'b' => 'storeTwo', 'c' => 'carrier'] as $key => $source) {
            $this->offers($this->of[$source], $key, ['name' => ['a' => 'Rose cream', 'b' => 'Oak table', 'c' => 'Green tea'][$key]]);
        }

        $this->look($this->ours, 'product');
        [$a, $b, $c] = array_values($this->hanging($this->ours, 'product'));
        $this->does(fn (Things $things) => $things->join($this->thing($b), $this->thing($c), $this->thing($c)->lock_version, $this->decides($b)));
        $change = $this->does(fn (Things $things) => $things->join($this->thing($a), $this->thing($b), $this->thing($b)->lock_version, $this->decides($a)));
        $this->assertSame([$a, $a], [$this->thing($b)->joined_into_id, $this->thing($c)->joined_into_id]);
        $this->does(fn (Things $things) => $things->undo($change, $this->decides($a)));
        $this->assertSame([null, $b], [$this->thing($b)->joined_into_id, $this->thing($c)->joined_into_id]);
        $this->assertCount(2, array_unique($this->hanging($this->ours, 'product')));
    }

    #[Test]
    public function another_thing_is_chosen_and_the_question_is_refused(): void
    {
        $this->twoAlike();
        $this->offers($this->of['carrier'], 'z', ['name' => 'Oak table']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $table = $this->thingOf($this->ours, 'product', $this->of['carrier'], 'p:z');
        $this->does(fn (Things $things) => $things->linkInstead($question, $this->thing($table), $this->decides($question->fabric_entity_id)));

        $this->assertSame($table, $this->thingOf($this->ours, 'product', $question->origin, $question->key));
        $this->assertCount(1, $this->questions($this->ours, FabricEntityLink::REJECTED));
        $this->assertCount(0, $this->questions($this->ours));
    }

    #[Test]
    public function several_are_answered_at_once_only_where_the_same_rule_found_the_same(): void
    {
        foreach (['Summer', 'Winter'] as $at => $name) {
            $this->takeIn($this->of['ads'], 'campaigns', [['key' => '77'.$at, 'level' => 'campaign', 'name' => $name, 'state' => 'on']]);
            $this->sells($this->of['store'], (string) $at, ['came_campaign' => strtolower($name)]);
        }

        $this->takeIn($this->of['adsTwo'], 'campaigns', [['key' => '990', 'level' => 'campaign', 'name' => 'Summer', 'state' => 'on']]);
        $this->takeIn($this->of['adsTwo'], 'campaigns', [['key' => '991', 'level' => 'campaign', 'name' => 'Rain', 'state' => 'on']]);
        $this->sells($this->of['storeTwo'], '9', ['came_campaign' => 'rain']);
        $this->look($this->ours, 'campaign');
        $all = $this->questions($this->ours);
        $this->refused('not_alike', fn (Things $things) => $things->several($this->asRead($all->all()), true, 'All of them', $this->owner));

        $alike = $all->where('rule', 'campaign_words')->where('sureness', 'likely')->values();
        $this->assertCount(2, $alike);
        $done = $this->does(fn (Things $things) => $things->several($this->asRead($alike->all()), true, 'The names were given by us', $this->owner));
        $this->assertCount(2, $done);
        $this->assertCount(0, $this->questions($this->ours)->whereIn('id', $alike->pluck('id')));
    }

    #[Test]
    public function who_read_an_older_state_and_who_gives_no_reason_decides_nothing(): void
    {
        $this->twoAlike();
        $question = $this->questions($this->ours)->sole();
        $this->refused('changed_meanwhile', fn (Things $things) => $things->link($question, $this->decides($question->fabric_entity_id, lock: 99)));
        $this->refused('without_a_reason', fn (Things $things) => $things->link($question, $this->decides($question->fabric_entity_id, '  ')));
        $this->does(fn (Things $things) => $things->link($question, $this->decides($question->fabric_entity_id)));
        $this->refused('answered_already', fn (Things $things) => $things->reject($question, $this->decides($question->fabric_entity_id)));
    }

    #[Test]
    public function a_person_who_is_forgotten_is_found_by_no_link_and_not_in_odoo_either(): void
    {
        $noor = $this->customerOf($this->ours, self::SAME_CUSTOMER);
        $this->mirror('ours')->partner('Noor Invented', ['email' => self::SAME_CUSTOMER, 'is_customer' => true]);

        foreach (['store', 'storeTwo'] as $store) {
            $this->sells($this->of[$store], '1', ['customer' => $noor]);
        }

        $this->look($this->ours, 'customer');
        $this->assertCount(3, $this->hanging($this->ours, 'customer'));
        $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Forget::class)->person($this->ours, 'email', self::SAME_CUSTOMER, $this->owner));

        $this->assertSame([], $this->hanging($this->ours, 'customer'));
        $this->assertSame(0, DB::table('fabric_entity_links')->where('key', 'not like', 'x%')->count());
        $this->look($this->ours, 'customer');
        $this->assertSame([], $this->hanging($this->ours, 'customer'));
    }

    #[Test]
    public function with_rows_in_them_the_tables_go_and_come_back(): void
    {
        $this->twoAlike();
        // Later steps of this release have tables that lean on these, and an older release takes those away first.
        $steps = array_map(static fn (string $file): object => require $file, array_values(array_filter(glob(database_path('migrations/2027_08_*.php')) ?: [],
            static fn (string $file): bool => strcmp(basename($file), '2027_08_05_090000') >= 0 && str_contains((string) file_get_contents($file), 'fabric_entities'))));
        $this->assertNotSame([], $steps);

        foreach (array_reverse($steps) as $step) {
            $step->down();
        }

        $this->assertFalse(Schema::hasTable('fabric_entities'));
        $this->assertGreaterThan(0, DB::table('fabric_listings')->count(), 'what the sources said is untouched');

        foreach ($steps as $step) {
            $step->up();
        }

        $this->assertSame(2, $this->look($this->ours, 'product')->linked);
        $this->assertCount(1, $this->questions($this->ours));
    }

    /** Two articles of two stores whose names are alike. */
    private function twoAlike(): void
    {
        $this->offers($this->of['store'], 'p1', ['name' => 'Rose night cream']);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose night creme']);
        $this->look($this->ours, 'product');
    }

    private function does(\Closure $work): mixed
    {
        return $this->inCompany($this->ours, $this->owner, fn (): mixed => $work($this->app->make(Things::class)));
    }

    private function refused(string $why, \Closure $work): void
    {
        try {
            $this->does($work);
        } catch (DecisionRefused $no) {
            $this->assertSame($why, $no->why);

            return;
        }

        $this->fail('It was carried out.');
    }

    /**
     * @param  array<FabricEntityLink>  $questions
     * @return list<array{question: FabricEntityLink, lock: int}>
     */
    private function asRead(array $questions): array
    {
        return array_values(array_map(fn (FabricEntityLink $one): array => ['question' => $one, 'lock' => $this->thing($one->fabric_entity_id)->lock_version], $questions));
    }
}
