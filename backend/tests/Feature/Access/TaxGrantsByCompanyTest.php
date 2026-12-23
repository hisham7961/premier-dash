<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * The permissions of tax given to somebody for one of the two companies they work for.
 *
 * They reach both companies and hold every permission that opened tax before. What was given for the
 * first opens the first, on every door, and shows, writes, approves and tells nothing of the second.
 */
final class TaxGrantsByCompanyTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const GIVEN = 'FIRST-VAT-100';

    private const NOT_GIVEN = 'SECOND-VAT-200';

    private Company $first;

    private Company $second;

    private LegalEntity $firstEntity;

    private LegalEntity $secondEntity;

    private User $owner;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        $this->furnish();
    }

    /** Two companies of one business, each behind an entity with a registration for tax. */
    private function furnish(): void
    {
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->firstEntity = $this->legalEntity($this->first);
        $this->secondEntity = $this->legalEntity($this->second);

        foreach ([[$this->firstEntity, self::GIVEN], [$this->secondEntity, self::NOT_GIVEN]] as [$entity, $number]) {
            DB::table('legal_entity_registrations')->insert([
                'legal_entity_id' => $entity->id, 'kind' => 'vat', 'number' => $number, 'status' => 'active', 'provenance' => 'asserted',
                'effective_to' => '2027-06-30', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->owner = $this->userWith([], isOwner: true);
        $this->person = $this->userWith([
            P::DASHBOARD_VIEW, P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::REPORTS_VIEW, P::REPORTS_VIEW_COMBINED, P::REPORTS_EXPORT, P::AI_USE,
        ], [$this->first->id, $this->second->id]);
    }

    #[Test]
    public function what_was_given_for_one_company_shows_nothing_of_the_other(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_VIEW_EXPOSURE]);

        // The page of settings lists both, and says of the second that there is something it does not show.
        $settings = $this->ask('GET', 'tax/settings?companies=all')->assertOk();
        self::assertSame([$this->first->id], array_column($settings->json('data'), 'company_id'));
        self::assertSame([$this->second->id], array_column($settings->json('meta.withheld'), 'company_id'));

        self::assertStringContainsString(self::GIVEN, (string) $this->ask('GET', $this->entity($this->firstEntity, 'registrations'))->assertOk()->getContent());
        self::assertStringNotContainsString(self::NOT_GIVEN, (string) $this->ask('GET', $this->entity($this->secondEntity, 'registrations'))->assertOk()->getContent());
        $this->ask('GET', $this->entity($this->firstEntity, 'tax-provisions'))->assertOk();
        $this->ask('GET', $this->entity($this->secondEntity, 'tax-provisions'))->assertForbidden();

        // A total over both would show what the second came to.
        foreach (['reports/tax_summary?companies=' => 'a report', 'analytics/query?metrics[]=tax_paid&companies=' => 'a figure'] as $address => $what) {
            $this->ask('GET', $address.$this->first->id)->assertOk();

            foreach ([(string) $this->second->id, 'all'] as $companies) {
                self::assertContains($this->ask('GET', $address.$companies)->getStatusCode(), [403, 404], "{$what} over {$companies}");
            }
        }

        $register = (string) $this->ask('GET', 'reports/legal_licences?companies=all')->assertOk()->getContent();
        self::assertStringContainsString(self::GIVEN, $register);
        self::assertStringNotContainsString(self::NOT_GIVEN, $register);

        $found = $this->lookedUp('legal_standing');
        self::assertStringContainsString(self::GIVEN, $found);
        self::assertStringNotContainsString(self::NOT_GIVEN, $found);
    }

    /** One list asked about both would hold lines of the second beside those of the first. */
    #[Test]
    public function a_list_over_both_is_closed_to_whom_one_of_them_was_given(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_VIEW_EXPOSURE]);

        foreach (['legal/tax-registrations?entities=', 'legal/tax-settlements?from=2026-01-01&to=2026-12-31&entities='] as $list) {
            foreach (['all', $this->firstEntity->id.','.$this->secondEntity->id, $this->secondEntity->id] as $with) {
                $this->ask('GET', $list.$with)->assertForbidden();
            }

            $this->ask('GET', $list.$this->firstEntity->id)->assertOk();
        }
    }

    #[Test]
    public function who_may_change_one_company_changes_nothing_at_the_other(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_MANAGE_SETTINGS, P::TAX_MANAGE_REGISTRATIONS, P::TAX_PREPARE_CALCULATIONS]);
        $change = ['tax_enabled' => true, 'scheme' => 'other', 'reports_visible' => true, 'registration_state' => 'not_registered', 'filing_period' => 'quarter'];
        $country = Jurisdiction::query()->create(['code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example country', 'name_ar' => 'بلد تجريبي']);
        $registration = ['kind' => 'gst', 'jurisdiction_id' => $country->id, 'number' => 'NEW-1', 'status' => 'active'];

        $this->ask('PUT', 'tax/settings/'.$this->second->id, $change)->assertForbidden();
        $this->ask('POST', $this->entity($this->secondEntity, 'registrations'), $registration)->assertForbidden();
        $this->ask('POST', $this->entity($this->secondEntity, 'tax-provisions'))->assertForbidden();
        self::assertSame(0, Approval::query()->withoutGlobalScopes()->count());

        $this->ask('PUT', 'tax/settings/'.$this->first->id, $change)->assertAccepted();
        $this->ask('POST', $this->entity($this->firstEntity, 'registrations'), $registration)->assertAccepted();
        // It was let in, and is told what is missing.
        $this->ask('POST', $this->entity($this->firstEntity, 'tax-provisions'))->assertUnprocessable();
    }

    #[Test]
    public function who_may_approve_for_one_company_decides_nothing_about_the_other(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_APPROVE_SETTINGS]);
        $colleague = $this->userWith([P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::TAX_VIEW_REGISTRATIONS, P::TAX_MANAGE_SETTINGS, P::TAX_MANAGE_REGISTRATIONS], [$this->first->id, $this->second->id]);

        foreach ([$this->first, $this->second] as $company) {
            $this->callAs($colleague, 'PUT', '/api/v1/tax/settings/'.$company->id, [
                'tax_enabled' => true, 'scheme' => 'other', 'reports_visible' => true, 'registration_state' => 'not_registered', 'filing_period' => 'quarter',
            ])->assertAccepted();
        }

        $waiting = static fn (Company $of): Approval => Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::TAX_SETTINGS_CHANGE)->where('company_id', $of->id)->sole();
        $agree = fn (Company $to): int => $this->ask('POST', 'tax/changes/'.$waiting($to)->id.'/approval', ['seen_digest' => $waiting($to)->payload_digest])->getStatusCode();

        self::assertContains($agree($this->second), [403, 404]);
        self::assertSame(Approval::PENDING, $waiting($this->second)->status);
        self::assertSame(200, $agree($this->first));
        self::assertNotNull($waiting($this->first)->consumed_at);
    }

    #[Test]
    public function a_file_is_made_and_opened_for_the_company_it_was_given_for(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_VIEW_EXPOSURE, P::TAX_EXPORT]);
        $file = fn (string $companies): array => ['report' => 'tax_summary', 'format' => 'csv', 'range' => 'custom', 'start' => '2026-01-01', 'end' => '2026-03-31', 'companies' => $companies];
        $make = fn (string $companies): int => $this->ask('POST', 'exports?companies='.$companies, $file($companies))->getStatusCode();
        $open = fn (ReportExport $one): int => $this->ask('GET', 'exports/download/'.$one->download_token)->getStatusCode();

        foreach ([(string) $this->second->id, 'all'] as $companies) {
            self::assertSame(403, $make($companies), $companies);
        }

        self::assertSame(0, ReportExport::query()->count());
        self::assertSame(201, $make((string) $this->first->id));
        $given = ReportExport::query()->sole();
        self::assertSame(200, $open($given));

        // Given for the second too, and taken back. What was made in between goes with it.
        $this->give([P::TAX_VIEW_EXPOSURE, P::TAX_EXPORT], $this->second);
        self::assertSame(201, $make('all'));
        $both = ReportExport::query()->latest('id')->firstOrFail();
        self::assertSame(200, $open($both));

        foreach (UserCompanyPermission::query()->where('company_id', $this->second->id)->get() as $grant) {
            self::assertSame([], app(CompanyAuthorityDesk::class)->takeBack($this->owner, $grant, 'It was for a week')[1]);
        }

        self::assertSame(403, $open($both));
        self::assertSame(200, $open($given));
    }

    /** The number of a tax registration is left out of a register where it was not given for that company. */
    #[Test]
    public function a_register_over_both_takes_along_the_number_of_one(): void
    {
        $this->give([P::TAX_VIEW_REGISTRATIONS, P::TAX_EXPORT]);
        $this->give([P::TAX_VIEW_REGISTRATIONS], $this->second);
        $this->ask('POST', 'exports?companies=all', ['report' => 'legal_licences', 'format' => 'csv', 'companies' => 'all'])->assertSuccessful();
        $written = (string) ReportExport::query()->sole()->file()?->contents();

        self::assertStringContainsString(self::GIVEN, $written);
        self::assertStringNotContainsString(self::NOT_GIVEN, $written);
    }

    #[Test]
    public function an_answer_kept_and_a_notice_are_judged_by_the_company_they_are_about(): void
    {
        $this->give([P::TAX_VIEW_EXPOSURE]);
        $person = $this->person->fresh();
        $scope = ReadScope::for($person, $this->contextFor($person, [$this->first->id, $this->second->id]));

        self::assertTrue($scope->permits($this->answerAbout($this->first)));
        self::assertSame(ReadScope::PERMISSION, $scope->refusedFor($this->answerAbout($this->second)));
        self::assertSame(ReadScope::PERMISSION, $scope->refusedFor($this->answerAbout($this->first, $this->second)));

        foreach ([$this->firstEntity, $this->secondEntity] as $entity) {
            app(NotificationDispatcher::class)->dispatch(new Candidate(
                type: NotificationTypes::LEGAL_DEADLINE_APPROACHING, companyId: null, dedupeKey: 'tax_of:'.$entity->id, severity: 'warning',
                title: 'A payment of tax falls due', titleAr: 'يحل موعد سداد ضريبة', ageExempt: true, legalEntityId: (int) $entity->id, alsoRequires: [P::TAX_VIEW_EXPOSURE],
            ), new DetectionWindow(CarbonImmutable::now()->subDay(), CarbonImmutable::now()));
        }

        self::assertSame([$this->firstEntity->id], Notification::query()->where('user_id', $person->id)->pluck('legal_entity_id')->all());
    }

    // ------------------------------------------------------------------ helpers

    /** @param  list<string>  $permissions */
    private function give(array $permissions, ?Company $at = null): void
    {
        foreach ($permissions as $permission) {
            [, $problems] = app(CompanyAuthorityDesk::class)->give($this->owner, $this->person, $permission, [(int) ($at ?? $this->first)->id], 'They keep its tax', null, null);
            self::assertSame([], $problems, $permission);
        }
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $method, string $address, array $body = []): TestResponse
    {
        return $this->callAs($this->person->fresh(), $method, '/api/v1/'.$address, $body);
    }

    private function entity(LegalEntity $entity, string $what): string
    {
        return 'legal/entities/'.$entity->id.'/'.$what.'?companies=all';
    }

    private function lookedUp(string $tool): string
    {
        $person = $this->person->fresh();
        $this->app->forgetScopedInstances();
        $this->actingAs($person);
        $companies = app(CompanyContext::class)->resolve($person, [(int) $this->first->id, (int) $this->second->id]);
        app(LegalEntityContext::class)->resolve($person);

        return (string) json_encode(app(ToolRegistry::class)->invoke($tool, [], new ToolContext($person, $companies, 'en'))->payload(), JSON_UNESCAPED_UNICODE);
    }

    private function answerAbout(Company ...$companies): AiMessage
    {
        $about = [
            'company_ids' => array_map(static fn (Company $one): int => (int) $one->id, $companies),
            'connection_ids' => [(int) $this->first->odoo_connection_id],
        ];

        return AiMessage::query()->create($about + [
            'ai_conversation_id' => AiConversation::query()->create($about + ['user_id' => $this->person->id, 'locale' => 'en'])->id,
            'role' => AiMessage::ASSISTANT,
            'content' => 'Tax of 12.000 was charged on what was bought.',
            'state' => AiMessage::ANSWERED,
            'required_permissions' => [P::FINANCE_VIEW_TAX, P::TAX_VIEW_EXPOSURE],
            'created_at' => now()->subHour(),
        ]);
    }
}
