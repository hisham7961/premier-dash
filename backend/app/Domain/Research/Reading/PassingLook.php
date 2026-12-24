<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\PageRead;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Way\Address;
use App\Models\ResearchVisit;

/**
 * Reads an address and keeps nothing of it.
 *
 * For an address that holds the words of a search. The pages that are kept are shared, and one of them
 * under such an address would tell the others what somebody looked for. The visit is noted with the host
 * alone. Rules, robots file, pace and allowance are the same as for any page.
 */
final class PassingLook
{
    public function __construct(
        private readonly KillSwitch $switch,
        private readonly HostRules $rules,
        private readonly Approach $approach,
        private readonly PageKeeper $keeper,
    ) {}

    /** @return Extracted|array{string, string} what stands there, or state and reason */
    public function at(Address $address, Allowance $allowance): Extracted|array
    {
        $off = $this->switch->whyNot();

        if ($off !== null) {
            return [PageRead::PAUSED, $off];
        }

        $host = $this->rules->of($address->host);
        $no = $this->rules->whyNot($address) ?? $this->approach->mayAsk($address, $host, $allowance);

        if ($no === null && ! $allowance->take(Allowance::PAGES, 1)) {
            $no = [PageRead::OVER_BUDGET, (string) $allowance->why()];
        }

        if ($no !== null) {
            return $no;
        }

        $arrival = $this->approach->ask($address, $host, [], $allowance);
        $allowance->take(Allowance::BYTES, $arrival->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($arrival->milliseconds / 1_000));
        $read = $arrival->no ?? Barrier::byStatus($arrival) ?? $this->approach->extracted($arrival, $host, $allowance);
        $this->approach->tellPace($arrival, $read);
        $this->keeper->note($host, null, ResearchVisit::SEARCH, is_array($read) ? $read : [PageRead::READ, null], $arrival);

        return $read;
    }
}
