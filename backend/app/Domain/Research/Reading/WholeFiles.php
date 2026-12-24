<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\SchemaTree;
use App\Domain\Research\Extraction\SiteWishes;
use App\Domain\Research\PageRead;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Why;
use App\Domain\Support\Reading\HtmlText;
use App\Models\ResearchVisit;
use Closure;

/**
 * One public address as it was served, byte for byte, for whoever keeps a copy of their own and has to say
 * years later what it was made of. The order is that of every other read: switch, rules, robots file, turn,
 * request, and what the site itself asks for. Nothing of it is kept here but that somebody called.
 */
final readonly class WholeFiles
{
    public function __construct(
        private KillSwitch $switch,
        private HostRules $rules,
        private Approach $approach,
        private PageKeeper $keeper,
    ) {}

    /**
     * @param  int  $ceiling  the most bytes
     * @param  (Closure(Address): ?array{string, string})|null  $also  what else speaks against an address the site sends on to
     * @return Arrival with the bytes, or with the state and the reason in `no`
     */
    public function at(Address $address, int $ceiling, Allowance $allowance, ?Closure $also = null): Arrival
    {
        $off = $this->switch->whyNot();

        if ($off !== null) {
            return new Arrival($address, [PageRead::PAUSED, $off]);
        }

        $host = $this->rules->of($address->host);
        $no = $this->rules->whyNot($address) ?? $this->approach->mayAsk($address, $host, $allowance);

        if ($no === null && ! $allowance->take(Allowance::PAGES, 1)) {
            $no = [PageRead::OVER_BUDGET, (string) $allowance->why()];
        }

        if ($no !== null) {
            $this->keeper->note($host, null, ResearchVisit::PAGE, $no);

            return new Arrival($address, $no);
        }

        $arrival = $this->approach->ask($address, $host, [], $allowance, $ceiling, $also);
        $allowance->take(Allowance::BYTES, $arrival->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($arrival->milliseconds / 1_000));

        $no = $arrival->no ?? Barrier::byStatus($arrival)
            ?? ((int) $arrival->header('content-length') > $ceiling ? [PageRead::REFUSED, Why::TOO_LARGE] : null) ?? self::heldBack($arrival);
        $this->approach->tellPace($arrival, $no ?? []);
        $this->keeper->note($this->rules->of($arrival->address->host), null, ResearchVisit::PAGE, $no ?? [PageRead::READ, null], $arrival);

        return new Arrival(...[...get_object_vars($arrival), 'no' => $no]);
    }

    /**
     * A riddle, a sign-in or a pay wall given out with 200 is no text, and a site may reserve what it shows.
     *
     * @return array{string, string}|null
     */
    private static function heldBack(Arrival $arrival): ?array
    {
        $isPaper = str_starts_with($arrival->body, '%PDF-');
        $page = $isPaper || trim($arrival->body) === '' ? null : SchemaTree::page($arrival->body);

        return match (true) {
            SiteWishes::of($arrival->headers, $page)->isReserved => [PageRead::REFUSED, Why::RESERVED],
            $page === null => null,
            default => Barrier::onPage($arrival->body, HtmlText::of($arrival->body), true),
        };
    }
}
