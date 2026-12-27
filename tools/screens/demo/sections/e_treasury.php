<?php

declare(strict_types=1);

/** What a person says of the money at the banks: two amounts that may not be used, what some movements were, and which journal an account is. */
require_once dirname(__DIR__).'/EnterpriseCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);

    $center->on(0, static function () use ($center): void {
        $say = static fn (string $how, string $where, array $body = []): array => $center->say('owner', $how, 'trading', 'treasury/'.$where, $body);
        $told = $say('GET', 'accounts');
        $bank = $center->sources['trading']['bank'];
        $here = array_column($told['accounts'], null, 'id')[(int) $bank->id];

        // Made over a world that stands, it is said already.
        if ($here['restrictions'] !== []) {
            return;
        }

        $from = now()->subMonths(2)->toDateString();
        $say('POST', "accounts/{$bank->id}/restrictions", ['amount' => '4458', 'currency' => $bank->currency, 'reason' => 'guarantee', 'about' => 'Guarantee for the lease of the shop', 'paper' => 'Letter of guarantee 118 (invented)', 'from_day' => $from, 'is_left_out' => true]);
        $say('POST', "accounts/{$bank->id}/restrictions", ['amount' => '2500', 'currency' => $bank->currency, 'reason' => 'tax', 'about' => 'Set aside for the next return', 'from_day' => now()->subDays(9)->toDateString(), 'until_day' => now()->addDays(40)->toDateString()]);

        if ($told['journals'] !== []) {
            $say('POST', "accounts/{$bank->id}/journal", ['journal' => $told['journals'][0]['key']]);
        }

        foreach (array_slice($say('GET', "movements?account={$bank->id}"), 0, 3) as $one) {
            $isOut = str_starts_with((string) $one['amount']['value'], '-');
            $say('POST', "movements/{$one['id']}/said", ['is_a' => $isOut ? 'supplier' : 'customer', 'about' => $isOut ? 'Packing material' : 'Paid at the counter']);
        }
    });
};
