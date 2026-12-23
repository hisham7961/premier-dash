<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Models\OdooConnection;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which Odoo account a command is about.
 *
 * Before the platform supported more than one, every Odoo command took the connection from
 * the container, which handed back `OdooConnection::active()`. With two accounts connected
 * that silently means "the older one", so `odoo:test-connection` would report on an account
 * the owner was not asking about and `odoo:verify-readonly` would clear a database it had
 * never contacted.
 *
 * So the account is named, or there is only one, or the command refuses. It does not guess.
 * A disabled connection can still be addressed by name — testing a key or probing capability
 * is exactly what an owner does before re-enabling one — but `--all` covers active
 * connections only, because that is what a scheduled pass means by "all".
 */
trait TargetsOdooConnections
{
    /**
     * The accounts this invocation is about, or null when the choice was refused and the
     * reason has already been printed.
     *
     * @return Collection<int, OdooConnection>|null
     */
    protected function selectedConnections(): ?Collection
    {
        $named = $this->option('connection');

        if ($named !== null && $named !== '') {
            $connection = OdooConnection::query()
                ->where('id', is_numeric($named) ? (int) $named : 0)
                ->orWhere('name', $named)
                ->orderBy('id')
                ->first();

            if ($connection === null) {
                $this->error("No Odoo connection matches '{$named}'.");
                $this->listConnections();

                return null;
            }

            if (! $connection->is_active) {
                $this->warn("Connection '{$connection->name}' is disabled. Proceeding because it was named explicitly.");
            }

            return new Collection([$connection]);
        }

        $active = OdooConnection::activeConnections();

        if ($active->isEmpty()) {
            $this->error('No active Odoo connection. Add one in the Integration Center, or name a disabled one with --connection.');

            return null;
        }

        if ($active->count() === 1 || ($this->hasOption('all') && $this->option('all'))) {
            return $active;
        }

        // Several accounts, and the command was not told which. Picking one would report on
        // a business the owner did not ask about.
        $this->error($active->count().' Odoo connections are active. Name one with --connection=<id|name>'
            .($this->hasOption('all') ? ', or pass --all.' : '.'));
        $this->listConnections();

        return null;
    }

    private function listConnections(): void
    {
        $this->newLine();
        $this->table(
            ['id', 'name', 'base URL', 'provider', 'active'],
            OdooConnection::query()->orderBy('id')->get()->map(fn (OdooConnection $c): array => [
                $c->id, $c->name, $c->base_url, $c->provider, $c->is_active ? 'yes' : 'no',
            ])->all(),
        );
    }

    /**
     * A heading, printed only when more than one account is being worked through, so a
     * single-connection install reads exactly as it did before.
     */
    protected function announceConnection(OdooConnection $connection, int $of): void
    {
        if ($of > 1) {
            $this->newLine();
            $this->line("<fg=cyan>── Connection #{$connection->id} — {$connection->name} ──</>");
        }
    }
}
