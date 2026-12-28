<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Access\Permissions as P;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\ConnectSource;
use App\Models\FabricEntityChange;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** The queue, both sides of a question, the answers to it, and who is told what. */
final class TheReviewIsAskedTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    private const array WHY = ['why' => 'The packs were laid side by side'];

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise();
        $this->of = $this->sources($this->ours);
        $this->actingAs($this->owner);
    }

    #[Test]
    public function a_question_shows_both_sides_and_what_speaks_for_it_and_a_yes_ends_it(): void
    {
        $this->alike('Rose night cream');
        $told = $this->getJson($this->at('matches?kind=product'))->assertOk();
        $question = $told->json('data.0');

        $this->assertSame([1, 1], [$told->json('meta.total'), collect($told->json('meta.kinds'))->firstWhere('key', 'product')['open']]);
        $this->assertSame(['like_name'], array_column($question['for'], 'code'));
        $this->assertSame([], $question['against']);
        $this->assertSame([1, 1], [count($question['ours']), count($question['theirs'])]);
        $this->assertSame($question['ours'][0]['name'], $question['for'][0]['ours'], 'what the thing says stands on the side of the thing');
        $this->assertSame($question['theirs'][0]['name'], $question['for'][0]['theirs']);

        $whole = $this->getJson($this->at("matches/{$question['id']}"))->assertOk()->json('data');
        $this->assertSame(1, $whole['touches']['keys']);
        $this->assertNotNull($whole['other_thing']);

        $this->postJson($this->at("matches/{$question['id']}/confirm"), ['lock_version' => $question['lock_version']])->assertUnprocessable()->assertJsonValidationErrors('why');
        $this->postJson($this->at("matches/{$question['id']}/confirm"), [...self::WHY, 'lock_version' => $question['lock_version'] + 1])->assertConflict()->assertJsonPath('problems', ['changed_meanwhile']);
        $this->postJson($this->at("matches/{$question['id']}/confirm"), [...self::WHY, 'lock_version' => $question['lock_version']])->assertOk()->assertJsonPath('data.act.key', 'link');
        $this->postJson($this->at("matches/{$question['id']}/reject"), [...self::WHY, 'lock_version' => $question['lock_version']])->assertConflict()->assertJsonPath('problems', ['answered_already']);
        $this->assertSame([], $this->getJson($this->at('matches'))->json('data'));

        $thing = $this->getJson($this->at("things/{$question['thing']}"))->assertOk()->json('data');
        $this->assertCount(2, $thing['parts']);
        $change = $thing['changes'][0];
        $this->assertSame([true, self::WHY['why'], $this->owner->name], [$change['may_undo'], $change['why']['text'], $change['by']]);
        $this->postJson($this->at("things/changes/{$change['id']}/undo"), [...self::WHY, 'lock_version' => $change['lock_version']])->assertOk();
        $this->assertCount(1, $this->getJson($this->at('matches'))->json('data'));
    }

    #[Test]
    public function what_is_of_another_company_is_not_there_whatever_is_said_with_it(): void
    {
        $theirs = $this->sources($this->theirs);
        $this->offers($theirs['store'], 'x1', ['name' => 'Rose night cream']);
        $this->offers($theirs['storeTwo'], 'y1', ['name' => 'Rose night cream']);
        $this->look($this->theirs, 'product');
        $foreign = $this->questions($this->theirs)->sole();
        $this->unattended($this->theirs, fn () => FabricEntityChange::query()->create(['legal_entity_id' => $this->theirs->id, 'kind' => 'product', 'fabric_entity_id' => $foreign->fabric_entity_id, 'act' => 'join', 'ended' => [], 'begun' => [], 'why' => 'rule:same_sku', 'made_at' => now()]));
        $change = DB::table('fabric_entity_changes')->where('legal_entity_id', $this->theirs->id)->max('id');
        $this->alike('Lemon soap');
        $own = $this->questions($this->ours)->sole();

        foreach (["matches/{$foreign->id}", "things/{$foreign->fabric_entity_id}"] as $address) {
            $this->getJson($this->at($address))->assertNotFound();
        }

        // Nothing is said of what is wrong with the rest: the number alone answers.
        foreach (["matches/{$foreign->id}/confirm", "matches/{$foreign->id}/reject", "matches/{$foreign->id}/another", "things/{$foreign->fabric_entity_id}/split", "things/{$foreign->fabric_entity_id}/join", "things/changes/{$change}/undo"] as $address) {
            $this->postJson($this->at($address))->assertNotFound();
        }

        $lock = ['lock_version' => 1, ...self::WHY];
        $this->postJson($this->at("matches/{$own->id}/another"), [...$lock, 'thing' => $foreign->fabric_entity_id])->assertNotFound();
        $this->postJson($this->at("things/{$own->fabric_entity_id}/join"), [...$lock, 'with' => $foreign->fabric_entity_id, 'with_lock_version' => 1])->assertNotFound();
        $this->postJson($this->at('matches/several'), [...self::WHY, 'yes' => true, 'matches' => [['id' => $own->id, 'lock_version' => 1], ['id' => $foreign->id, 'lock_version' => 1]]])->assertNotFound();
        $this->assertSame('proposed', $foreign->fresh()->state);
        $this->assertSame('proposed', $own->fresh()->state);
        $this->actingAs($this->stranger)->getJson($this->at('matches'))->assertNotFound();
    }

    #[Test]
    public function who_may_not_see_a_side_sees_that_there_is_one_and_decides_nothing(): void
    {
        $books = $this->mirror('ours');
        $id = $books->product('Rose cream of Odoo');
        DB::table('products')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->where('odoo_id', $id)->update(['default_code' => 'ABC', 'barcode' => '9501101530010']);
        $this->offers($this->of['store'], 'p1', ['sku' => 'ABC', 'barcode' => self::BAR_CODE, 'name' => 'Rose cream']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $body = [...self::WHY, 'lock_version' => $this->thing($question->fabric_entity_id)->lock_version];

        $this->actingAs($this->reviewer(P::ENTERPRISE_MATCH))->getJson($this->at('matches'))->assertOk();
        $told = $this->actingAs($this->reviewer(P::ENTERPRISE_MATCH, P::ENTERPRISE_VIEW_COMMERCE))->getJson($this->at("matches/{$question->id}"))->assertOk();
        $this->assertSame([false, true, null], [$told->json('data.may_decide'), $told->json('data.theirs.0.hidden'), $told->json('data.for.0.ours')]);

        foreach (['of Odoo', '9501101530010'] as $never) {
            $this->assertStringNotContainsString($never, (string) $told->getContent());
        }

        $this->postJson($this->at("matches/{$question->id}/confirm"), $body)->assertForbidden()->assertJsonPath('problems', ['side_not_shown']);
        $this->postJson($this->at('matches/several'), [...self::WHY, 'yes' => false, 'matches' => [['id' => $question->id, 'lock_version' => $body['lock_version']]]])->assertForbidden();
        $this->actingAs($this->reviewer(P::ENTERPRISE_MATCH, P::ENTERPRISE_VIEW_COMMERCE, P::PRODUCTS_VIEW))->postJson($this->at("matches/{$question->id}/confirm"), $body)->assertOk();
        $this->actingAs($this->reviewer(P::ENTERPRISE_VIEW_COMMERCE))->getJson($this->at('matches'))->assertForbidden();
        $this->postJson($this->at("matches/{$question->id}/reject"))->assertForbidden();
    }

    #[Test]
    public function several_are_answered_at_once_only_where_they_are_of_one_kind_and_nothing_speaks_against_them(): void
    {
        $this->alike('Rose night cream', 'a');
        $this->alike('Lemon hand soap', 'b');
        $this->offers($this->of['store'], 'c1', ['name' => 'Green tea body milk', 'sku' => 'GT-1']);
        $this->offers($this->of['storeTwo'], 'c2', ['name' => 'Green tea body milk', 'sku' => 'GT-2']);
        $this->look($this->ours, 'product');
        $all = collect($this->getJson($this->at('matches'))->assertOk()->json('data'));
        $these = static fn ($some): array => $some->map(static fn (array $one): array => ['id' => $one['id'], 'lock_version' => $one['lock_version']])->values()->all();
        $clear = $all->filter(static fn (array $one): bool => $one['against'] === []);
        $this->assertSame([3, 2], [$all->count(), $clear->count()]);

        $this->postJson($this->at('matches/several'), [...self::WHY, 'yes' => true, 'matches' => $these($all)])->assertUnprocessable()->assertJsonPath('problems', ['not_alike']);
        $this->assertCount(3, $this->questions($this->ours));
        $this->postJson($this->at('matches/several'), [...self::WHY, 'yes' => true, 'matches' => $these($clear)])->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(4, count(array_unique($this->hanging($this->ours, 'product'))));
    }

    #[Test]
    public function a_part_is_taken_out_and_two_are_made_one_by_hand(): void
    {
        $this->offers($this->of['store'], 'p1', ['name' => 'Rose cream', 'sku' => 'RC-50']);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose cream', 'sku' => 'RC-50']);
        $this->offers($this->of['table'], 'z1', ['name' => 'Something else entirely']);
        $this->look($this->ours, 'product');
        $found = $this->getJson($this->at('things?kind=product&search=rc-50'))->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $thing = $this->getJson($this->at("things/{$found['id']}"))->json('data');
        $this->postJson($this->at("things/{$found['id']}/split"), [...self::WHY, 'lock_version' => $thing['lock_version'], 'parts' => array_column($thing['parts'], 'id')])->assertUnprocessable()->assertJsonPath('problems', ['not_these_links']);
        $new = $this->postJson($this->at("things/{$found['id']}/split"), [...self::WHY, 'lock_version' => $thing['lock_version'], 'parts' => [$thing['parts'][1]['id']]])->assertOk()->json('data.other_thing');
        $other = $this->thingOf($this->ours, 'product', $this->of['table'], 'p:z1');

        $this->postJson($this->at("things/{$other}/join"), [...self::WHY, 'lock_version' => $this->thing($other)->lock_version, 'with' => $new, 'with_lock_version' => $this->thing($new)->lock_version])->assertOk();
        $this->assertCount(2, $this->getJson($this->at("things/{$other}"))->json('data.parts'));
        $this->assertSame($other, $this->getJson($this->at("things/{$new}"))->assertOk()->json('data.joined_into'));
    }

    #[Test]
    public function the_rules_are_sent_to_look_again_and_look_at_no_company_that_is_turned_off(): void
    {
        Queue::fake();
        $this->postJson($this->at('matches/look'))->assertStatus(202);
        Queue::assertPushed(LookForWhatIsOne::class, fn (LookForWhatIsOne $job): bool => $job->company === (int) $this->ours->id);

        $this->offers($this->of['store'], 'p1', ['name' => 'Rose cream']);
        $this->turnTheEnterprise(false);
        app()->call([new LookForWhatIsOne((int) $this->ours->id), 'handle']);
        $this->assertSame(0, DB::table('fabric_entities')->count());
    }

    /** Two offers of one name in two stores, looked at. */
    private function alike(string $name, string $key = 'p'): void
    {
        $this->offers($this->of['store'], $key.'1', ['name' => $name]);
        $this->offers($this->of['storeTwo'], $key.'2', ['name' => strtoupper($name)]);
        $this->look($this->ours, 'product');
    }

    private function at(string $address): string
    {
        return "/api/v1/enterprise/companies/{$this->ours->id}/{$address}";
    }

    private function reviewer(string ...$rights): User
    {
        $ids = Permission::query()->whereIn('key', [P::ENTERPRISE_VIEW, ...$rights])->pluck('id');
        $this->insider->permissionOverrides()->sync($ids->mapWithKeys(static fn (int $id): array => [$id => ['granted' => true]])->all());

        return $this->insider->fresh(['companies', 'permissionOverrides']);
    }
}
