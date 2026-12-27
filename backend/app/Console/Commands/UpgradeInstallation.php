<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CatalogueOnRecord;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Profile\ExistingCompanies;
use App\Domain\Odoo\OdooSetupGuide;
use App\Domain\Platform\UnsealedFiles;
use App\Domain\Platform\Upgrade\DatabaseNeeds;
use App\Domain\Platform\Upgrade\Finding;
use App\Domain\Platform\Upgrade\InstallationNeeds;
use App\Domain\Platform\Upgrade\JobsSetAside;
use App\Domain\Platform\Upgrade\ReleaseMigrations;
use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Domain\Reconciliation\InvoiceLineRefresh;
use App\Domain\Support\Redactor;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\OdooConnection;
use App\Providers\HealthServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Bring an installation, new or in use, to this release.
 *
 * Everything that could stop it half way is asked before anything is changed. It can be run again
 * at any time: what is done already is not done twice, and one that was cut off goes on from where
 * it stopped. Nobody has to answer it, so the containers run it by themselves.
 *
 * It takes no backup and cannot see whether there is one. `docs/UPGRADE.md` has the whole order.
 */
final class UpgradeInstallation extends Command
{
    public const DONE = 'platform_installation.upgraded';

    /** Something has to be put right first, and nothing was changed. */
    public const NOT_STARTED = 2;

    /** How long one run waits for another that is under way. */
    private const PATIENCE_SECONDS = 600;

    protected $signature = 'premier:upgrade {--dry-run : Say what would be done, and do none of it}';

    protected $description = 'Check what this release needs, then bring the database, the permissions and the workers to it';

    /** Duties called met on evidence nobody accepted, as they stood before they were worked out again. */
    private int $metUnaccepted = 0;

    public function handle(
        DatabaseNeeds $database,
        InstallationNeeds $installation,
        ReleaseMigrations $migrations,
        CatalogueOnRecord $catalogue,
        CapabilityStates $parts,
        AuditLogger $audit,
        WorkSetAside $work,
        JobsSetAside $jobs,
    ): int {
        if (($unreachable = HealthServiceProvider::probe()) !== []) {
            $this->error('Cannot be reached: '.implode('; ', $unreachable).'. Nothing was changed.');

            return self::NOT_STARTED;
        }

        $writes = ! $this->option('dry-run');

        if ($writes && ! $this->isAlone()) {
            $this->error('Another upgrade of this database is still running. Nothing was changed by this one.');

            return self::NOT_STARTED;
        }

        $stopped = $this->checked([...$database->findings(), ...$installation->findings()]);
        $pending = $migrations->pending();
        $this->told($migrations, $pending, $catalogue, $work);

        if ($stopped || ! $writes) {
            $this->left();
            $this->newLine();
            $stopped
                ? $this->error('Nothing was changed. Put right what is marked stop, and run it again.')
                : $this->info('Nothing was changed. Run it again without --dry-run to do this.');

            return $stopped ? self::NOT_STARTED : self::SUCCESS;
        }

        try {
            if ($pending !== []) {
                $this->call('migrate', ['--force' => true]);
            }

            // First, so that a permission that waits is found again and not made a second time.
            $returned = $work->bringBack();
            $jobs->bringBack();
            $brought = $catalogue->bring();
        } catch (Throwable $e) {
            $this->newLine();
            $this->error('It stopped: '.class_basename($e).': '.Redactor::string($e->getMessage()));
            $this->line('What was finished before that stays and is on record. Put the cause right and run it again: it goes on from there.');

            return self::FAILURE;
        }

        if ($brought['permissions'] !== []) {
            $this->info('Permissions added: '.implode(', ', $brought['permissions']).'.');
        }

        if ($brought['roles'] !== []) {
            $this->info('Roles added, with the permissions they ship with: '.implode(', ', $brought['roles']).'.');
        }

        $back = $returned['records']['tasks'] ?? 0;
        $all = array_sum($returned['records']);

        if ($all > 0) {
            $this->info("Pieces of work that were set aside for the older release and are back: {$back}. Records with them: ".($all - $back).'.');
        }

        if ($returned['left'] > 0) {
            $this->warn("{$returned['left']} permissions of the workforce center are not given again, because the account they were given to was changed meanwhile. Give them anew where they are wanted.");
        }

        // Read again by every process, since what a part is called may have changed with the release.
        $parts->forget();

        $this->workedOut($pending !== []);

        // Each finishes the job in hand and is started again by what keeps it running, with this
        // release's code. Where the workers are in a container of their own, that container is
        // replaced as well.
        $this->callSilently('horizon:terminate');
        $this->info('The workers were told to finish what they are doing and start again.');

        if ($pending !== [] || $brought['permissions'] !== [] || $brought['roles'] !== [] || $all > 0) {
            $audit->log(self::DONE, context: ['migrations' => count($pending), 'permissions' => $brought['permissions'], 'roles' => $brought['roles'], 'tasks_brought_back' => $back, 'records_brought_back' => $all, 'rights_not_given_again' => $returned['left']]);
        }

        $this->left();
        $this->newLine();
        $this->info($pending === [] ? 'This installation is on this release.' : 'Done. This installation is on this release.');

        return self::SUCCESS;
    }

    /**
     * Two at once would each find the same work. The database holds the place and gives it back when
     * the connection ends, so one that was killed keeps nobody out.
     */
    private function isAlone(): bool
    {
        $until = now()->addSeconds(self::PATIENCE_SECONDS);

        while (! DB::scalar("select pg_try_advisory_lock(hashtext('premier:upgrade'))")) {
            if (now()->greaterThan($until)) {
                return false;
            }

            Sleep::for(2)->seconds();
        }

        return true;
    }

    /** @param  list<Finding>  $findings */
    private function checked(array $findings): bool
    {
        $this->line('Checked');

        foreach ($findings as $finding) {
            $this->line(sprintf('  %-5s %s', $finding->state, $finding->said));

            if ($finding->remedy !== null) {
                $this->line('        '.$finding->remedy);
            }
        }

        return array_any($findings, static fn (Finding $finding): bool => $finding->state === Finding::STOP);
    }

    /** @param  list<string>  $pending */
    private function told(ReleaseMigrations $migrations, array $pending, CatalogueOnRecord $catalogue, WorkSetAside $work): void
    {
        $this->newLine();
        $this->line('To be done');

        if ($pending === []) {
            $this->line('  The schema is this release\'s already.');
        } else {
            $this->line($migrations->isFirstInstallation()
                ? '  A new database: '.count($pending).' migrations.'
                : '  '.count($pending).' migrations, in this order:');

            foreach ($migrations->isFirstInstallation() ? [] : $pending as $name) {
                $this->line('    '.$name);
            }
        }

        if (! $migrations->isFirstInstallation() && ($stay = $migrations->thatStay($pending)) !== []) {
            $this->line('  Going back a release does not undo what these did:');

            foreach ($stay as $name) {
                $this->line('    '.$name);
            }
        }

        if (($newer = $migrations->newerThanThisRelease()) !== []) {
            $this->line('  The database carries '.count($newer).' migrations of a later release. They are left as they are.');
        }

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            $this->line('  The permissions and the roles that ship with the platform.');
        } else {
            $permissions = array_values(array_diff($catalogue->missingPermissions(), $work->permissionsWaiting()));
            $roles = $catalogue->missingRoles();

            if ($permissions !== []) {
                $carried = $catalogue->carriedOver($permissions);
                $this->line('  '.count($permissions).' new permissions: '.implode(', ', $permissions).'.');

                foreach ($catalogue->shippedWith($permissions) as $role => $all) {
                    if (($given = array_diff($all, $carried)) !== []) {
                        $this->line("    A new installation gives the role {$role}: ".implode(', ', $given).'. Here nobody gets them until the owner gives them.');
                    }

                    if (($given = array_intersect($all, $carried)) !== []) {
                        $this->line("    The role {$role} gets here as well: ".implode(', ', $given).'.');
                    }
                }

                if ($carried !== []) {
                    $this->line('    Whoever could do the work of these until now goes on doing it: '.implode(', ', $carried).'.');
                }
            }

            if ($roles !== []) {
                $this->line('  '.count($roles).' roles that ship with the platform and are not here: '.implode(', ', $roles).'.');
            }
        }

        $this->line('  The workers are told to finish what they are doing and start again.');
    }

    /**
     * What each company owes, worked out once the law and the records have the shape of this release.
     *
     * The night does it again by itself. This is so that nobody opens a page on the first day and
     * reads that nothing was ever worked out.
     */
    private function workedOut(bool $migrated): void
    {
        // What two people approved of a budget stands again, whoever wrote over it with the release before.
        $this->callSilently('premier:budgets-look');

        if ($migrated || $this->entities()['never_worked_out'] > 0) {
            // Entering evidence made a duty met before. Now somebody accepts it first, and until then
            // the duty is under review, so afterwards nobody could tell which ones these were.
            $this->metUnaccepted = DB::table('legal_obligations')
                ->where('compliance_status', LegalObligation::COMPLIANT)
                ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
                ->whereNotExists(static fn ($proof) => $proof->from('legal_obligation_evidence')
                    ->whereColumn('legal_obligation_evidence.legal_obligation_id', 'legal_obligations.id')
                    ->where('legal_obligation_evidence.review_state', LegalObligationEvidence::ACCEPTED))
                ->count();

            $this->call('premier:evaluate-obligations', ['--again' => true]);
        }
    }

    /** What an upgrade leaves for a person, because deciding it is theirs. */
    private function left(): void
    {
        if (! Schema::hasTable('legal_entity_module_switches')) {
            return;
        }

        $entities = $this->entities();
        $lines = [];

        if ($entities['companies_without_a_record'] > 0) {
            $lines[] = $entities['companies_without_a_record'].' companies have no legal record yet. premier:bring-in-companies says what it would make for each, and makes them with --write.';
        }

        if ($entities['countries_without_a_place'] !== []) {
            $lines[] = 'Companies are registered in '.implode(', ', $entities['countries_without_a_place']).', which nobody has added under Places. No rule is worked out for them until somebody does.';
        }

        $gone = array_diff([
            ...DB::table('legal_module_switches')->distinct()->pluck('module')->all(),
            ...DB::table('legal_entity_module_switches')->distinct()->pluck('module')->all(),
        ], CapabilityRegister::thatMayRest());

        if ($gone !== []) {
            $lines[] = 'Turned on or off, and no longer a part of the centre: '.implode(', ', array_unique($gone)).'. It has no effect.';
        }

        if ($this->metUnaccepted > 0) {
            $lines[] = "Duties that were marked as met, on evidence nobody has accepted: {$this->metUnaccepted}. They are under review until somebody accepts it, on the page of each duty.";
        }

        if (($unsealed = app(UnsealedFiles::class)->left()) > 0) {
            $lines[] = "{$unsealed} stored files are from before every stored file was encrypted. They stay readable. Take a backup, and then premier:seal-files encrypts them.";
        }

        // This also runs before the migrations, when the tables may still be those of an older release.
        if (Schema::hasColumn('ai_attachments', 'set_aside_decision') && ($unread = ReadScans::keptUnread()) > 0) {
            $lines[] = "{$unread} photographs and scans were kept unread, or read without some of their pages. premier:read-scans has them read, and says so where the programs it needs are missing.";
        }

        // An account that stands still says why here, or it would do so without a word. One that was read
        // before the upgrade goes on being read, and what this release asks of it besides is asked with
        // its next reading. Which those are is known only once the tables are this release's.
        $accounts = Schema::hasColumn('odoo_connections', 'carried_over_at')
            ? OdooConnection::query()->where('is_active', true)->where('provider', 'json2')->orderBy('id')->get()
            : [];

        foreach ($accounts as $account) {
            if (($step = OdooSetupGuide::blockingSynchronisation($account)) !== null) {
                $lines[] = "The Odoo account {$account->name} is not synchronised until its setup is finished. First: "
                    .__('odoo.setup.step.'.$step['key'], [], 'en').'. '.__('odoo.setup.reason.'.$step['reason'], [], 'en');
            }
        }

        // Lines copied by an earlier release, which did not ask Odoo what kind of line each one is.
        $accounts = Schema::hasColumn('sales_order_items', 'is_downpayment')
            ? OdooConnection::query()->where('is_active', true)->where('provider', 'json2')->orderBy('id')->get()
            : [];

        foreach ($accounts as $account) {
            if (in_array(InvoiceLineRefresh::of($account)['state'], InvoiceLineRefresh::READING_HELPS, true)) {
                $lines[] = "Quantities taken from the invoices of {$account->name} are withheld or shown as estimates until its invoice lines were read from Odoo again. php artisan odoo:invoice-lines --connection={$account->id} says how far that is and what to type.";
            }
        }

        if ($lines !== []) {
            $this->newLine();
            $this->line('Left for a person');

            foreach ($lines as $line) {
                $this->line('  '.$line);
            }
        }
    }

    /** @return array{never_worked_out: int, countries_without_a_place: list<string>, companies_without_a_record: int} */
    private function entities(): array
    {
        return app(LegalEntityContext::class)->runUnscoped(static fn (): array => [
            'never_worked_out' => LegalEntity::query()->registered()->live()
                ->whereNotExists(static fn ($run) => $run->from('legal_monitoring_runs')
                    ->whereColumn('legal_monitoring_runs.legal_entity_id', 'legal_entities.id')
                    ->where('legal_monitoring_runs.subject', LegalMonitoringRun::RE_EVALUATION))
                ->count(),
            'countries_without_a_place' => array_values(LegalEntity::query()->live()->whereNotNull('country_code')->distinct()->orderBy('country_code')->pluck('country_code')
                ->diff(Jurisdiction::query()->pluck('country_code'))->all()),
            'companies_without_a_record' => count(array_filter(app(ExistingCompanies::class)->plan(), static fn (array $company): bool => $company['outcome'] === ExistingCompanies::NEW)),
        ]);
    }
}
