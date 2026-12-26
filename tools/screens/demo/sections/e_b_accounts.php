<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use World\Stories;

/** The accounts, with their rights and hosts, and to whom each source in them was given. One account of an advertising platform serves both companies. */
require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    if ($center->stands) {
        return;
    }

    $center->on(8, static function () use ($center): void {
        $soon = CarbonImmutable::now()->startOfDay()->addDays(7 + Stories::RIGHT_ENDS_IN)->setTime(9, 0);
        $of = static fn (string $company, string ...$names): array => array_fill_keys($names, $company);

        foreach (['shop' => ['shop'], 'market' => ['market'], 'pay' => ['pay'], 'later' => ['later'], 'bank' => ['bank', 'bank_two'], 'ads' => ['search'], 'analytics' => ['web'], 'carrier' => ['carrier'], 'courier' => ['carrier_two'],
            'warehouse' => ['warehouse'], 'imports' => ['purchasing'], 'desk' => ['desk'], 'cloud' => ['cloud'], 'watch' => ['watch'], 'code' => ['code']] as $provider => $names) {
            $center->connect('trading', 'invented_'.$provider, $of('trading', ...$names));
        }

        $center->connect('trading', 'invented_social', ['social' => 'trading', 'other.social' => 'service'], $soon);

        foreach (['shop' => ['shop'], 'pay' => ['pay'], 'bank' => ['bank'], 'ads' => ['search'], 'analytics' => ['web'], 'carrier' => ['carrier'], 'warehouse' => ['warehouse'], 'cloud' => ['cloud'], 'watch' => ['watch'], 'code' => ['code'], 'billing' => ['billing'], 'apps' => ['apps']] as $provider => $names) {
            $center->connect('service', 'invented_'.$provider, $of('service', ...$names));
        }
    });
};
