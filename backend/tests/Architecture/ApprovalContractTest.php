<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The approval primitive's own invariants, held where a feature test would not reach them.
 *
 * Three kinds of drift are possible here and none of them shows up as a failing feature:
 *
 * 1. An operation declared with a permission key that does not exist. Nothing refuses it at boot;
 *    `ApprovalGate::mayDecide()` simply returns false for everyone, and the operation quietly
 *    becomes undecidable. A test that only approves things would never notice.
 * 2. A status or scope kind added to the model and not to the database's CHECK constraint, or the
 *    other way round. The first makes an insert fail at runtime; the second lets a status exist
 *    that no code handles.
 * 3. A status written straight onto a row by something other than the gate, which is how a one-way
 *    transition stops being one way.
 */
final class ApprovalContractTest extends TestCase
{
    // It reads what the database allows, so the database has to be there however the test is run.
    use RefreshDatabase;

    #[Test]
    public function every_operation_names_a_permission_that_exists(): void
    {
        $catalogue = array_keys(Permissions::catalogue());

        foreach (ApprovalOperation::catalogue() as $operation => $declared) {
            $this->assertContains(
                $declared['permission'],
                $catalogue,
                "The approval operation {$operation} names the permission {$declared['permission']}, "
                .'which is not in the catalogue. Nothing refuses that at boot: `mayDecide` would '
                .'return false for everybody and the operation would be quietly undecidable.',
            );
        }
    }

    #[Test]
    public function every_operation_fits_the_column_that_stores_it(): void
    {
        foreach (ApprovalOperation::keys() as $operation) {
            $this->assertLessThanOrEqual(
                96,
                strlen($operation),
                "The approval operation {$operation} is longer than approvals.operation holds.",
            );

            $this->assertMatchesRegularExpression(
                '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/',
                $operation,
                "The approval operation {$operation} is not a dotted lowercase key.",
            );
        }
    }

    /**
     * An operation nobody named reaches the decider as `legal.rule.merge`.
     *
     * Read as one list and not by path, which is also how the approvals screen has to read it: the
     * keys have dots in them and the translator takes every dot for a level down, so asking for one
     * by its path answers with the path.
     */
    #[Test]
    public function every_operation_is_named_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $labels = trans('legal.approval_operation', [], $locale);

            $this->assertIsArray($labels, "lang/{$locale}/legal.php holds no list of approval operations.");

            $this->assertSame(
                [],
                array_values(array_diff(ApprovalOperation::keys(), array_keys(array_filter($labels)))),
                "These operations have no name in lang/{$locale}/legal.php, so a decider is shown the key.",
            );

            $this->assertSame(
                [],
                array_values(array_diff(array_keys($labels), ApprovalOperation::keys())),
                "lang/{$locale}/legal.php names operations that do not exist.",
            );
        }
    }

    #[Test]
    public function the_statuses_the_model_knows_are_the_statuses_the_database_allows(): void
    {
        $constraint = $this->checkConstraint('approvals_status_known');

        foreach (Approval::STATUSES as $status) {
            $this->assertStringContainsString(
                "'{$status}'",
                $constraint,
                "Approval::STATUSES holds {$status}, which approvals_status_known does not allow.",
            );
        }

        // And nothing the database allows is missing from the model: count the quoted literals.
        preg_match_all("/'([a-z_]+)'/", $constraint, $found);
        $this->assertSame(
            [],
            array_values(array_diff(array_unique($found[1]), Approval::STATUSES)),
            'approvals_status_known allows a status Approval::STATUSES does not name.',
        );
    }

    #[Test]
    public function the_scope_kinds_the_model_knows_are_the_scope_kinds_the_database_allows(): void
    {
        $constraint = $this->checkConstraint('approvals_scope_kind_known');

        foreach (Approval::SCOPE_KINDS as $kind) {
            $this->assertStringContainsString("'{$kind}'", $constraint);
        }

        preg_match_all("/'([a-z_]+)'/", $constraint, $found);
        $this->assertSame(
            [],
            array_values(array_diff(array_unique($found[1]), Approval::SCOPE_KINDS)),
            'approvals_scope_kind_known allows a scope kind Approval::SCOPE_KINDS does not name.',
        );
    }

    #[Test]
    public function the_event_actions_the_model_knows_are_the_actions_the_database_allows(): void
    {
        $constraint = $this->checkConstraint('approval_events_action_known');

        foreach (ApprovalEvent::ACTIONS as $action) {
            $this->assertStringContainsString("'{$action}'", $constraint);
        }

        preg_match_all("/'([a-z_]+)'/", $constraint, $found);
        $this->assertSame(
            [],
            array_values(array_diff(array_unique($found[1]), ApprovalEvent::ACTIONS)),
            'approval_events_action_known allows an action ApprovalEvent::ACTIONS does not name.',
        );
    }

    #[Test]
    public function only_the_gate_decides_a_status(): void
    {
        $offenders = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();

            if (str_contains($path, 'Domain/Approvals/')) {
                continue;
            }

            $source = (string) file_get_contents($path);

            if (! str_contains($source, 'Approval::')) {
                continue;
            }

            // A write that sets a status, anywhere but the gate. `Approval::APPROVED` read in a
            // comparison is fine; `'status' => Approval::APPROVED` in an array being saved is not.
            if (preg_match("/'status'\s*=>\s*(Approval::|'(pending|approved|rejected|withdrawn|superseded)')/", $source) === 1) {
                $offenders[] = str_replace(app_path().'/', '', $path);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'These set an approval status outside Domain/Approvals: '.implode(', ', $offenders)
            ."\nThe statuses are one-way, and they are one-way only because ApprovalGate is the "
            .'single writer. Add a method there instead.',
        );
    }

    /**
     * The gate compares what an approval was given for with what it is about to be spent on.
     *
     * That holds nothing where the caller reads the operation off the approval it was handed, because
     * then the two are the same by themselves. So each of them has to say what it is about to do.
     */
    #[Test]
    public function whoever_spends_an_approval_says_on_what(): void
    {
        $itself = '/^(ApprovalOperation::[A-Z_]+|\$this->operation\(\)|self::(CONCLUDED\[|approvalNeeded\()|\(string\) AutonomyCatalogue::approvalFor\()/';
        $calls = $offenders = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all('/(?:gate|approvals)\s*->consume\(\s*(?:\/\/[^\n]*\s*)*([^\n]+)/i', (string) file_get_contents($file->getPathname()), $found);

            foreach ($found[1] as $argument) {
                $calls[] = $argument;

                if (preg_match($itself, $argument) !== 1) {
                    $offenders[] = str_replace(app_path().'/', '', $file->getPathname()).': '.$argument;
                }
            }
        }

        $this->assertGreaterThan(35, count($calls), 'approvals are spent another way now, and this reads none of it');
        $this->assertSame([], $offenders, 'These do not say what the approval is spent on.');
    }

    /**
     * Whoever is told that an approval was given for something else is shown both fingerprints, and the gate
     * is where the two are remembered. An act that compares them on its own says the same and shows neither.
     */
    #[Test]
    public function only_the_gate_says_that_an_approval_was_given_for_something_else(): void
    {
        $said = $offenders = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $name = str_replace(app_path().'/', '', $file->getPathname());
            $code = (string) file_get_contents($file->getPathname());

            // Given as a reason, and not asked about or put into words.
            if (preg_match("/(?:\\[\\] = |, |=> \\[null, \\[)'digest_mismatch'(?:;|\\])(?! =>)/", $code) !== 1 || $name === 'Domain/Approvals/ApprovalGate.php') {
                continue;
            }

            $said[] = $name;

            if (! str_contains($code, '->covers(')) {
                $offenders[] = $name;
            }
        }

        $this->assertNotSame([], $said, 'the reason is given another way now, and this reads none of it');
        $this->assertSame([], $offenders, 'These compare the two themselves, so nobody is shown them.');
    }

    #[Test]
    public function the_gate_is_resolvable_with_both_scopes(): void
    {
        $this->assertInstanceOf(ApprovalGate::class, app(ApprovalGate::class));
    }

    #[Test]
    public function the_payload_digest_column_holds_exactly_a_sha256(): void
    {
        $this->assertTrue(Schema::hasColumn('approvals', 'payload_digest'));

        $type = DB::selectOne(<<<'SQL'
            SELECT data_type, character_maximum_length
            FROM information_schema.columns
            WHERE table_name = 'approvals' AND column_name = 'payload_digest'
        SQL);

        $this->assertSame('character', $type?->data_type);
        $this->assertSame(64, (int) ($type?->character_maximum_length ?? 0));
    }

    /**
     * Some approvals are answered on the page of their record and in the list of all of them.
     *
     * Where the page asks for more than the permission of the approval itself, the list has to ask for
     * it as well, or it is a cheaper way to read what is asked and to agree to it.
     */
    #[Test]
    public function an_approval_costs_in_the_list_what_it_costs_on_its_own_page(): void
    {
        // The page of a room hands the papers out besides, and running a room is what that permission is for.
        $doesMore = [ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => [Permissions::LEGAL_MANAGE_ADVISORS]];
        $pages = 0;

        foreach (Route::getRoutes() as $route) {
            [$operation, $asked] = self::grantedOn($route);

            if ($operation === null) {
                continue;
            }

            $pages++;
            $own = ApprovalOperation::permissionFor($operation);
            $also = ApprovalOperation::alsoCosts($operation);
            $said = [Permissions::LEGAL_VIEW, ...($own === null ? [] : self::heldWith($own)), ...$also, ...($doesMore[$operation] ?? [])];

            $this->assertSame([], array_values(array_filter($asked, static fn (string $any): bool => array_intersect(explode('|', $any), $said) === [])),
                "{$route->getName()} asks for these and the list of approvals does not. Say so in ApprovalOperation::alsoCosts()");
            $this->assertSame([], array_values(array_diff($also, $asked)), "{$route->getName()} is cheaper than the list of approvals");
        }

        $this->assertGreaterThan(10, $pages);
    }

    /** @return array{0: ?string, 1: list<string>} the approval this address gives, and each permission it asks for at the door */
    private static function grantedOn(RoutingRoute $route): array
    {
        $said = ['guardrail:approval.grant,' => [], 'permission:' => []];

        foreach ($route->gatherMiddleware() as $entry) {
            foreach (array_keys($said) as $kind) {
                if (is_string($entry) && str_starts_with($entry, $kind)) {
                    $said[$kind][] = substr($entry, strlen($kind));
                }
            }
        }

        return [$said['guardrail:approval.grant,'][0] ?? null, $said['permission:']];
    }

    /** @return list<string> a permission and those nobody can use it without */
    private static function heldWith(string $permission): array
    {
        $parents = Permissions::parentsOf($permission);

        return [$permission, ...(count($parents) === 1 ? self::heldWith($parents[0]) : [])];
    }

    private function checkConstraint(string $name): string
    {
        $row = DB::selectOne(
            'SELECT pg_get_constraintdef(oid) AS definition FROM pg_constraint WHERE conname = ?',
            [$name],
        );

        $this->assertNotNull($row, "The CHECK constraint {$name} is not on the database.");

        return (string) ($row->definition ?? '');
    }
}
