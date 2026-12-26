<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Persons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** For how long is chosen, and somebody forgotten, by whoever runs the center of that company, with a password. */
final class WhoChoosesHowLongTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    #[Test]
    public function whoever_runs_the_center_of_a_company_chooses_for_it_and_for_no_other(): void
    {
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER]);
        $of = fn (string $company): string => "/api/v1/enterprise/companies/{$this->{$company}->id}/keeping";
        $told = $this->callAs($this->insider, 'GET', $of('ours'))->assertOk()->json('data');
        self::assertSame(array_keys(Datasets::all()), array_column($told, 'dataset'));
        self::assertSame(['orders', 'Orders of a store', 'طلبات المتجر', null], [$told[0]['dataset'], $told[0]['name'], $told[0]['name_ar'], $told[0]['days']]);

        $this->callAs($this->insider, 'PUT', $of('ours').'/orders', ['days' => 400, 'why' => 'Agreed with the auditor'])->assertOk()
            ->assertJsonPath('data.days', 400)->assertJsonPath('data.whose', 'company')->assertJsonPath('data.chosen_by', $this->insider->name);
        self::assertNull($this->callAs($this->insider, 'GET', $of('ownBooks'))->assertOk()->json('data.0.days'));
        $this->callAs($this->insider, 'PUT', $of('ours').'/orders', ['days' => null, 'why' => 'Kept again'])->assertOk()->assertJsonPath('data.days', null);

        $this->callAs($this->insider, 'PUT', $of('ours').'/orders', ['days' => 5, 'why' => 'Soon'])->assertUnprocessable();
        $this->callAs($this->insider, 'PUT', $of('ours').'/orders', ['days' => 400])->assertUnprocessable();
        $this->callAs($this->insider, 'PUT', $of('ours').'/nothing', ['days' => 400, 'why' => 'Whatever'])->assertNotFound();
        $this->callAs($this->insider, 'PUT', $of('theirs').'/orders', ['days' => 400, 'why' => 'Not mine'])->assertNotFound();
        self::assertNotSame(200, $this->callAs($this->insider, 'PUT', $of('ours').'/orders', ['days' => 400, 'why' => 'Without a password'], freshPassword: false)->status());
        self::assertSame(2, DB::table('fabric_keep_rules')->where('legal_entity_id', $this->ours->id)->count());
    }

    #[Test]
    public function without_the_right_neither_is_answered(): void
    {
        $this->openTheEnterprise();
        $this->callAs($this->insider, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/keeping")->assertForbidden();
        $this->callAs($this->insider, 'POST', "/api/v1/enterprise/companies/{$this->ours->id}/forget", ['kind' => 'email', 'value' => self::SAME_CUSTOMER])->assertForbidden();
    }

    #[Test]
    public function one_who_is_forgotten_in_a_company_is_not_named_and_stays_a_customer_of_the_next(): void
    {
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER]);
        $digests = [];

        foreach ([$this->ours, $this->ownBooks] as $company) {
            $digests[] = $digest = app(Persons::class)->digest((int) $company->id, 'customer', self::SAME_CUSTOMER);
            $this->takeIn($this->sources($company)['store'], 'orders', [['key' => '1', 'seen_at' => '2026-03-02T10:00:00Z', 'placed_at' => '2026-03-02T09:00:00Z', 'state' => 'placed', 'currency' => 'KWD', 'total' => '5', 'customer' => $digest]]);
        }

        $answer = $this->callAs($this->insider, 'POST', "/api/v1/enterprise/companies/{$this->ours->id}/forget", ['kind' => 'email', 'value' => self::SAME_CUSTOMER])->assertOk();
        self::assertSame(['data' => ['rows' => 2]], $answer->json());
        self::assertNotContains($digests[0], DB::table('fabric_orders')->where('legal_entity_id', $this->ours->id)->pluck('customer')->all());
        self::assertSame([$digests[1]], DB::table('fabric_orders')->where('legal_entity_id', $this->ownBooks->id)->pluck('customer')->all());
        self::assertSame(0, DB::table('audit_logs')->whereRaw("(context::text like '%noor%' or changes::text like '%noor%')")->count());
    }

    #[Test]
    public function somebody_to_forget_has_to_be_named_by_something(): void
    {
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER]);

        foreach (['phone' => '--', 'email' => 'none', 'number' => '0', 'account' => 'n/a'] as $kind => $value) {
            $this->callAs($this->insider, 'POST', "/api/v1/enterprise/companies/{$this->ours->id}/forget", ['kind' => $kind, 'value' => $value])->assertUnprocessable()->assertJsonValidationErrors('value');
        }

        $this->callAs($this->insider, 'POST', "/api/v1/enterprise/companies/{$this->ours->id}/forget", ['kind' => 'number', 'value' => '7'])->assertOk();
    }
}
