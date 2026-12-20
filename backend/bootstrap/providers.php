<?php

use App\Providers\AppServiceProvider;
use App\Providers\HealthServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\LegalServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\OdooServiceProvider;

return [
    AppServiceProvider::class,
    HealthServiceProvider::class,
    HorizonServiceProvider::class,
    LegalServiceProvider::class,
    NotificationServiceProvider::class,
    OdooServiceProvider::class,
];
