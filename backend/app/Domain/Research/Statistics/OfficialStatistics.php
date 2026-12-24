<?php

declare(strict_types=1);

namespace App\Domain\Research\Statistics;

use App\Domain\Research\Allowance;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\Reading\KindOfFile;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\SearchWhy;
use App\Domain\Research\Why;
use App\Models\ResearchAdapter;

/**
 * Numbers a statistical office publishes, read like any other public page: the same rules for hosts, the same robots
 * file, the same pace and the same limits. It is off until somebody turns it on under the sources.
 */
final readonly class OfficialStatistics
{
    /** Numbers of a year change a few times a year. */
    private const KEEPS = 30 * 86_400;

    public function __construct(private PageReader $pages, private Observations $observations, private AdapterDesk $desk, private KillSwitch $switch) {}

    /** @return list<string> what it can be asked for */
    public static function series(): array
    {
        return array_keys(WorldBank::SERIES);
    }

    /** Why nothing is asked now, or null. A code with its words in `strategy_fetch`. */
    public function whyNot(): ?string
    {
        return $this->switch->whyNot() ?? ($this->desk->of(ResearchAdapter::STATISTICS)->is_on ? null : SearchWhy::TURNED_OFF);
    }

    /**
     * One series of one country, oldest year first. An empty list from a page that was read means that the office has no
     * number, and one from a page that was not read means nothing at all.
     *
     * @param  string  $country  two letters
     * @return array{read: PageRead|null, why: string|null, address: string, numbers: list<Observation>}
     */
    public function of(string $series, string $country, Allowance $allowance, ?int $maxAge = null): array
    {
        $address = WorldBank::address($series, $country);
        $why = $this->whyNot();

        if ($why !== null) {
            return ['read' => null, 'why' => $why, 'address' => $address, 'numbers' => []];
        }

        $read = $this->pages->read(new PageRequest($address, 'statistics', $maxAge ?? self::KEEPS), $allowance);
        $numbers = $read->version === null ? [] : array_values(array_filter(
            $this->observations->of($read->version), static fn (Observation $one): bool => $one->kind === 'indicator' && $one->value !== null && $one->place === strtoupper($country),
        ));
        usort($numbers, static fn (Observation $one, Observation $other): int => $one->happenedOn <=> $other->happenedOn);

        // A page of another kind at this address is a notice of the office, and not a country without numbers.
        $isAnswer = $read->hasAPage() && $read->version?->kind === KindOfFile::JSON;

        match (true) {
            $isAnswer => $this->desk->wentWell(ResearchAdapter::STATISTICS),
            $read->hasAPage() => $this->desk->wentWrong(ResearchAdapter::STATISTICS, Why::NOT_UNDERSTOOD),
            $read->state === PageRead::FAILED => $this->desk->wentWrong(ResearchAdapter::STATISTICS, (string) $read->reason),
            default => null,
        };

        return ['read' => $read, 'why' => $isAnswer ? null : ($read->hasAPage() ? Why::NOT_UNDERSTOOD : $read->reason), 'address' => $address, 'numbers' => $numbers];
    }
}
