<?php
// Every address under legal/ that no part of the centre declares. Usage: DB_DATABASE=… php addresses.php BACKEND
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$seen = [];
foreach (Illuminate\Support\Facades\Route::getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/v1/legal/')) continue;
    $address = substr($route->uri(), strlen('api/v1/legal/'));
    if (App\Domain\Legal\Capabilities\CapabilityRegister::owners($address) === []) $seen[$address] = true;
}
foreach (array_keys($seen) as $address) echo $address, "\n";
