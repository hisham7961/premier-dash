<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\TargetsOdooConnections;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\ReadOnlyRights;
use App\Models\OdooConnection;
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
            $this->warn('This connection serves demo fixtures. A pass here says nothing about the real database'
                .($this->option('mark') ? ', so nothing is recorded.' : '.'));
        }

        $this->newLine();

        $rights = ReadOnlyRights::ask($provider);

        $this->table(['Model', 'read', 'write', 'create', 'unlink', 'Verdict'], array_map(
            fn (string $model, array $may): array => [
                $model,
                ...($may['read'] === null
                    ? ['—', '—', '—', '—']
                    : [$this->mark($may['read']), $this->mark($may['write']), $this->mark($may['create']), $this->mark($may['unlink'])]),
                $this->verdict($rights, $model),
            ],
            array_keys($rights->models),
            $rights->models,
        ));
        $this->newLine();

        $this->line('Application-side allowlist: '.count(MethodAllowlist::READ_ONLY).' permitted methods, '
            .'no write method exists on the provider interface.');

        $open = $rights->of(ReadOnlyRights::OPEN_TO_ALL);

        if ($open !== []) {
            $this->line('Odoo lets every internal user keep files of their own, so the right to write on '
                .implode(', ', $open).' is shown above and does not decide this check.');
        }

        if ($this->option('mark')) {
            $rights->keepOn($connection);
        }

        return match ($rights->outcome()) {
            ReadOnlyRights::PASSED => $this->passed($rights, $provider, $connection, $open),
            ReadOnlyRights::MAY_CHANGE => $this->mayChange($rights, $connection),
            default => $this->incomplete($rights),
        };
    }

    private function mayChange(ReadOnlyRights $rights, OdooConnection $connection): int
    {
        $this->newLine();
        $this->error('FAILED — the integration user can modify Odoo data:');

        foreach ($rights->mayChange() as $violation) {
            $this->line('  • '.$violation);
        }

        $this->newLine();
        $this->line('Fix this in Odoo, not here: give the integration user a read-only profile');
        $this->line('(Settings → Users → the integration user → remove write/create/delete access');
        $this->line('on the groups listed above), then generate a fresh API key and re-run this check.');

        Log::channel('security')->warning('odoo.readonly_verification_failed', [
            'connection_id' => $connection->id,
            'violations' => $rights->mayChange(),
        ]);

        return self::FAILURE;
    }

    private function incomplete(ReadOnlyRights $rights): int
    {
        $closed = $rights->of(ReadOnlyRights::MAY_NOT_READ);
        $unknown = $rights->of(ReadOnlyRights::UNANSWERED);

        if ($closed !== []) {
            $this->warn(count($closed).' model(s) may not be read by the integration user: '.$this->shortened($closed));
            $this->line('Nothing of these can be changed through this key, and nothing of them can be read. '
                .'Give the user read access to them in Odoo, then run this check again.');
        }

        if ($unknown !== []) {
            $this->warn(count($unknown).' model(s) could not be verified: '.$this->shortened($unknown));
            $this->line('An unverified model is not a passing model. Resolve these before enabling production sync.');
        }

        return self::FAILURE;
    }

    /** @param  list<string>  $open */
    private function passed(ReadOnlyRights $rights, OdooProvider $provider, OdooConnection $connection, array $open): int
    {
        $this->info('PASSED — the integration user holds read access only on every model the platform needs'
            .($open === [] ? '.' : ', apart from the files Odoo lets everybody keep.'));

        if ($this->option('mark') && ! $rights->isDemo) {
            $this->line('Recorded on the connection as verified at '.$connection->verified_at?->toDateTimeString().'.');
        }

        Log::channel('security')->info('odoo.readonly_verification_passed', [
            'connection_id' => $connection->id,
            'provider' => $provider->name(),
            'models' => count($rights->models),
        ]);

        return self::SUCCESS;
    }

    private function verdict(ReadOnlyRights $rights, string $model): string
    {
        return match ($rights->models[$model]['says']) {
            ReadOnlyRights::NOT_OFFERED => 'not offered, and not needed',
            ReadOnlyRights::OPEN_TO_ALL => 'open to every Odoo user: '.implode(', ', $rights->changesTo($model)),
            ReadOnlyRights::MAY_CHANGE => 'WRITE ACCESS: '.implode(', ', $rights->changesTo($model)),
            ReadOnlyRights::READ_ONLY => 'read-only',
            ReadOnlyRights::NOT_NEEDED => 'may not be read, and not needed',
            ReadOnlyRights::MAY_NOT_READ => 'MAY NOT BE READ',
            default => $rights->models[$model]['read'] === null ? 'not reachable' : 'unknown: '.implode(', ', $rights->unansweredOn($model)),
        };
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
