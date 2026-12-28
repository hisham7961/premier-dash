<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Center;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Connecting\Views\ConnectedView;
use App\Domain\Sync\MapperRegistry;
use App\Models\Company;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectImport;
use App\Models\ConnectRefused;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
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
    public function what_nobody_lets_us_read_is_never_called_well_however_well_it_was_read_before(): void
    {
        [$account, , $stream] = $this->shopThatIsRead($this->ours, $this->ownBooks);
        $this->readNow($stream);
        self::assertSame('Healthy', $this->cell($this->told($this->ownBooks), 'connected', $account, 'state', $this->ownBooks)['said']['text']);
        app(LegalEntityContext::class)->runOnly((int) $this->ownBooks->id, fn () => app(Stops::class)->stop($this->ownBooks, null, 'The shop is counted', null, $this->owner));
        $this->travel(9)->days();
        $told = $this->told($this->ownBooks);
        self::assertSame(['Not being read', '1 kind of data is not being read'], [$this->cell($told, 'connected', $account, 'state', $this->ownBooks)['said']['text'], $this->cell($told, 'connected', $account, 'missing', $this->ownBooks)['text']]);
        // It stopped this itself, so it is the one that lets it go on.
        self::assertSame('Decide that reading goes on.', $this->cell($told, 'to_do', $account, 'next', $this->ownBooks)['text']);
        self::assertSame([0, 1], [self::tile($told, 'well'), self::tile($told, 'silent')]);

        [$held, $source, $orders] = $this->shopThatIsRead();
        $this->readNow($orders);
        $source->update(['held_back_at' => now(), 'held_back_why' => ConnectSource::NOT_SEEN_AGAIN]);
        $this->travel(6)->minutes();
        self::assertSame('Look at what stands in the account again.', $this->cell($this->told(), 'to_do', $held, 'next')['text']);
        self::assertSame('halted', collect($this->say('get', 'accounts')->json('data'))->firstWhere('id', $held->id)['stands']['code']);
        $this->say('get', "accounts/{$held->id}/health")->assertJsonPath('data.state.code', 'halted')->assertJsonPath('data.why.code', 'source_held_back')->assertJsonPath('data.evidence.halted', 1);

        // Beside one that is read, it is a part that is missing.
        $beside = $this->giveSource($held, $this->ours, key: '9002');
        $this->readNow(ConnectStream::query()->withoutLegalEntityScope()->create([...$orders->only(['legal_entity_id', 'dataset', 'is_on', 'every_minutes', 'on_since', 'mark_at', 'next_at']), 'connect_source_id' => $beside->id])->refresh());
        $this->say('get', "accounts/{$held->id}/health")->assertJsonPath('data.state.code', 'degraded')->assertJsonPath('data.why.code', 'source_held_back')->assertJsonPath('data.evidence.well', 1);
    }

    #[Test]
    public function an_account_whose_sources_belong_to_other_companies_waits_for_nothing_here_and_counts_nothing_of_theirs(): void
    {
        [$account, , $stream] = $this->shopThatIsRead($this->ours, $this->ownBooks);
        $this->readNow($stream);
        $reader = $this->onlyConnects();
        $told = $this->told(as: $reader);
        self::assertSame('Not read for this company', $this->cell($told, 'connected', $account, 'state')['said']['text']);
        self::assertSame(0, self::tile($told, 'to_do'));
        $this->say('get', "accounts/{$account->id}/health", as: $reader)->assertJsonPath('data.state.code', 'unknown')->assertJsonPath('data.why.code', 'not_here')->assertJsonPath('data.next', null)->assertJsonPath('data.evidence.streams', 0);
        $chosen = fn (): array => collect($this->say('get', "accounts/{$account->id}/life", as: $reader)->json('data.steps'))->firstWhere('key', 'chosen');
        self::assertSame(['done', 'No source of it belongs to this company. What is read is chosen where each one belongs.'], [$chosen()['state'], $chosen()['says']['en']]);

        // Its right is still for this company to renew: the others read by it.
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->addDays(5)]);
        $this->travel(6)->minutes();
        self::assertSame('Give the right to read again.', $this->cell($this->told(), 'to_do', $account, 'next')['text']);

        // With one of its own there is something to choose here, and only that is counted.
        $own = $this->giveSource($account, $this->ours, key: '9002');
        self::assertSame('now', $chosen()['state']);
        ConnectStream::query()->withoutLegalEntityScope()->create([...$stream->only(['dataset', 'is_on', 'every_minutes', 'on_since', 'mark_at', 'next_at']), 'legal_entity_id' => $this->ours->id, 'connect_source_id' => $own->id]);
        self::assertSame(['done', '1 kind of data was chosen for this company. For its other sources that is done where they belong.'], [$chosen()['state'], $chosen()['says']['en']]);
    }

    #[Test]
    public function what_only_the_holder_of_an_account_can_put_right_is_asked_of_nobody_else_and_its_right_is_not_spoken_of(): void
    {
        [$account, $source, $stream] = $this->shopThatIsRead($this->ours, $this->ownBooks);
        $this->readNow($stream);
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->addDays(5)]);
        $this->travel(6)->minutes();
        $told = $this->told($this->ownBooks);
        self::assertSame(['Healthy', 0], [$this->cell($told, 'connected', $account, 'state', $this->ownBooks)['said']['text'], self::tile($told, 'to_do')]);
        self::assertStringNotContainsString('right to read', json_encode($told['blocks']));

        $stop = app(Stops::class)->stop($this->ours, $account, 'The shop is counted', null, $this->owner);
        $this->travel(6)->minutes();
        $told = $this->told($this->ownBooks);
        self::assertSame(['Not being read', '1 kind of data is not being read, only the company that holds the account can put this right', 0], [
            $this->cell($told, 'connected', $account, 'state', $this->ownBooks)['said']['text'], $this->cell($told, 'connected', $account, 'missing', $this->ownBooks)['text'], self::tile($told, 'to_do'),
        ]);
        self::assertSame('Decide that reading goes on.', $this->cell($this->told(), 'to_do', $account, 'next')['text']);

        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn () => $stop->update(['lifted_at' => now(), 'lifted_by' => $this->owner->id]));
        $this->again($account)->forceFill(['failing_since' => now(), 'failing_why' => 'authority_ended'])->save();
        $this->travel(6)->minutes();
        $told = $this->told($this->ownBooks);
        self::assertSame(['Failing', 0], [$this->cell($told, 'connected', $account, 'state', $this->ownBooks)['said']['text'], self::tile($told, 'to_do')]);
        self::assertStringNotContainsString('right to read', json_encode($told['blocks']));
        self::assertSame('Give the right to read again.', $this->cell($this->told(), 'to_do', $account, 'next')['text']);

        $this->again($account)->forceFill(['state' => ConnectAccount::NEEDS_AUTHORITY, 'failing_since' => null, 'failing_why' => null])->save();
        $this->say('get', "sources/{$source->id}/streams", company: $this->ownBooks)->assertOk()->assertJsonPath('why_not.code', 'its_holder_does_not_read')->assertJsonPath('data.0.coverage.why.code', 'its_holder_does_not_read');
    }

    #[Test]
    public function the_day_a_system_goes_back_to_is_told_by_the_clock_of_its_source(): void
    {
        [$account, $source, $stream] = $this->shopThatIsRead();
        // The first of December begins in Kuwait at nine in the evening before, in universal time, and in New York at five in the morning.
        foreach (['Asia/Kuwait' => '2026-11-30T21:00:00Z', 'America/New_York' => '2026-12-01T05:00:00Z'] as $zone => $begins) {
            $source->update(['zone' => $zone]);
            $stream->update(['from_day' => '2026-12-01', 'covers' => [[$begins, '2026-12-23T04:30:00Z']], 'whole_at' => now()]);
            $this->travel(6)->minutes();
            self::assertSame('1 December 2026', $this->cell($this->told(), 'connected', $account, 'since')['text'], $zone);
            $this->say('get', "sources/{$source->id}/streams")->assertJsonPath('data.0.coverage.first_day', '2026-12-01')->assertJsonPath('data.0.coverage.last_day', $zone === 'Asia/Kuwait' ? '2026-12-23' : '2026-12-22');
        }
    }

    #[Test]
    public function days_no_file_covers_are_said_to_be_missing_with_the_step_that_brings_them(): void
    {
        $account = $this->accountOf($this->ours, 'file', ['name' => 'Files', 'origin' => ConnectAccount::FILE]);
        $source = $this->giveSource($account, $this->ours, 'bank_account', 'b-1');
        $told = $this->told();
        self::assertSame(['Brought by file', 'Bring in the first file.'], [$this->cell($told, 'connected', $account, 'state')['said']['text'], $this->cell($told, 'to_do', $account, 'next')['text']]);

        $bring = function (?string $from, ?string $to, string $dataset = 'bank_movements') use ($source): void {
            ConnectImport::query()->withoutLegalEntityScope()->forceCreate([
                'legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'file_name' => 'x.csv', 'file_sha256' => hash('sha256', $dataset.$from), 'file_bytes' => 1, 'format' => 'csv', 'kind' => 'bank', 'dataset' => $dataset, 'state' => ConnectImport::TAKEN,
                'covers_from' => $from, 'covers_to' => $to, 'taken_at' => now(), 'taken_by' => $this->owner->id, 'brought_by' => $this->owner->id, 'looked_by' => $this->owner->id, 'looked_at' => now(),
            ]);
            $this->travel(6)->minutes();
        };
        $bring(null, null, 'products');
        self::assertNull($this->row($this->told(), 'to_do', $account), 'A table without days is there, and lacks none.');
        self::assertStringContainsString('read as they should be: 0 of 1', $this->today(), 'Its Odoo alone is asked. What somebody brings is in no count of what is read.');
        $bring('2026-09-01', '2026-09-30');
        $bring('2026-12-01', '2026-12-20');
        $told = $this->told();
        self::assertSame(['1 September 2026', '1 span of days', 'Bring in the file of the missing days.'], [$this->cell($told, 'connected', $account, 'since')['text'], $this->cell($told, 'connected', $account, 'missing')['text'], $this->cell($told, 'to_do', $account, 'next')['text']]);
        $bring('2026-10-01', '2026-11-30');
        $told = $this->told();
        self::assertNull($this->row($told, 'to_do', $account));
        self::assertNull($this->cell($told, 'connected', $account, 'missing'));
    }

    #[Test]
    public function books_in_odoo_that_are_late_or_no_longer_read_are_never_called_well(): void
    {
        $odoo = OdooConnection::query()->findOrFail(Company::query()->withoutGlobalScopes()->findOrFail($this->books['ours']->id)->odoo_connection_id);
        $odoo->forceFill(['health_state' => 'healthy', 'last_error_code' => null, 'is_active' => true])->save();
        $read = static function (string $step, ?CarbonImmutable $at, int $failures = 0) use ($odoo): void {
            SyncCheckpoint::query()->updateOrCreate(['odoo_connection_id' => $odoo->id, 'step_key' => $step], ['model' => 'x.'.$step, 'last_success_at' => $at, 'cursor_write_date' => $at, 'backfill_complete' => $at !== null, 'consecutive_failures' => $failures]);
        };
        $all = function (string $but, ?CarbonImmutable $at, int $failures = 0) use ($read): array {
            // An answer is kept for five minutes.
            $this->travel(6)->minutes();
            array_map(static fn (array $one) => $read($one['key'], CarbonImmutable::now()), MapperRegistry::steps());
            $read($but, $at, $failures);

            return $this->told();
        };
        $seen = function (array $told) use ($odoo): array {
            $its = collect(self::block($told, 'connected')['rows'])->firstWhere('key', "odoo-{$odoo->id}-{$this->ours->id}")['cells'];

            return [$its['state']['said']['text'], $its['missing']['text'] ?? null, self::tile($told, 'well'), self::tile($told, 'to_do')];
        };

        self::assertSame(['Healthy', 'Nothing', 1, 0], $seen($all('invoices', CarbonImmutable::now())));
        self::assertSame(['Reads with gaps', 'Late: Invoices and bills', 0, 1], $seen($all('invoices', CarbonImmutable::now()->subDays(9))));
        self::assertSame(['Failing', 'Late: Payments', 0, 1], $seen($all('payments', CarbonImmutable::now(), 3)));
        self::assertSame(['Not known yet', 'Not read whole yet: Journal entries', 0, 0], $seen($all('accounting_entries', null)));

        $all('invoices', CarbonImmutable::now());
        $this->callAs($this->owner, 'PATCH', "/api/v1/admin/odoo/{$odoo->id}", ['is_active' => false], true)->assertOk();
        $this->travel(30)->days();
        self::assertSame(['Not being read', null, 0, 1], $seen($this->told()));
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

    /** What the first page says of the systems there are. */
    private function today(): string
    {
        return (string) json_encode($this->actingAs($this->owner)->getJson('/api/v1/enterprise/views/tower.today?companies='.$this->ours->id)->assertOk()->json('data.blocks.*.sentences.*.said.text'));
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
