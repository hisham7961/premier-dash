<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * A figure in a close whose source is not there says so, and is never a nought.
 *
 * Each answer is walked whole instead of field by field: a figure added later is held to this too.
 */
final class ClosingFiguresTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private const PAGES = ['bank-and-cash', 'tax', 'tax-working-paper'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        // Money in the bank, so that a nought could only come from a source that is missing.
        $this->journalEntry($this->company, '2026-11-08', [['1010', '700', '0'], ['3000', '0', '700']], 'bank', 'CAPITAL');
        DB::table('journals')->updateOrInsert(
            ['odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 9001],
            ['company_id' => $this->company->id, 'code' => 'BNK1', 'name' => 'Bank', 'type' => 'bank', 'active' => true],
        );
    }

    /** @return iterable<string, array{string}> */
    public static function missing(): iterable
    {
        yield 'the period starts before the books were read' => [Unavailable::BEFORE_COVERAGE];
        yield 'the books were never read' => [Unavailable::NEVER_SYNCED];
        yield 'the reader may not see it' => [Unavailable::NOT_PERMITTED];
    }

    #[Test]
    #[DataProvider('missing')]
    public function a_figure_without_its_source_names_why_and_is_not_nought(string $because): void
    {
        [$company, $reader] = [$this->company, $this->owner];

        if ($because === Unavailable::BEFORE_COVERAGE) {
            $this->booksRead($company, '2026-12-09 22:00:00', heldFrom: '2026-11-10');
        }

        if ($because === Unavailable::NEVER_SYNCED) {
            // Linked to an entity whose rules are approved, and nothing of it was ever read.
            $company = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
            $this->anEntityOwning($company, 'Another business');
            $reader = $this->userWithEverything([(int) $company->id]);
            SyncCheckpoint::query()->delete();
        }

        $period = $this->openedPeriod($because === Unavailable::NEVER_SYNCED ? $reader : $this->owner, $company, 'month', '2026-11-30');

        if ($because === Unavailable::NOT_PERMITTED) {
            $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        }

        foreach (self::PAGES as $page) {
            $said = $this->figuresOn($period, $page, $reader);
            self::assertNotEmpty($said, $page);

            foreach ($said as $where => $figure) {
                self::assertSame('unavailable', $figure['state'], $where);
                // A difference is made from two others, and may say that they are not there.
                self::assertContains(
                    $figure['reason_code'] ?? $figure['reason'],
                    str_contains($where, '/difference/') ? [$because, Unavailable::NOTHING_TO_COMPARE] : [$because],
                    $where,
                );
                self::assertNull($figure['value'] ?? null, $where);
                self::assertNotSame('', trim((string) ($figure['detail'] ?? $figure['reason'])), $where);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) ($figure['detail_ar'] ?? $figure['reason_ar'] ?? ''), $where);
            }
        }
    }

    /** The control: with every source there, the same three pages do have figures. */
    #[Test]
    public function with_its_sources_the_same_pages_have_figures(): void
    {
        $period = $this->openedPeriod($this->owner, $this->company, 'month', '2026-11-30');

        foreach (self::PAGES as $page) {
            self::assertContains('ok', array_column($this->figuresOn($period, $page, $this->owner), 'state'), $page);
        }
    }

    /**
     * Whatever on this page is a figure or stands for a table of them, by where it is.
     *
     * @return array<string, array<string, mixed>>
     */
    private function figuresOn(int $period, string $page, User $reader): array
    {
        $found = [];
        $walk = static function (array $part, string $at) use (&$walk, &$found): void {
            if (isset($part['state']) && (array_key_exists('value', $part) || array_key_exists('reason_code', $part))) {
                $found[$at] = $part;
            }

            foreach ($part as $key => $inner) {
                if (is_array($inner)) {
                    $walk($inner, $at.'/'.$key);
                }
            }
        };
        $walk($this->callAs($reader, 'GET', '/api/v1/legal/closing/periods/'.$period.'/'.$page)->assertOk()->json('data'), $page);

        return $found;
    }
}
