<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Connect\Ports\DocumentPage;
use App\Domain\Connect\Ports\ReadsDocumentation;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;

/**
 * Documentation of an interface, read by the one reader of the public web: its switch, its rules for hosts, the robots
 * file, its pace and its bounds hold here as for everything else it reads. It is told an address and nothing else.
 */
final readonly class PublicDocumentation implements ReadsDocumentation
{
    /** The words of this reader for why a page was not read, as they are told in the builder. */
    private const WHY = ['refused' => 'not_allowed_there', 'blocked' => 'not_allowed_there', 'needs_a_browser' => 'needs_a_browser', 'gone' => 'not_there', 'failed' => 'failed', 'paused' => 'paused', 'over_budget' => 'too_much_at_once'];

    public function __construct(private PageReader $pages) {}

    public function read(array $addresses): array
    {
        $allowance = BoundedAllowance::forPages(count($addresses));

        return array_map(function (string $address) use ($allowance): DocumentPage {
            $read = $this->pages->read(new PageRequest($address, 'documentation'), $allowance);
            $words = $read->version?->wording;

            return $words === null || trim($words) === ''
                ? new DocumentPage($address, null, self::WHY[$read->state] ?? 'no_text', readOn: $read->at->toDateString())
                : new DocumentPage($address, $words, title: $read->version->title, readOn: $read->at->toDateString());
        }, $addresses);
    }
}
