<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Facts;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Intelligence\Told\Lives;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Support\ReadOnce;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Whom a figure believes: whoever was approved for its days, and on every other day the usual ones. Two shops are two
 * shops and both speak. A table somebody brought in speaks where nobody else tells the same; beside a shop it may be the
 * same orders a second time, so it stays outside and the figure says so.
 *
 * Where the books are believed for a fact, what a source tells of it goes on being told as what it is, by the usual ones
 * and never as approved.
 */
final class ApprovedVoices implements SaysWhoSpeaks
{
    private static ?Speaks $asIf = null;

    public function __construct(private readonly Authorities $authorities, private readonly SaysHowFarItIsRead $read) {}

    /**
     * What figures would be if this were decided. Nothing of it is kept.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function asIf(Speaks $decided, Closure $work): mixed
    {
        [$before, self::$asIf] = [self::$asIf, $decided];

        try {
            return ReadOnce::apart('as if '.json_encode($decided, JSON_THROW_ON_ERROR), $work);
        } finally {
            self::$asIf = $before;
        }
    }

    public function of(array $companies, string $fact, string $dataset): array
    {
        $telling = array_values(array_filter($this->read->of($companies, $dataset), static fn (Reach $one): bool => in_array($one->company, $companies, true)));

        if ($telling === []) {
            return [];
        }

        $kinds = ReadOnce::of('the kinds of the sources of '.implode(',', $companies), static fn (): array => DB::table('connect_sources')->whereIn('legal_entity_id', $companies)->pluck('kind', 'id')->all());
        $lives = Lives::of(array_map(static fn (Reach $one): int => $one->source, $telling));
        $windows = ReadOnce::of('who is approved for '.$fact.' of '.implode(',', $companies), fn (): array => $this->authorities->over($companies, $fact, self::$asIf));
        $voices = [];

        foreach ($companies as $company) {
            $its = array_values(array_filter($telling, static fn (Reach $one): bool => $one->company === $company));
            // One of which nothing was read whole yet is believed only where somebody decided it: until then another one may speak.
            $read = array_map(static fn (Reach $one): int => $one->source, array_values(array_filter($its, static fn (Reach $one): bool => ! $one->isNothingYet())));
            $usual = Facts::usual($dataset, array_combine($read, array_map(static fn (int $one): string => (string) ($kinds[$one] ?? ''), $read)), array_filter(array_combine($read, array_map($lives->until(...), $read))));

            foreach ($its === [] ? [] : $windows[$company] as $window) {
                $isDecided = $window->isApproved() && $window->sources !== [];

                foreach ($isDecided ? array_fill_keys($window->sources, null) : $usual as $source => $since) {
                    $from = $since === null || $window->from === null ? $since ?? $window->from : max($since, $window->from);

                    if ($from === null || $window->to === null || $from <= $window->to) {
                        $voices[] = new Voice($company, $source, $from, $window->to, $isDecided, $isDecided ? $window->version : null);
                    }
                }
            }
        }

        return $voices;
    }
}
