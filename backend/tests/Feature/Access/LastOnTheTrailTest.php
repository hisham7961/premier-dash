<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\LastOnTheTrail;
use App\Domain\Legal\Guardrails\GuardrailAudit;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LastOnTheTrailTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_is_the_last_entry_of_each_company_that_may_have_changed_a_record(): void
    {
        [$busy, $other, $silent] = array_map(static fn (string $name): int => (int) LegalEntity::query()->withoutGlobalScopes()->create(['name' => $name, 'country_code' => 'KW', 'status' => 'active'])->id, ['Busy', 'Other', 'Silent']);
        $did = static fn (string $act, ?int $company): int => (int) AuditLog::query()->create(['action' => $act, 'legal_entity_id' => $company, 'created_at' => now()])->id;

        $last = $did('legal.fixture', $busy);
        $did('workforce.order.given', $busy);
        array_map(static fn (string $act): int => $did($act, $busy), LastOnTheTrail::LEAVE_EVERY_RECORD_AS_IT_WAS);
        // Only its own part of the trail is passed over, not every word that begins like it.
        $theirs = $did('workforces.fixture', $other);
        $did('legal.fixture', null);

        self::assertSame([$busy => $last, $other => $theirs, $silent => 0], LastOnTheTrail::of([$busy, $other, $silent]));
        self::assertSame([$silent => 0], LastOnTheTrail::of([$silent]));
        self::assertSame([], LastOnTheTrail::of([]));

        // What was held or blocked waits for somebody, and what a safeguard only advised does not.
        self::assertContains(GuardrailAudit::EVALUATED, LastOnTheTrail::LEAVE_EVERY_RECORD_AS_IT_WAS);
        self::assertSame([], array_intersect([GuardrailAudit::HELD, GuardrailAudit::BLOCKED], LastOnTheTrail::LEAVE_EVERY_RECORD_AS_IT_WAS));
    }

    /** A busy office writes thousands of entries a day, and looking for what lies before them must not read them. */
    #[Test]
    public function it_is_looked_up_and_never_searched_for(): void
    {
        DB::statement('SET LOCAL enable_seqscan = off');
        DB::enableQueryLog();
        LastOnTheTrail::of([1, 2]);
        $asked = DB::getQueryLog()[0];
        $plan = implode("\n", array_column(DB::select('EXPLAIN '.$asked['query'], $asked['bindings']), 'QUERY PLAN'));

        self::assertStringContainsString('audit_logs_beside_the_office_index', $plan, $plan);
        self::assertStringNotContainsString('Filter: ', $plan, $plan);
    }
}
