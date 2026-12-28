<?php

use App\Providers\AppServiceProvider;
use App\Providers\AuditServiceProvider;
use App\Providers\ConsolidationServiceProvider;
use App\Providers\EnterpriseServiceProvider;
use App\Providers\FaultServiceProvider;
use App\Providers\HealthServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\IntelligenceServiceProvider;
use App\Providers\LegalServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\OdooServiceProvider;
use App\Providers\RecoveryServiceProvider;
use App\Providers\StrategyServiceProvider;
use App\Providers\WorkforceServiceProvider;

return [
    AppServiceProvider::class,
    AuditServiceProvider::class,
    ConsolidationServiceProvider::class,
    FaultServiceProvider::class,
    HealthServiceProvider::class,
    HorizonServiceProvider::class,
    IntelligenceServiceProvider::class,
    LegalServiceProvider::class,
    NotificationServiceProvider::class,
    OdooServiceProvider::class,
    RecoveryServiceProvider::class,
    StrategyServiceProvider::class,
    WorkforceServiceProvider::class,
    EnterpriseServiceProvider::class,
];
