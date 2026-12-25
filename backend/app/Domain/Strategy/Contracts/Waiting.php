<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** Something somebody has to decide. */
final readonly class Waiting implements JsonSerializable
{
    /**
     * @param  string  $kind  `<piece>.<what>`, one for each sort of decision
     * @param  string  $severity  one of {@see Severity::ALL}
     * @param  string  $since  the day it began to wait
     * @param  string|null  $dueOn  the day it should be decided by
     * @param  bool  $isTheirs  the reader is somebody who can decide it, and not only somebody who may see it
     * @param  bool  $hasMoreBehind  more of its kind wait than the piece tells of
     */
    public function __construct(
        public string $kind,
        public int $recordId,
        public Said $title,
        public string $severity,
        public string $since,
        public string $link,
        public ?string $dueOn = null,
        public bool $isTheirs = true,
        public bool $hasMoreBehind = false,
    ) {}

    /**
     * So many of one kind and no more. A piece reads one more than it tells of; where that one is there, the
     * last one told says that others wait behind it, or a list that was cut would read as all there is.
     *
     * @param  iterable<self>  $all
     * @return list<self>
     */
    public static function atMost(int $most, iterable $all): array
    {
        $told = [];

        foreach ($all as $one) {
            if (count($told) === $most) {
                $told[$most - 1] = new self(...['hasMoreBehind' => true] + get_object_vars($told[$most - 1]));

                break;
            }

            $told[] = $one;
        }

        return $told;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'kind' => $this->kind, 'record_id' => $this->recordId, 'title' => $this->title, 'severity' => $this->severity,
            'since' => $this->since, 'due_on' => $this->dueOn, 'link' => $this->link, 'is_theirs' => $this->isTheirs,
        ];
    }
}
