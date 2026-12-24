<?php

declare(strict_types=1);

/*
 * An Odoo that stands inside the network of the company, asked for and not yet opened. The panel shows
 * it where the server's file allows private networks at all, so the application is started with
 * `ODOO_PRIVATE_NETWORK=true ODOO_PRIVATE_RANGES=10.20.30.0/28`.
 *
 * The name and the address are made up, and nothing is ever sent to them.
 */

use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Support\HostNames;
use App\Models\OdooConnection;

return static function (LegalDemoWorld $world): void {
    $world->afterwards[] = static function () use ($world): void {
        config(['odoo.private_network' => ['enabled' => true, 'ranges' => ['10.20.30.0/28']]]);
        // No server of names knows it, so this one answers for it.
        app()->instance(HostNames::class, new class extends HostNames
        {
            public function resolve(string $host): array
            {
                return $host === 'erp.cedarline.example' ? ['10.20.30.5'] : parent::resolve($host);
            }
        });
        app()->forgetInstance(PrivateDestinations::class);

        $account = new OdooConnection(['name' => 'Cedarline Warehouse', 'base_url' => 'https://erp.cedarline.example', 'database_name' => 'warehouse']);
        $account->forceFill([
            'provider' => 'json2', 'protocol' => 'json2', 'is_active' => true, 'health_state' => 'unknown', 'circuit_state' => 'closed',
            'consecutive_failures' => 0, 'max_retries' => 0, 'timeout_seconds' => 5,
        ]);
        $account->setApiKey('example-key-of-nobody');
        $account->save();

        [, $problems] = app(PrivateDestinations::class)->request($account->refresh(), [
            'addresses' => ['10.20.30.5'], 'certificate' => null, 'reason' => 'The server of the warehouse stands in our own network and is not reached from outside.',
            'expires_at' => now()->addMonths(6)->toDateString(),
        ], $world->owner);

        LegalDemoWorld::assertSame([], $problems, 'The private Odoo could not be asked for');
    };
};
