<?php

declare(strict_types=1);

/** Nine days ago the center was turned on: for the installation, for the company that trades and for the one that serves. The others have it off. */
require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);
    $center->on(9, static function () use ($center): void {
        $rights = EnterpriseCenter::rights();
        $center->person('chief', 'Example head of connections', $rights['chief'], ['trading', 'service', 'off']);
        $center->person('marketing', 'Example head of marketing', $rights['marketing'], ['trading']);
        $center->person('treasurer', 'Example treasurer', $rights['treasurer'], ['trading', 'service']);
        $center->person('without', 'Example reader without the center', $rights['without'], ['trading', 'service']);

        if ($center->stands) {
            return;
        }

        $center->say('owner', 'PUT', '', '/enterprise/center/switch', ['on' => true, 'reason' => 'The first two companies begin.']);

        foreach (['trading', 'service'] as $company) {
            $center->say('owner', 'PUT', $company, 'switch', ['on' => true, 'reason' => 'It begins with the shop and the bank.']);
        }
    });
};
