<?php

declare(strict_types=1);

/** What no provider tells: the table somebody typed, and which orders of the shop stand in Odoo. */
require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    if ($center->stands) {
        return;
    }

    $center->on(0, static function () use ($center): void {
        $center->bringTheTable('trading', 'table', 'orders');
        $center->theBooksSayTheNumbersOfTheShop();
    });
};
