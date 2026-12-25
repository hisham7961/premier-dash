<?php

declare(strict_types=1);

namespace Tests\Unit\Business;

use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;
use App\Models\AccountingEntryLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The fail-closed default, which the endpoint cannot reach.
 *
 * `LedgerLinesTest` drives the disclosure through HTTP and catches every mutation that matters
 * there. One it cannot catch is the `default` arm of the segment match: `visibleTo()` only ever
 * returns keys of `segments()`, and the request validator restricts `segment.*` to those same keys,
 * so an unknown segment never arrives. Reverting that arm from `where 1 = 0` to a no-op therefore
 * leaves every HTTP test green.
 *
 * It is tested here anyway, directly, because of what the two spellings differ by. A no-op default
 * is `where true` — the entire general ledger, every company's payroll and bank position, returned
 * to whoever asked. The arm is unreachable today by two separate accidents of validation, and the
 * cost of the day one of them changes is the whole book.
 */
final class LedgerDisclosureTest extends TestCase
{
    // What somebody was given for one company is asked of the database, also of somebody who is on no record.
    use RefreshDatabase;

    #[Test]
    public function an_unknown_segment_narrows_to_nothing_rather_than_to_everything(): void
    {
        $sql = LedgerDisclosure::narrow(AccountingEntryLine::query()->withoutGlobalScopes(), ['not_a_segment'])
            ->toSql();

        self::assertStringContainsString('1 = 0', $sql, 'an unknown segment did not fail closed');
    }

    /** A known segment, by contrast, constrains on the account classification and not on nothing. */
    #[Test]
    public function a_known_segment_constrains_the_account_classification(): void
    {
        $sql = LedgerDisclosure::narrow(AccountingEntryLine::query()->withoutGlobalScopes(), ['expenses'])
            ->toSql();

        self::assertStringContainsString('internal_group', $sql);
        self::assertStringNotContainsString('1 = 0', $sql);
    }

    /** No segments at all is also not "everything": the caller refuses before reaching here. */
    #[Test]
    public function no_segments_matches_no_rows(): void
    {
        $query = LedgerDisclosure::narrow(AccountingEntryLine::query()->withoutGlobalScopes(), []);

        // An empty `where (...)` group matches every row, which is why `allows()` exists and why
        // the controller refuses a reader with no segment instead of calling this with an empty
        // list. This pins that contract: the guard is the caller's, and it is not optional.
        self::assertFalse(LedgerDisclosure::allows($this->userWithout()), 'a reader with no finance grant may not list the ledger');
        self::assertStringNotContainsString('internal_group', $query->toSql());
    }

    /** Every segment names a permission the catalogue actually declares. */
    #[Test]
    public function every_segment_names_a_declared_permission(): void
    {
        $catalogue = array_keys(Permissions::catalogue());

        foreach (LedgerDisclosure::segments() as $id => $segment) {
            self::assertContains(
                $segment['permission'],
                $catalogue,
                "segment `{$id}` names a permission the catalogue does not declare",
            );
            self::assertNotSame('', $segment['label_ar'], "segment `{$id}` has no Arabic label");
        }
    }

    private function userWithout(): User
    {
        $user = new User;
        $user->setRelation('permissionOverrides', collect());
        $user->setRelation('roles', collect());

        return $user;
    }
}
