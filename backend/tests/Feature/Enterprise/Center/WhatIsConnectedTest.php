<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Connecting\Views\ConnectedView;
use App\Models\Company;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectRefused;
use App\Models\ConnectSecret;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** What the first page of the area says of each system, and the way to connect one, as it stands at every step of it. */
final class WhatIsConnectedTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        $this->provider($this->shape('shape_shop'));
    }

    #[Test]
    public function a_system_is_called_well_only_after_a_reading_that_came_to_its_end(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $account->update(['answered_at' => now()]);
        $told = $this->told();
        self::assertSame('Not known yet', $this->cell($told, 'connected', $account, 'state')['said']['text']);
        self::assertNull($this->cell($told, 'connected', $account, 'until'));
        self::assertSame('1 kind of data not read whole yet', $this->cell($told, 'connected', $account, 'missing')['text']);
        self::assertSame(0, self::tile($told, 'well'));

        $this->readNow($stream);
        $told = $this->told();
        self::assertSame(['Healthy', 'good'], [$this->cell($told, 'connected', $account, 'state')['said']['text'], $this->cell($told, 'connected', $account, 'state')['tone']]);
        self::assertNotNull($this->cell($told, 'connected', $account, 'until'));
        self::assertSame(1, self::tile($told, 'well'));
        self::assertSame("/enterprise/integrations/accounts/{$account->id}?entity={$this->ours->id}", $this->row($told, 'connected', $account)['link']);
    }

    #[Test]
    public function what_needs_somebody_stands_first_with_the_one_next_step(): void
    {
        [$ends, , $stream] = $this->shopThatIsRead();
        $this->readNow($stream);
        $draft = $this->accountOf($this->ours, 'shape_ads', ['name' => 'Invented ads', 'state' => ConnectAccount::DRAFT]);
        self::assertNull($this->row($this->told(), 'to_do', $ends));
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $ends->id)->update(['ends_at' => now()->addDays(6)->addHours(22)]);
        $this->travel(6)->minutes();

        $told = $this->told();
        self::assertSame(2, self::tile($told, 'to_do'));
        // The day of the end is the company's: 22 hours after noon in universal time is past midnight in Kuwait.
        self::assertSame('The right to read it ends on 30 December 2026.', $this->cell($told, 'to_do', $ends, 'why')['text']);
        self::assertSame('Give the right to read again.', $this->cell($told, 'to_do', $ends, 'next')['text']);
        self::assertSame('Finish connecting the account.', $this->cell($told, 'to_do', $draft, 'next')['text']);

        // Nor is it kept quiet where something else is wrong as well.
        app(Stops::class)->stop($this->ours, $ends, 'The shop is counted', null, $this->owner);
        $this->travel(6)->minutes();
        $told = $this->told();
        self::assertSame('Reading is stopped here. The right to read it ends on 30 December 2026.', $this->cell($told, 'to_do', $ends, 'why')['text']);
        self::assertSame('Not being read', $this->cell($told, 'connected', $ends, 'state')['said']['text']);
        self::assertSame('Decide that reading goes on.', $this->cell($told, 'to_do', $ends, 'next')['text']);
        self::assertSame(1, self::tile($told, 'silent'));
    }

    #[Test]
    public function the_end_of_a_right_is_seen_a_week_before_although_nothing_was_read_yet(): void
    {
        [$waits] = $this->shopThatIsRead();
        self::assertNull($this->row($this->told(), 'to_do', $waits));
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $waits->id)->update(['ends_at' => now()->addDays(6)]);
        $this->travel(6)->minutes();
        $told = $this->told();
        self::assertSame('Give the right to read again.', $this->cell($told, 'to_do', $waits, 'next')['text']);
        self::assertSame('Not known yet', $this->cell($told, 'connected', $waits, 'state')['said']['text']);
    }

    #[Test]
    public function a_company_sees_its_own_and_of_an_account_of_another_only_the_source_it_was_given(): void
    {
        [$account, $source] = $this->shopThatIsRead($this->ours, $this->ownBooks);
        $account->update(['name' => 'Shop of the other company']);
        $foreign = $this->accountOf($this->theirs, 'shape_shop', ['name' => 'Shop of strangers']);

        // In a list too it is said how each does, and one that was never read is not told as doing well.
        $listed = $this->say('get', 'accounts')->assertOk();
        $this->assertSame([$account->id], array_column($listed->json('data'), 'id'));
        $this->assertSame('unknown', $listed->json('data.0.stands.code'));
        $theirs = $this->told($this->ownBooks);
        $row = $this->row($theirs, 'connected', $account, $this->ownBooks);
        self::assertSame("/enterprise/integrations/sources/{$source->id}?entity={$this->ownBooks->id}", $row['link']);
        self::assertStringNotContainsString('Shop of the other company', json_encode($theirs));
        self::assertStringNotContainsString($foreign->name, json_encode([$theirs, $this->told()]));
        $this->say('get', "accounts/{$account->id}", as: $this->owner, company: $this->ownBooks)->assertNotFound();

        $both = $this->actingAs($this->owner)->getJson('/api/v1/enterprise/views/'.ConnectedView::KEY."?companies={$this->ours->id},{$this->ownBooks->id}")->assertOk()->json('data');
        self::assertSame($this->ownBooks->displayName('en'), $this->cell($both, 'connected', $account, 'company', $this->ownBooks)['text']);
    }

    #[Test]
    public function the_books_in_odoo_stand_beside_the_others_as_their_own_account_says(): void
    {
        $odoo = OdooConnection::query()->findOrFail(Company::query()->withoutGlobalScopes()->findOrFail($this->books['ours']->id)->odoo_connection_id);
        $odoo->forceFill(['health_state' => 'failing', 'last_error_code' => 'authentication'])->save();
        $row = collect(self::block($this->told(), 'connected')['rows'])->firstWhere('key', "odoo-{$odoo->id}-{$this->ours->id}");
        self::assertSame(['Failing', 'Accounting and stock', '/admin/odoo'], [$row['cells']['state']['said']['text'], $row['cells']['area']['text'], $row['link']]);

        $this->say('get', 'accounts', as: $this->ofOne, company: $this->ownBooks)->assertStatus(404);
        self::assertStringNotContainsString($odoo->name, json_encode($this->told($this->ownBooks)));
    }

    #[Test]
    public function the_stock_out_of_the_mirror_says_its_own_delay_beside_the_books(): void
    {
        $odoo = OdooConnection::query()->findOrFail(Company::query()->withoutGlobalScopes()->findOrFail($this->books['ours']->id)->odoo_connection_id);
        $odoo->forceFill(['health_state' => 'healthy', 'last_error_code' => null, 'is_active' => true])->save();
        SyncCheckpoint::query()->where('odoo_connection_id', $odoo->id)->delete();
        $read = static function (?string $at, string $step) use ($odoo): void {
            SyncCheckpoint::query()->updateOrCreate(['odoo_connection_id' => $odoo->id, 'step_key' => $step], ['model' => 'stock.'.$step, 'last_success_at' => $at, 'cursor_write_date' => now(), 'backfill_complete' => true]);
        };
        $cells = fn (): array => collect(self::block($this->told(), 'connected')['rows'])->firstWhere('key', "odoo-{$odoo->id}-{$this->ours->id}")['cells'];

        foreach (['invoices', 'warehouses', 'locations', 'lots', 'shipments', 'stock_moves'] as $step) {
            $read(now()->toDateTimeString(), $step);
        }

        $read(null, 'quants');
        self::assertSame('The stock was not read whole yet', $cells()['missing']['text']);

        // An answer is kept for five minutes.
        $this->travel(6)->minutes();
        $read(now()->subDays(9)->toDateTimeString(), 'quants');
        self::assertSame('The stock is late', $cells()['missing']['text']);

        $this->travel(6)->minutes();
        $read(now()->toDateTimeString(), 'quants');
        self::assertStringNotContainsString('stock', (string) ($cells()['missing']['text'] ?? ''));
    }

    #[Test]
    public function with_nothing_connected_the_page_says_so_and_leads_to_the_first_step(): void
    {
        $told = $this->told($this->ownBooks);
        self::assertSame('unavailable', $told['state']);
        self::assertSame('Nothing is connected to '.$this->ownBooks->displayName('en').' yet.', $told['coverage'][0]['why']['text']);
        self::assertSame('/enterprise/integrations/catalogue?entity='.$this->ownBooks->id, self::block($told, 'ways')['leads'][0]['link']);
    }

    #[Test]
    public function each_step_of_connecting_says_what_is_done_what_that_proves_and_what_comes_next(): void
    {
        $told = $this->say('post', 'accounts', ['provider' => 'shape_shop', 'name' => 'Invented shop', 'settings' => []])->assertCreated()->json('data');
        $at = "accounts/{$told['id']}";
        self::assertSame(['described' => 'now', 'right' => 'later', 'looked' => 'later', 'whose' => 'later', 'tried' => 'later', 'chosen' => 'later', 'on' => 'later'], $this->steps($at));

        $this->say('patch', $at, ['settings' => ['shop' => 'my-shop'], 'lock_version' => $told['lock_version']])->assertOk();
        self::assertSame(['done', 'now'], array_values(array_slice($this->steps($at), 0, 2)));
        $this->say('put', "{$at}/secrets", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $this->lock($told['id'])])->assertOk();
        $told = $this->say('get', "{$at}/life")->json('data.steps');
        self::assertSame(['done', 'now'], [$told[1]['state'], $told[2]['state']]);
        self::assertStringContainsString('Whether it works is known once', $told[1]['says']['en']);
        self::assertSame([], $this->sent, 'Until here nobody asked the provider anything.');

        $found = $this->say('post', "{$at}/sources")->assertOk()->json('data.sources.0.id');
        self::assertSame(['looked' => 'done', 'whose' => 'now'], array_slice($this->steps($at), 2, 2));
        $this->say('put', "sources/{$found}/company", ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait'])->assertOk();
        self::assertSame(['whose' => 'done', 'tried' => 'now'], array_slice($this->steps($at), 3, 2));
        $this->say('post', "{$at}/test")->assertOk();
        self::assertSame(['tried' => 'done', 'chosen' => 'now', 'on' => 'later'], array_slice($this->steps($at), 4));
        $this->say('put', "sources/{$found}/streams/orders", ['is_on' => true])->assertOk();
        self::assertSame(['chosen' => 'done', 'on' => 'now'], array_slice($this->steps($at), 5));
        $this->say('post', "{$at}/activate", ['lock_version' => $this->lock((int) substr($at, 9))])->assertOk();
        self::assertSame(['done'], array_values(array_unique($this->steps($at))));
    }

    #[Test]
    public function a_server_somebody_named_waits_for_a_second_person_and_the_way_goes_on_beside_it(): void
    {
        $manifest = $this->shape('shape_prices');
        $told = $this->say('post', 'accounts', ['provider' => 'shape_prices', 'name' => 'Own prices', 'settings' => array_map(static fn (array $one): string => (string) ($one['example'] ?? $one['one_of'][0]), $manifest->settings)])->assertCreated()->json('data');
        $host = ConnectHost::query()->withoutLegalEntityScope()->sole();
        self::assertSame(['server' => 'waits', 'right' => 'now'], array_slice($this->steps("accounts/{$told['id']}"), 1, 2));
        $host->update(['state' => ConnectHost::APPROVED, 'decided_by' => $this->insider->id, 'decided_at' => now()]);
        self::assertSame('done', $this->steps("accounts/{$told['id']}")['server']);
    }

    #[Test]
    public function what_a_page_of_an_account_asks_beside_comes_in_words_and_of_that_account_alone(): void
    {
        [$one, $source] = $this->shopThatIsRead();
        $other = $this->accountOf($this->ours, 'shape_shop');
        $foreign = $this->giveSource($this->accountOf($this->theirs, 'shape_shop'), $this->theirs);
        ConnectRefused::query()->create(['legal_entity_id' => $this->ours->id, 'connect_account_id' => $one->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'key' => '7', 'why' => 'field_missing', 'field' => 'total', 'first_at' => now(), 'last_at' => now()]);

        $row = $this->say('get', "refused-rows?account={$one->id}")->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        self::assertSame(['en' => 'Total', 'ar' => __('enterprise_facts.fields.total', [], 'ar')], $row['field_label']);
        $this->say('get', "refused-rows?account={$other->id}")->assertOk()->assertJsonPath('meta.total', 0);

        $page = $this->say('post', "accounts/{$one->id}/test")->assertOk()->json('page');
        self::assertSame(['Orders of a store', 'Number'], [$page['dataset_label']['text'], $page['rows'][0]['fields'][0]['label']['text']]);

        $this->say('get', "sources/{$source->id}")->assertOk()->assertJsonPath('data.account.id', $one->id);
        $this->say('get', "sources/{$foreign->id}")->assertNotFound();
        // Of an account another company holds the source is told, and whose account it is not.
        [$held, $given] = $this->shopThatIsRead($this->ownBooks, $this->ours);
        $this->say('get', "sources/{$given->id}")->assertOk()->assertJsonPath('data.account', null);
        $this->say('get', "accounts/{$held->id}")->assertNotFound();
    }

    #[Test]
    public function who_holds_which_right_names_the_people_of_this_company_and_nobody_else(): void
    {
        $connects = $this->onlyConnects();
        $told = $this->say('get', 'holders')->assertOk()->json('data');
        $right = collect($told['rights'])->keyBy('key');
        self::assertContains($this->owner->name, array_column($told['owners'], 'name'));
        self::assertContains((int) $connects->id, array_column($right[P::ENTERPRISE_CONNECT]['people'], 'id'));
        self::assertNotContains((int) $this->stranger->id, array_column($right[P::ENTERPRISE_CONNECT]['people'], 'id'), 'Whoever does not reach the company is not named.');
        self::assertCount(26, $right);

        $this->say('get', 'holders', as: $connects)->assertForbidden();
        $this->say('get', 'holders', as: $this->stranger)->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function told(?LegalEntity $company = null, ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->owner)->getJson('/api/v1/enterprise/views/'.ConnectedView::KEY.'?companies='.($company ?? $this->ours)->id)->assertOk()->json('data');
    }

    /** @return array<string, string> */
    private function steps(string $at): array
    {
        return array_column($this->say('get', "{$at}/life")->assertOk()->json('data.steps'), 'state', 'key');
    }

    private function lock(int $account): int
    {
        return (int) ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($account)->lock_version;
    }

    /** @param  array<string, mixed>  $told */
    private static function block(array $told, string $key): array
    {
        return collect($told['blocks'])->firstWhere('key', $key);
    }

    /** @param  array<string, mixed>  $told */
    private function row(array $told, string $block, ConnectAccount $account, ?LegalEntity $company = null): ?array
    {
        return collect(self::block($told, $block)['rows'] ?? [])->firstWhere('key', "account-{$account->id}-".($company ?? $this->ours)->id);
    }

    /** @param  array<string, mixed>  $told */
    private function cell(array $told, string $block, ConnectAccount $account, string $column, ?LegalEntity $company = null): mixed
    {
        return $this->row($told, $block, $account, $company)['cells'][$column] ?? null;
    }

    /** @param  array<string, mixed>  $told */
    private static function tile(array $told, string $key): int
    {
        return (int) collect(self::block($told, 'at_a_glance')['tiles'])->firstWhere('key', $key)['value']['value'];
    }
}
