<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise;

use App\Domain\Access\Permissions as P;
use App\Models\EnterpriseSwitchRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CountsWhatIsAsked;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What the connectivity center costs whoever does not use it, counted in questions to the database. */
final class OffCostsNothingTest extends TestCase
{
    use CountsWhatIsAsked;
    use EnterpriseWorld;
    use RefreshDatabase;

    private const array ASKED = ['/api/v1/auth/me', '/api/v1/legal/inbox', '/api/v1/legal/tasks', '/api/v1/legal/approvals', '/api/v1/search?q=margin', '/api/v1/dashboard', '/api/v1/notifications'];

    private const array TABLES = ['enterprise_', 'connect_', 'fabric_'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise([P::DASHBOARD_VIEW, P::LEGAL_VIEW]);
        $this->sources($this->ours);
    }

    #[Test]
    public function turned_off_with_sources_in_it_no_page_asks_for_anything_of_it(): void
    {
        self::assertSame(['enterprise_switches'], $this->ofTheCenter('/api/v1/auth/me', ...self::TABLES), 'on, it is asked who may open what');
        $this->turnTheEnterprise(false);

        foreach (self::ASKED as $address) {
            self::assertSame([], $this->ofTheCenter($address, ...self::TABLES), $address);
        }
    }

    #[Test]
    public function on_a_page_that_is_not_of_it_asks_one_thing_however_many_companies_there_are(): void
    {
        $each = fn (): array => array_map(fn (string $address): int => count($this->statements($address)), self::ASKED);
        $few = $each();
        self::assertSame([], $this->ofTheCenter('/api/v1/dashboard', ...self::TABLES));

        foreach ([$this->twoBooks, $this->planned] as $company) {
            $this->turnTheEnterprise(true, $company);
            $this->sources($company);
        }

        self::assertSame(5, EnterpriseSwitchRow::query()->withoutLegalEntityScope()->where('is_on', true)->count());
        self::assertSame($few, $each());
    }
}
