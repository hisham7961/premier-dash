<?php

use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\OdooServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    NotificationServiceProvider::class,
    OdooServiceProvider::class,
];
