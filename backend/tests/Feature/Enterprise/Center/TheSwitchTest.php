<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** On for the installation and then for one company at a time, by whoever may, and never working while a stop stands. */
final class TheSwitchTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    private EnterpriseSwitch $switch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise([P::ENTERPRISE_ADMINISTER]);
        $this->switch = app(EnterpriseSwitch::class);
    }

    #[Test]
    public function it_is_off_from_the_first_day_and_nothing_may_be_read(): void
    {
        AppSetting::query()->where('key', 'enterprise.center')->delete();
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->delete();

        self::assertFalse($this->switch->isOn());
        self::assertFalse($this->switch->isOnFor($this->ours));
        self::assertSame('off', app(SaysWhetherToRead::class)->whyNot((int) $this->ours->id));
        self::assertTrue($this->switch->isOffFor($this->owner));
        $told = $this->actingAs($this->owner)->getJson('/api/v1/enterprise/center')->assertOk();
        self::assertFalse($told->json('data.on'));
        self::assertSame([false], array_values(array_unique(array_column($told->json('data.companies'), 'on'))));
        self::assertSame('off', $this->pageOf($this->owner));
    }

    #[Test]
    public function first_the_installation_is_turned_on_and_then_a_company_and_each_leaves_its_line_on_the_trail(): void
    {
        $this->turnTheEnterprise(false);
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->delete();
        $company = "/api/v1/enterprise/companies/{$this->ours->id}/switch";

        $refused = $this->callAs($this->insider, 'PUT', $company, ['on' => true])->assertUnprocessable();
        self::assertStringContainsString('off for everybody', (string) $refused->getContent());
        $this->callAs($this->insider, 'PUT', '/api/v1/enterprise/center/switch', ['on' => true, 'reason' => 'We begin'])->assertOk()->assertJsonPath('data.on', true);
        self::assertFalse($this->switch->isOnFor($this->ours));
        $this->callAs($this->insider, 'PUT', $company, ['on' => true, 'reason' => 'First of all'])->assertOk();
        // Twice the same changes nothing.
        $this->callAs($this->insider, 'PUT', $company, ['on' => true, 'reason' => 'Again'])->assertOk();

        self::assertTrue($this->switch->worksFor($this->ours));
        self::assertFalse($this->switch->isOnFor($this->ownBooks));
        $this->callAs($this->insider, 'PUT', $company, ['on' => false, 'reason' => 'Enough'])->assertOk();

        $row = EnterpriseSwitchRow::query()->withoutLegalEntityScope()->sole();
        self::assertSame([false, (int) $this->insider->id, 'Enough'], [$row->is_on, (int) $row->turned_by, $row->turned_because]);
        self::assertSame(
            ['enterprise.center.turned_on', 'enterprise.company.turned_on', 'enterprise.company.turned_off'],
            AuditLog::query()->where('action', 'like', 'enterprise.%')->orderBy('id')->pluck('action')->all(),
        );
    }

    #[Test]
    public function a_company_that_was_never_turned_is_off_already_and_turning_it_off_leaves_nothing_behind(): void
    {
        $address = "/api/v1/enterprise/companies/{$this->twoBooks->id}/switch";
        $told = $this->callAs($this->insider, 'PUT', $address, ['on' => false, 'reason' => 'To be sure'])->assertOk()->json('data.companies');
        $its = array_column($told, null, 'id')[$this->twoBooks->id];

        self::assertSame([false, null, null, null], [$its['on'], $its['since'], $its['by'], $its['reason']]);
        self::assertFalse(EnterpriseSwitchRow::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->twoBooks->id)->exists());
        self::assertFalse(AuditLog::query()->where('action', 'enterprise.company.turned_off')->exists());
    }

    #[Test]
    public function while_it_is_off_the_page_of_the_switch_is_open_and_says_who_may_not_turn_it(): void
    {
        $this->turnTheEnterprise(false);
        $pages = $this->actingAs($this->owner)->getJson('/api/v1/auth/me')->json('user.pages');
        self::assertSame(['off', 'open'], [$pages['enterprise']['state'], $pages['enterprise.settings']['state']]);

        $reads = $this->userWith([P::ENTERPRISE_VIEW], [$this->books['ours']->id]);
        foreach (['open' => true, 'off' => false] as $state => $on) {
            $this->turnTheEnterprise($on);
            $pages = $this->actingAs($reads)->getJson('/api/v1/auth/me')->json('user.pages');
            self::assertSame([$state, 'partial'], [$pages['enterprise']['state'], $pages['enterprise.settings']['state']]);
            self::assertSame([['turn', []]], array_map(static fn (array $part): array => [$part['part'], $part['companies']], $pages['enterprise.settings']['parts']));
        }
    }

    #[Test]
    public function a_company_nobody_has_turned_yet_is_told_as_off_and_without_a_day(): void
    {
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ours->id)
            ->update(['is_on' => false, 'turned_at' => null, 'turned_by' => null, 'turned_because' => null]);

        $told = collect($this->actingAs($this->insider)->getJson('/api/v1/enterprise/center')->assertOk()->json('data.companies'))->firstWhere('id', $this->ours->id);
        self::assertSame([false, null, null, null], [$told['on'], $told['since'], $told['by'], $told['reason']]);
    }

    #[Test]
    public function who_turned_it_and_why_is_told_to_whoever_may_turn_it_and_to_nobody_else(): void
    {
        $this->turnTheEnterprise(false);
        EnterpriseSwitchRow::query()->withoutLegalEntityScope()->delete();
        $this->callAs($this->insider, 'PUT', '/api/v1/enterprise/center/switch', ['on' => true, 'reason' => 'We begin'])->assertOk();
        $this->callAs($this->insider, 'PUT', "/api/v1/enterprise/companies/{$this->ours->id}/switch", ['on' => true, 'reason' => 'First of all'])->assertOk();
        $told = fn (User $who): array => $this->callAs($who, 'GET', '/api/v1/enterprise/center')->assertOk()->json('data');
        $ours = fn (array $data): array => collect($data['companies'])->firstWhere('id', $this->ours->id);

        $turns = $told($this->insider);
        self::assertSame([$this->insider->name, 'We begin'], [$turns['by'], $turns['reason']]);
        self::assertSame([$this->insider->name, 'First of all'], [$ours($turns)['by'], $ours($turns)['reason']]);
        self::assertSame(['turn'], $ours($turns)['may']);

        // The one role of these people loses the right.
        $reads = $told($this->userWith([P::ENTERPRISE_VIEW], [$this->books['ours']->id]));
        self::assertSame([null, null, []], [$reads['by'], $reads['reason'], $reads['may']]);
        self::assertSame([true, null, null, null, []], [$ours($reads)['on'], $ours($reads)['since'], $ours($reads)['by'], $ours($reads)['reason'], $ours($reads)['may']]);
    }

    #[Test]
    public function nobody_turns_it_without_the_right_without_the_password_or_for_a_company_that_is_not_theirs_whole(): void
    {
        $may = $this->userWith([P::ENTERPRISE_VIEW], [$this->books['ours']->id]);
        $this->callAs($may, 'PUT', "/api/v1/enterprise/companies/{$this->ours->id}/switch", ['on' => false])->assertForbidden();
        $this->callAs($may, 'PUT', '/api/v1/enterprise/center/switch', ['on' => false])->assertForbidden();

        // Everybody of a test has one role, so whoever may is made afterwards.
        $may = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_ADMINISTER], [$this->books['ours']->id, $this->books['gulf']->id]);
        self::assertNotSame(200, $this->callAs($may, 'PUT', "/api/v1/enterprise/companies/{$this->ours->id}/switch", ['on' => false], freshPassword: false)->status());
        $this->callAs($may, 'PUT', "/api/v1/enterprise/companies/{$this->theirs->id}/switch", ['on' => false])->assertNotFound();
        $this->callAs($may, 'PUT', "/api/v1/enterprise/companies/{$this->twoBooks->id}/switch", ['on' => true])->assertForbidden();
        self::assertSame(['not_permitted'], $this->switch->turn($this->twoBooks, true, $may));
        self::assertSame(['not_permitted'], $this->switch->turn($this->theirs, false, $may));
        self::assertTrue($this->switch->isOnFor($this->ours) && $this->switch->isOnFor($this->theirs) && ! $this->switch->isOnFor($this->twoBooks));
    }

    #[Test]
    public function a_stop_of_everything_or_of_the_office_of_a_company_stops_what_is_read_for_it_and_hides_nothing(): void
    {
        $this->office($this->ours, WorkforceOffice::ON);
        self::assertNull($this->switch->whyNot((int) $this->ours->id));

        $this->office($this->ours, WorkforceOffice::PAUSED);
        self::assertNull($this->switch->whyNot((int) $this->ours->id), 'the employees rest, and the sources are read');

        $this->office($this->ours, WorkforceOffice::ON);
        $this->office($this->ours, WorkforceOffice::STOPPED);
        self::assertSame('stopped', $this->switch->whyNot((int) $this->ours->id));
        self::assertNull($this->switch->whyNot((int) $this->ownBooks->id));
        self::assertTrue($this->switch->isOnFor($this->ours));
        self::assertSame(['stopped', 'on'], $this->statesOf($this->ours, $this->ownBooks));

        $this->office($this->ours, WorkforceOffice::ON);
        self::assertTrue($this->switch->worksFor($this->ours));
        app(OfficeContext::class)->upkeep(fn () => app(HoldBook::class)->begins(null, WorkforceHold::EVERYTHING, null, 'Invented', $this->owner, WorkforceHold::STOP));
        self::assertSame(['stopped', 'stopped'], [$this->switch->whyNot((int) $this->ours->id), $this->switch->whyNot((int) $this->ownBooks->id)]);
        self::assertSame('off', $this->switch->whyNot((int) $this->twoBooks->id));
    }

    #[Test]
    public function the_step_back_takes_the_table_with_rows_in_it_and_the_step_forward_brings_it_empty(): void
    {
        $step = require database_path('migrations/2027_08_01_090000_the_connectivity_center_is_turned_on_for_each_company.php');
        self::assertSame(3, DB::table('enterprise_switches')->count());
        $step->down();
        $step->up();
        self::assertSame(0, DB::table('enterprise_switches')->count());
        self::assertFalse($this->switch->isOnFor($this->ours));
    }

    private function office(LegalEntity $company, string $state): void
    {
        AppSetting::set('workforce.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'workforce');
        $desk = app(OfficeDesk::class);
        self::assertSame([], $desk->put($desk->forCompany($company, $this->owner), $state, $this->owner, 'Invented'));
    }

    /** @return list<string> */
    private function statesOf(LegalEntity ...$companies): array
    {
        $told = array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/center')->assertOk()->json('data.companies'), 'state', 'id');

        return array_map(static fn (LegalEntity $one): string => $told[$one->id], $companies);
    }

    private function pageOf(User $reader): ?string
    {
        return $this->actingAs($reader)->getJson('/api/v1/auth/me')->assertOk()->json('user.pages')['enterprise']['state'] ?? null;
    }
}
