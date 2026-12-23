<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuditLogger;
use App\Models\Company;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * An act on a legal person's record names the company it is filed under.
 *
 * `AuditLogger::log()` takes the actor fifth and the company sixth, and every `legal.*` caller
 * stopped at the fifth: a year of approvals, filings and downloads recorded against no company, so
 * a company's own trail showed none of them. The company is resolved in the logger now, and these
 * cases hold that from both ends: every entity-scoped model there is, and the shape of every call.
 */
final class LegalAuditCompanyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_entity_scoped_record_is_audited_under_its_entitys_company(): void
    {
        [$entity, $first] = $this->entityWithTwoVerifiedCompanies();
        $by = $this->actor();

        $models = self::entityScopedModels();

        self::assertGreaterThan(20, count($models), 'the scan found too few models to mean anything');

        foreach ($models as $class) {
            if ($class === LegalEntity::class) {
                continue; // Scoped by its own key rather than by a column; asked for by name below.
            }

            /** @var Model $record */
            $record = new $class;
            $record->forceFill(['id' => 7, 'legal_entity_id' => $entity->id]);

            $row = app(AuditLogger::class)->log('legal.test.act', $record, [], ['note' => 'x'], $by);

            self::assertSame((int) $first->id, (int) $row->company_id, $class.' was audited under no company');
            self::assertSame((int) $entity->id, (int) $row->context['legal_entity_id'], $class);
            self::assertSame((int) $by->id, (int) $row->user_id, 'and the person who did it is still named');
        }

        $onTheEntity = app(AuditLogger::class)->log('legal.test.act', $entity, [], [], $by);

        self::assertSame((int) $first->id, (int) $onTheEntity->company_id, 'the entity itself is the plainest case');
    }

    #[Test]
    public function the_records_own_company_wins_and_an_unverified_link_counts_for_nothing(): void
    {
        [$entity, $first, $second] = $this->entityWithTwoVerifiedCompanies();

        $row = app(AuditLogger::class)->log(
            'legal.test.act',
            null,
            [],
            ['legal_entity_id' => $entity->id],
            $this->actor(),
            (int) $second->id,
        );

        self::assertSame((int) $second->id, (int) $row->company_id, 'a company the caller names is not overridden');

        DB::table('legal_entity_companies')->where('legal_entity_id', $entity->id)
            ->update(['link_state' => 'proposed', 'verified_by' => null, 'verified_at' => null]);

        $proposed = app(AuditLogger::class)->log('legal.test.act', $entity, [], [], $this->actor());

        self::assertNull($proposed->company_id, 'a proposed link is somebody\'s guess, not a company');
        self::assertNotNull($first->id);
    }

    #[Test]
    public function an_act_on_public_legal_knowledge_belongs_to_no_company(): void
    {
        // The other direction. A rule, a source or a country pack is everybody's, and filing its
        // approval under whichever company came first would put it on one owner's trail.
        $this->entityWithTwoVerifiedCompanies();

        $row = app(AuditLogger::class)->log('legal.rule.created', null, [], ['key' => 'x'], $this->actor());

        self::assertNull($row->company_id);
        self::assertArrayNotHasKey('legal_entity_id', $row->context);
    }

    #[Test]
    public function no_caller_puts_a_company_where_the_actor_goes(): void
    {
        $offenders = [];
        $seen = 0;

        foreach (self::auditCalls() as $where => $call) {
            $seen++;

            foreach ($call['args'] as $position => $argument) {
                $isActor = $argument['name'] === 'actor' || ($argument['name'] === null && $position === 4);

                if ($isActor && preg_match('/company/i', $argument['code']) === 1) {
                    $offenders[] = $where.' passes `'.$argument['code'].'` as the actor';
                }
            }
        }

        self::assertGreaterThan(80, $seen, 'the scan found too few audit calls to mean anything');
        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    #[Test]
    public function an_entitys_act_with_no_subject_names_the_entity_in_its_context(): void
    {
        /*
         * The one shape the logger cannot repair. With no record and no entity there is nothing to
         * resolve a company from, so a `legal.*` call with a null subject either names the entity or
         * is about something that belongs to nobody, and the second kind is listed by name: the
         * reference material, and how this installation runs its legal centre.
         */
        $reference = ['legal.jurisdiction.removed', 'legal.jurisdiction.first_places_added', 'legal.authority.removed', 'legal.settings_changed'];
        $offenders = [];

        foreach (self::auditCalls() as $where => $call) {
            $action = trim($call['args'][0]['code'] ?? '', "'\"");

            if (! str_starts_with($action, 'legal.') || in_array($action, $reference, true)) {
                continue;
            }

            $subject = $call['args'][1]['code'] ?? 'null';
            $context = $call['args'][3]['code'] ?? '';

            if ($subject === 'null' && ! str_contains($context, 'legal_entity_id')) {
                $offenders[] = $where.' logs '.$action.' about nobody';
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    /** @return list<class-string<Model>> */
    private static function entityScopedModels(): array
    {
        $found = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (class_exists($class) && in_array(LegalEntityScoped::class, class_uses_recursive($class), true)) {
                $found[] = $class;
            }
        }

        return $found;
    }

    /**
     * Every call to an audit logger under `app/`, with its arguments printed.
     *
     * @return array<string, array{args: list<array{name: ?string, code: string}>}>
     */
    private static function auditCalls(): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $printer = new Standard;
        $finder = new NodeFinder;
        $calls = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path(), RecursiveDirectoryIterator::SKIP_DOTS),
        ) as $file) {
            $source = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';

            if (! str_contains($source, 'AuditLogger')) {
                continue;
            }

            /** @var MethodCall $call */
            foreach ($finder->findInstanceOf((array) $parser->parse($source), MethodCall::class) as $call) {
                if (! $call->name instanceof Identifier || $call->name->name !== 'log') {
                    continue;
                }

                if (! str_contains(mb_strtolower($printer->prettyPrintExpr($call->var)), 'audit')) {
                    continue;
                }

                $calls[str_replace(base_path().'/', '', $file->getPathname()).':'.$call->getStartLine()] = [
                    'args' => array_values(array_map(static fn (Arg $argument): array => [
                        'name' => $argument->name?->name,
                        'code' => $printer->prettyPrintExpr($argument->value),
                    ], array_filter($call->args, static fn ($a): bool => $a instanceof Arg))),
                ];
            }
        }

        return $calls;
    }

    /** @return array{0: LegalEntity, 1: Company, 2: Company} */
    private function entityWithTwoVerifiedCompanies(): array
    {
        [, $first, $second] = $this->seedCompanies();

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        $linker = $this->actor();

        foreach ([$second, $first] as $company) {
            DB::table('legal_entity_companies')->insert([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => 'verified',
                'verified_by' => $linker->id,
                'verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$entity, $first, $second];
    }

    private function actor(): User
    {
        $this->seedPermissions();

        return $this->userWith([]);
    }
}
