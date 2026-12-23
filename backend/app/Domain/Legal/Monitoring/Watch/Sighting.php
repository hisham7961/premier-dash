<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

/** One thing a look found. Records by kind and id, and never a figure or a name. */
final readonly class Sighting
{
    /** How many records are listed. The count is of all of them. */
    public const LISTED = 200;

    /**
     * @param  list<array{kind: string, id: int|string, ...}>  $about  what else is said of one never makes it another
     * @param  int|null  $companyId  whose books it is in, or null for a matter of the whole entity
     * @param  list<string>  $needs  what a reader has to hold, besides the compliance centre, to be told
     * @param  list<int>  $needsCompanies  the companies whose books were added together to see it, every
     *                                     one of which a reader has to hold to be told
     * @param  bool  $lasts  whether it goes on being true until somebody acts. Such a thing is new only
     *                       when the look before did not see it; an event is new by being one.
     */
    public function __construct(
        public string $code,
        public array $about,
        public ?int $companyId = null,
        public array $needs = [],
        public ?string $link = null,
        public bool $lasts = true,
        public ?int $howMany = null,
        public array $needsCompanies = [],
    ) {}

    public function count(): int
    {
        return $this->howMany ?? count($this->about);
    }

    /**
     * @param  iterable<int|string>  $ids
     * @return list<array{kind: string, id: int|string}>
     */
    public static function records(string $kind, iterable $ids): array
    {
        $about = [];

        foreach ($ids as $id) {
            $about[] = ['kind' => $kind, 'id' => is_numeric($id) ? (int) $id : $id];
        }

        return $about;
    }
}
