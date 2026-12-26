<?php

declare(strict_types=1);

use World\Stories;

/** What the sources tell. The marketplace was read until a week ago and refuses since then; everything else was read this morning. */
require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    if ($center->stands) {
        return;
    }

    // The last day of the business is yesterday, so its days before that are one more before today.
    $center->on(Stories::SILENT_FOR + 1, static function () use ($center): void {
        $center->read('trading', 'market');
        $center->silent[$center->sources['trading']['market']->id] = true;
    });

    $center->on(2, static function () use ($center): void {
        foreach (['orders', 'returns', 'payouts'] as $dataset) {
            $center->asksInVain('trading', 'market', $dataset);
        }
    });

    $center->on(0, static function () use ($center): void {
        foreach ($center->sources as $company => $its) {
            foreach (array_diff(array_keys($its), ['market']) as $source) {
                $center->read($company, $source);
            }
        }
    });
};
