<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** A thing found at a provider belongs to the company a person named for it, and the database holds to it as well. */
final class WhoseASourceIsTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function a_reader_finds_the_accounts_and_sources_of_their_companies_and_of_no_other(): void
    {
        [$mine] = [$this->account($this->ours), $this->account($this->theirs)];
        $given = $this->source($mine, ['key' => '7', 'state' => ConnectSource::GIVEN, 'given_at' => now()]);
        $this->source(ConnectAccount::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->theirs->id)->sole(), ['key' => '7']);

        // The same number at the same provider in two companies, and nobody named: nothing.
        self::assertSame(0, ConnectAccount::query()->count() + ConnectSource::query()->count());

        $this->unattended($this->ours, static function () use ($mine, $given): void {
            self::assertSame([$mine->id], ConnectAccount::query()->pluck('id')->all());
            self::assertSame([$given->id], ConnectSource::query()->pluck('id')->all());
            self::assertSame([$given->id], $mine->sources->modelKeys());
        });
        self::assertSame([$mine->id], $this->readingAs($this->insider, static fn (): array => ConnectAccount::query()->pluck('id')->all()));
    }

    #[Test]
    public function an_account_of_one_company_can_hold_a_source_of_another_and_each_sees_its_own(): void
    {
        $held = $this->account($this->ours);
        $first = $this->source($held, ['key' => 'act_1', 'state' => ConnectSource::GIVEN, 'given_at' => now()]);
        $second = $this->source($held, ['key' => 'act_2', 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'legal_entity_id' => $this->ownBooks->id]);

        $seen = fn (LegalEntity $company): array => $this->unattended($company, static fn (): array => ConnectSource::query()->pluck('id')->all());
        self::assertSame([$first->id], $seen($this->ours));
        self::assertSame([$second->id], $seen($this->ownBooks));
        self::assertSame((int) $this->ownBooks->id, $second->asScope('invented')->company);
    }

    #[Test]
    public function a_source_nobody_gave_to_a_company_brings_nothing_in(): void
    {
        foreach ([[], ['state' => ConnectSource::ENDED, 'given_at' => now(), 'ended_at' => now(), 'ended_why' => 'given_back']] as $nth => $as) {
            $source = $this->source($this->account($this->ours), ['key' => (string) $nth, ...$as]);

            try {
                $source->asScope('invented');
                self::fail('a source of no company was given a scope');
            } catch (LogicException) {
                self::assertNotSame(ConnectSource::GIVEN, $source->state);
            }
        }
    }

    #[Test]
    public function the_database_takes_no_source_that_says_something_else_about_whose_it_is(): void
    {
        $account = $this->account($this->ours);
        $this->source($account, ['key' => 'act_1']);

        $refused = [
            'held by a company that does not hold the account' => ['key' => 'a', 'held_by' => $this->theirs->id, 'legal_entity_id' => $this->theirs->id],
            'of another company before anybody gave it there' => ['key' => 'b', 'legal_entity_id' => $this->ownBooks->id],
            'given without a day' => ['key' => 'c', 'state' => ConnectSource::GIVEN],
            'there twice at a time' => ['key' => 'act_1'],
            'of a kind nobody described' => ['key' => 'd', 'kind' => 'shopfront'],
            'in a currency that is none' => ['key' => 'e', 'currency' => 'kwd'],
        ];

        foreach ($refused as $why => $as) {
            try {
                DB::transaction(fn (): ConnectSource => $this->source($account, $as));
                self::fail($why);
            } catch (QueryException $said) {
                self::assertStringContainsString('connect_sources', $said->getMessage(), $why);
            }
        }

        // Ended, the same thing may begin again with another company, and what was read before stays with the first.
        ConnectSource::query()->withoutLegalEntityScope()->update(['state' => ConnectSource::ENDED, 'ended_at' => now()]);
        $again = $this->source($account, ['key' => 'act_1', 'state' => ConnectSource::GIVEN, 'given_at' => now(), 'legal_entity_id' => $this->ownBooks->id]);
        self::assertSame(2, ConnectSource::query()->withoutLegalEntityScope()->where('key', 'act_1')->count());
        self::assertSame((int) $this->ownBooks->id, (int) $again->legal_entity_id);
    }

    private function account(LegalEntity $company): ConnectAccount
    {
        return ConnectAccount::query()->create(['legal_entity_id' => $company->id, 'provider' => 'invented', 'name' => 'Invented shop']);
    }

    /** @param  array<string, mixed>  $as */
    private function source(ConnectAccount $account, array $as): ConnectSource
    {
        return ConnectSource::query()->create([
            'legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'held_by' => $account->legal_entity_id,
            'kind' => 'store', 'name' => 'Invented shop', 'currency' => 'KWD', ...$as,
        ]);
    }
}
