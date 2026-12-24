<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Worded;
use App\Jobs\CheckLegalSource;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reading a source because somebody asks, beside the hours at which every source is looked at.
 *
 * It opens nothing. The leave to read the source, the server's own list of addresses, the fetcher and the
 * queue are those of the scheduled look. What it adds is that whoever asks is told at once why nothing
 * would come of it, where a scheduled look only leaves a row behind.
 */
final readonly class ReadOnRequest
{
    public const ASKED = 'legal.source.read_asked';

    /** Between two readings of one source, whoever asks. An authority's site is not ours to press. */
    public const MINUTES_BETWEEN = 2;

    /** Asked for this long ago and still not read, it is not coming. */
    private const GIVEN_UP_AFTER_MINUTES = 30;

    public const UNDER_WAY = 'under_way';

    public const NOT_TAKEN_UP = 'not_taken_up';

    public function __construct(private AuditLogger $audit) {}

    /** @return list<string> what stands in the way, or nothing where it was asked for */
    public function ask(LegalSource $source, User $by): array
    {
        $why = self::whyNot($source) ?? self::whyNotYet($source);

        if ($why !== null) {
            return [$why];
        }

        // Together, so that a queue nobody can reach leaves no source that says it is being read.
        DB::transaction(function () use ($source, $by): void {
            $source->forceFill(['read_asked_at' => now(), 'read_asked_by' => $by->id])->save();
            // The host and not the address: a path can carry more than a place.
            $this->audit->log(self::ASKED, $source, [], ['fetch_host' => $source->fetch_host], $by);
            CheckLegalSource::dispatch((int) $source->id);
        });

        return [];
    }

    /** What keeps this source from being read at all, by the first thing somebody would have to settle. */
    public static function whyNot(LegalSource $source): ?string
    {
        return match (true) {
            $source->access() === LegalSource::WITH_CREDENTIALS => 'needs_credentials',
            $source->url === null || $source->fetch_host === null => 'no_host_to_fetch',
            ! $source->fetch_allowed && ! ObservedReading::watches($source) => 'nobody_allowed_its_reading',
            ! SourceFetcher::mayReach($source->fetch_host) => 'the_server_may_not_reach_it',
            default => null,
        };
    }

    /**
     * How it stands with being read, for the page of the source.
     *
     * @return array<string, mixed>
     */
    public static function standing(LegalSource $source): array
    {
        $why = self::whyNot($source);
        $state = self::stateOf($source);

        return [
            'why_not' => $why === null ? null : Refusal::explain([$why])[0],
            'is_under_way' => $state === self::UNDER_WAY,
            // Said only while it is still to come, or never came.
            'asked' => $state === null ? null : [
                ...Worded::of('reading_asked', $state),
                'at' => $source->read_asked_at?->toIso8601String(),
                'by' => $source->readingAsker?->name,
            ],
        ];
    }

    private static function whyNotYet(LegalSource $source): ?string
    {
        return match (true) {
            self::stateOf($source) === self::UNDER_WAY => 'it_is_being_read',
            $source->last_checked_at?->greaterThan(now()->subMinutes(self::MINUTES_BETWEEN)) === true => 'it_was_just_read',
            default => null,
        };
    }

    private static function stateOf(LegalSource $source): ?string
    {
        $asked = $source->read_asked_at;

        if ($asked === null || $source->last_checked_at?->greaterThanOrEqualTo($asked) === true) {
            return null;
        }

        return $asked->greaterThan(now()->subMinutes(self::GIVEN_UP_AFTER_MINUTES)) ? self::UNDER_WAY : self::NOT_TAKEN_UP;
    }
}
