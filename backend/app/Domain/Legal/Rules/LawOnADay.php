<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use Illuminate\Support\Collection;

/**
 * One subject of one place's law on one day: the version that governed it, or why there is none.
 *
 * The one reading every page and every lookup goes through. A day before the law on record is not
 * answered with the earliest version, and a day after a version was withdrawn is not answered with
 * the one before it: both would hand somebody a law that was not the law.
 */
final readonly class LawOnADay
{
    /** Nobody has recorded anything about the subject. */
    public const NOTHING = 'nothing';

    public const IN_FORCE = 'in_force';

    /** Approved, and it applies from a day still to come. */
    public const STARTS_LATER = 'starts_later';

    /** Its last version was withdrawn or came to its end, and nothing took its place. */
    public const NO_LONGER = 'no_longer';

    public const REVIEWED = 'reviewed';

    public const VERIFIED = 'verified';

    public const DRAFTED = 'drafted';

    public const RESEARCHED = 'researched';

    /** Somebody looked, and the law could not be obtained. */
    public const UNAVAILABLE = 'unavailable';

    /** Somebody looked, and it is written in a way this platform cannot hold. */
    public const UNSUPPORTED = 'unsupported';

    /**
     * @param  ?CountryPackVersion  $version  the version that governed the day, and never a stand-in for one
     * @param  ?CountryPackVersion  $nearest  where none did: the next to start, or the last there was
     */
    private function __construct(
        public string $standing,
        public ?CountryPackVersion $version = null,
        public ?CountryPackVersion $nearest = null,
    ) {}

    /** Packs made to try the software out hold no law, so they are never an answer. */
    public static function about(int $jurisdictionId, string $topic, string $date): self
    {
        return self::of(CountryPack::query()->real()
            ->where('jurisdiction_id', $jurisdictionId)
            ->where('topic', $topic)
            ->with('versions')
            ->first(), $date);
    }

    public static function of(?CountryPack $pack, string $date): self
    {
        $versions = $pack === null ? new Collection : $pack->versions->sortBy('id')->values();
        $approved = $versions->filter(static fn (CountryPackVersion $version): bool => $version->isReadable());
        $last = self::lastWordOn($approved, $date);

        if ($last !== null) {
            return $last->wasWithdrawn() ? new self(self::NO_LONGER, nearest: $last) : new self(self::IN_FORCE, $last);
        }

        $later = $approved
            ->filter(static fn (CountryPackVersion $version): bool => $version->isActive() && $version->effective_from?->toDateString() > $date)
            ->first();

        if ($later !== null) {
            return new self(self::STARTS_LATER, nearest: $later);
        }

        if ($approved->isNotEmpty()) {
            return new self(self::NO_LONGER, nearest: $approved->last());
        }

        $open = $versions->last();

        return new self(match ($open?->status) {
            null => self::NOTHING,
            CountryPackVersion::DRAFT => self::DRAFTED,
            default => (string) $open->status,
        });
    }

    public function isInForce(): bool
    {
        return $this->version !== null;
    }

    /** What a figure that needed this law says instead, or null where the law is here. */
    public function whyNot(): ?Metric
    {
        return $this->isInForce() ? null : Metric::unavailable(Unavailable::NO_LEGAL_COVERAGE, ['standing' => $this->standing]);
    }

    /**
     * Of the approved versions whose days cover this one, the one no later version took over from.
     *
     * A version replaced by one that starts next year still governs this year. A version somebody
     * withdrew governs nothing and still took over from the one before it.
     *
     * @param  Collection<int, CountryPackVersion>  $approved
     */
    private static function lastWordOn(Collection $approved, string $date): ?CountryPackVersion
    {
        $speaking = $approved->filter(static fn (CountryPackVersion $version): bool => $version->spokeOn($date))->keyBy('id');
        $links = $approved->pluck('superseded_by_id', 'id');

        return $speaking->first(static function (CountryPackVersion $version) use ($speaking, $links): bool {
            $seen = [];

            for ($next = $links[$version->id] ?? null; $next !== null && ! isset($seen[$next]); $next = $links[$next] ?? null) {
                if ($speaking->has($next)) {
                    return false;
                }

                $seen[$next] = true;
            }

            return true;
        });
    }
}
