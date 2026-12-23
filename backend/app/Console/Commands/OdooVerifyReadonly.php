<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\ProviderFactory;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Proves that the Odoo-side integration user cannot write.
 *
 * An API key inherits whatever its user can do. A key created on an account with write
 * access is a write-capable key, whatever the application does. So this command asks Odoo
 * itself — via check_access_rights, which reports rights and performs no operation — whether
 * the integration user holds write, create or unlink on every model the platform touches, and
 * whether they may read what it needs. A user who may do neither is safe and of no use, and the
 * check says so rather than calling them read-only.
 *
 * Nothing in this command mutates anything. It never calls a write method, not even to
 * "see if it fails".
 */
class OdooVerifyReadonly extends Command
{
    use TargetsOdooConnections;

    protected $signature = 'odoo:verify-readonly
                            {--connection= : The Odoo account to check (id or name)}
                            {--all : Check every active Odoo account}
                            {--mark : Record the result on the connection when it passes}';

    protected $description = 'Verify that the Odoo integration user holds read access only';

    /**
     * Models every user of Odoo may write, whatever their profile.
     *
     * Odoo lets each internal user keep files of their own, and no profile takes that away. The right
     * is printed and does not decide: a check no user can pass is one nobody reads.
     */
    private const OPEN_TO_EVERY_USER = ['ir.attachment'];

    public function handle(ProviderFactory $providers): int
    {
        $connections = $this->selectedConnections();

        if ($connections === null) {
            return self::FAILURE;
        }

        $worst = self::SUCCESS;

        foreach ($connections as $connection) {
            $this->announceConnection($connection, $connections->count());
            $worst = max($worst, $this->runFor($providers->for($connection), $connection));
        }

        return $worst;
    }

    /**
     * The command's work, for ONE named account.
     */
    private function runFor(OdooProvider $provider, OdooConnection $connection): int
    {
        $this->info("Checking access rights for the integration user on {$connection->base_url}…");

        if ($provider->isDemo()) {
            $this->warn('This connection serves demo fixtures. A pass here says nothing about the real database.');
        }

        $this->newLine();

        $rows = [];
        $violations = [];
        $unknown = [];
        $closed = [];
        $open = [];

        foreach (array_keys(ModelRegistry::all()) as $model) {
            $read = $provider->checkAccessRights($model, 'read');

            if ($read === null && ModelRegistry::mayBeAbsent($model)) {
                $rows[] = [$model, '—', '—', '—', '—', 'not offered, and not needed'];

                continue;
            }

            if ($read === null) {
                $rows[] = [$model, '—', '—', '—', '—', 'not reachable'];
                $unknown[] = $model;

                continue;
            }

            $write = $provider->checkAccessRights($model, 'write');
            $create = $provider->checkAccessRights($model, 'create');
            $unlink = $provider->checkAccessRights($model, 'unlink');

            $mutating = ['write' => $write, 'create' => $create, 'unlink' => $unlink];
            $granted = array_keys(array_filter($mutating, fn (?bool $v) => $v === true));
            $unanswered = array_keys(array_filter($mutating, fn (?bool $v) => $v === null));

            if ($granted !== [] && in_array($model, self::OPEN_TO_EVERY_USER, true)) {
                $open[] = $model;
                $verdict = 'open to every Odoo user: '.implode(', ', $granted);
            } elseif ($granted !== []) {
                $violations[] = $model.': '.implode(', ', $granted);
                $verdict = 'WRITE ACCESS: '.implode(', ', $granted);
            } elseif ($unanswered !== []) {
                $unknown[] = $model;
                $verdict = 'unknown: '.implode(', ', $unanswered);
            } elseif ($read) {
                $verdict = 'read-only';
            } elseif (! ModelRegistry::isCopied($model) || ModelRegistry::mayBeLeftOut($model)) {
                $verdict = 'may not be read, and not needed';
            } else {
                $closed[] = $model;
                $verdict = 'MAY NOT BE READ';
            }

            $rows[] = [
                $model,
                $this->mark($read),
                $this->mark($write),
                $this->mark($create),
                $this->mark($unlink),
                $verdict,
            ];
        }

        $this->table(['Model', 'read', 'write', 'create', 'unlink', 'Verdict'], $rows);
        $this->newLine();

        $this->line('Application-side allowlist: '.count(MethodAllowlist::READ_ONLY).' permitted methods, '
            .'no write method exists on the provider interface.');

        if ($open !== []) {
            $this->line('Odoo lets every internal user keep files of their own, so the right to write on '
                .implode(', ', $open).' is shown above and does not decide this check.');
        }

        if ($violations !== []) {
            $this->newLine();
            $this->error('FAILED — the integration user can modify Odoo data:');

            foreach ($violations as $v) {
                $this->line('  • '.$v);
            }

            $this->newLine();
            $this->line('Fix this in Odoo, not here: give the integration user a read-only profile');
            $this->line('(Settings → Users → the integration user → remove write/create/delete access');
            $this->line('on the groups listed above), then generate a fresh API key and re-run this check.');

            Log::channel('security')->warning('odoo.readonly_verification_failed', [
                'connection_id' => $connection->id,
                'violations' => $violations,
            ]);

            return self::FAILURE;
        }

        if ($closed !== []) {
            $this->warn(count($closed).' model(s) may not be read by the integration user: '.$this->shortened($closed));
            $this->line('Nothing of these can be changed through this key, and nothing of them can be read. '
                .'Give the user read access to them in Odoo, then run this check again.');
        }

        if ($unknown !== []) {
            $this->warn(count($unknown).' model(s) could not be verified: '.$this->shortened($unknown));
            $this->line('An unverified model is not a passing model. Resolve these before enabling production sync.');
        }

        if ($closed !== [] || $unknown !== []) {
            return self::FAILURE;
        }

        $this->info('PASSED — the integration user holds read access only on every model the platform needs'
            .($open === [] ? '.' : ', apart from the files Odoo lets everybody keep.'));

        if ($this->option('mark')) {
            $connection->forceFill([
                'verified_at' => CarbonImmutable::now(),
                'health_state' => 'healthy',
            ])->save();

            $this->line('Recorded on the connection as verified at '.$connection->verified_at?->toDateTimeString().'.');
        }

        Log::channel('security')->info('odoo.readonly_verification_passed', [
            'connection_id' => $connection->id,
            'provider' => $provider->name(),
            'models' => count($rows),
        ]);

        return self::SUCCESS;
    }

    /** @param  list<string>  $models */
    private function shortened(array $models): string
    {
        return implode(', ', array_slice($models, 0, 8)).(count($models) > 8 ? ' …' : '');
    }

    private function mark(?bool $value): string
    {
        return match ($value) {
            true => 'yes',
            false => 'no',
            null => '?',
        };
    }
}
