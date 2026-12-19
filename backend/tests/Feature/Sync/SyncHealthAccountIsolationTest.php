<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Access\Permissions;
use App\Models\SyncCompletenessCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Synchronisation health is one account's, never the platform's.
 *
 * `connection_id` was always accepted by every `/admin/sync/*` endpoint and was always
 * resolved with a bare lookup, so a reader holding `admin.view_sync_health` could ask about
 * an Odoo account they hold no company in. Two things came back: that account's
 * synchronisation history, and — through the completeness table, which resolved names with
 * every global scope dropped — the NAMES of its companies. No figures and no documents, but
 * a list of who the owner trades as under another account, which is not this screen's to
 * give away.
 *
 * It was reachable through the API from the day the parameter existed. It became reachable
 * from the screen the day the account stopped being a hardcoded 1 and became a picker, which
 * is why it is closed here rather than left as it was found.
 *
 * The test throughout is the reader's GRANT and not their current analytics selection:
 * somebody who administers two accounts does not stop administering the second because they
 * narrowed the dashboard to a company in the first.
 */
final class SyncHealthAccountIsolationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_account_the_reader_holds_nothing_in_does_not_exist_to_them(): void
    {
        [, $alphaFirst, , $beta] = $this->seedTwoConnections();
        $this->seedPermissions();

        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$alphaFirst->id]);

        /*
         * 404 rather than 403 on purpose. A reader who may not administer an account should
         * not be able to learn from the status code that the account is there — the two
         * answers differ only for an account that exists, which is exactly the fact being
         * withheld.
         */
        foreach (['status', 'errors', 'completeness'] as $endpoint) {
            $this->actingAs($reader)
                ->getJson("/api/v1/admin/sync/{$endpoint}?connection_id={$beta->id}")
                ->assertNotFound();
        }
    }

    #[Test]
    public function the_account_the_reader_does_administer_still_answers(): void
    {
        [$alpha, $alphaFirst] = $this->seedTwoConnections();
        $this->seedPermissions();

        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$alphaFirst->id]);

        $this->actingAs($reader)
            ->getJson("/api/v1/admin/sync/status?connection_id={$alpha->id}")
            ->assertOk();
    }

    #[Test]
    public function narrowing_the_dashboard_does_not_narrow_what_the_reader_administers(): void
    {
        [$alpha, $alphaFirst, $alphaSecond] = $this->seedTwoConnections();
        $this->seedPermissions();

        // Granted both companies of the first account, but asking as though looking at one of
        // them. The grant is what decides, so the account still answers.
        $reader = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$alphaFirst->id, $alphaSecond->id],
        );

        $this->actingAs($reader)
            ->getJson("/api/v1/admin/sync/status?connection_id={$alpha->id}&companies[]={$alphaFirst->id}")
            ->assertOk();
    }

    #[Test]
    public function the_completeness_table_names_only_companies_the_reader_may_name(): void
    {
        [$alpha, $alphaFirst, $alphaSecond] = $this->seedTwoConnections();
        $this->seedPermissions();

        $batch = (string) Str::uuid();

        foreach ([$alphaFirst, $alphaSecond] as $company) {
            SyncCompletenessCheck::query()->create([
                'odoo_connection_id' => $alpha->id,
                'batch_id' => $batch,
                'step_key' => 'invoices',
                'model' => 'account.move',
                'company_id' => $company->id,
                'status' => 'ok',
                'source_count' => 10,
                'local_count' => 10,
                'checked_at' => now(),
            ]);
        }

        // Granted the first company of the account and not the second.
        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$alphaFirst->id]);

        $rows = $this->actingAs($reader)
            ->getJson("/api/v1/admin/sync/completeness?connection_id={$alpha->id}")
            ->assertOk()
            ->json('data');

        $names = collect($rows)->pluck('company_name', 'company_id');

        // The row stays, with its counts: the reader administers this account, and a row that
        // vanished would make the table read as though the account were smaller than it is.
        self::assertCount(2, $rows);
        self::assertSame($alphaFirst->name, $names[$alphaFirst->id]);
        self::assertNull($names[$alphaSecond->id], 'a company outside the grant keeps its row and loses its name');
    }
}
