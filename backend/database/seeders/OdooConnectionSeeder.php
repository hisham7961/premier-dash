<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\OdooConnection;
use Illuminate\Database\Seeder;

/**
 * Creates the single Odoo connection row the platform works against.
 *
 * It is seeded with provider = mock and NO API key on purpose. The owner installs a real
 * key through the admin panel; nothing in this repository ever carries a credential.
 */
class OdooConnectionSeeder extends Seeder
{
    public function run(): void
    {
        $connection = OdooConnection::query()->firstOrNew(['name' => 'Primary']);

        $connection->fill([
            'base_url' => rtrim((string) config('odoo.base_url'), '/'),
            'database_name' => config('odoo.database') ?: null,
            'provider' => config('odoo.provider', 'mock'),
            'is_active' => true,
            'timeout_seconds' => (int) config('odoo.timeout', 30),
            'max_concurrency' => (int) config('odoo.max_concurrency', 4),
            'max_retries' => (int) config('odoo.max_retries', 3),
            'page_size' => (int) config('odoo.page_size', 200),
        ]);

        // Never overwrite an installed key, and never invent one.
        if (! $connection->exists) {
            $connection->api_key_encrypted = null;
        }

        $connection->save();

        $this->command?->info("Odoo connection '{$connection->name}' ready (provider={$connection->provider}, key installed: "
            .($connection->api_key_encrypted ? 'yes' : 'no').').');
    }
}
