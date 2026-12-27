<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Fabric\Authority\UsualOnes;
use App\Domain\Fabric\Authority\WhichHolds;
use App\Domain\Intelligence\Told\Lives;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Whom a figure believes: whoever was approved for its days, and on every other day the usual ones. Two shops are two
 * shops and both speak. A table somebody brought in speaks where nobody else tells the same; beside a shop it may be the
 * same orders a second time, so it stays outside and the figure says so.
 *
 * Whoever came after a decision, or after a period was closed, is not counted on those days and is named with the voice.
 *
 * Where the books are believed for a fact, what a source tells of it goes on being told as what it is, by the usual ones
 * and never as approved.
 */
final class ApprovedVoices implements SaysWhoSpeaks
{
    private static ?Speaks $asIf = null;

    public function __construct(private readonly Authorities $authorities, private readonly UsualOnes $usual, private readonly SaysHowFarItIsRead $read) {}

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
        $windows = ReadOnce::of('who is approved for '.$fact.' of '.implode(',', $companies), fn (): array => $this->authorities->decided($companies, $fact, self::$asIf));
        $voices = [];

        foreach ($companies as $company) {
            $its = array_values(array_filter($telling, static fn (Reach $one): bool => $one->company === $company));
            // One of which nothing was read whole yet is believed only where somebody decided it: until then another one may speak.
            $read = array_filter($its, static fn (Reach $one): bool => ! $one->isNothingYet());
            $since = array_column(array_map(static fn (Reach $one): array => [$one->source, max($one->from, $lives->since($one->source) ?? '')], $read), 1, 0);
            $usual = $this->usual->of($company, $fact, $dataset, array_map(strval(...), array_replace($since, array_intersect_key($kinds, $since))), $since, array_filter(array_map($lives->until(...), array_combine(array_keys($since), array_keys($since)))));

            foreach ($its === [] ? [] : $windows[$company] as $window) {
                $isDecided = $window->isApproved() && $window->sources !== [];

                foreach ($isDecided ? $this->approved($window, $dataset, array_keys($since)) : $usual as $one) {
                    [$from, $to] = [WhichHolds::later($one['from'], $window->from), WhichHolds::earlier($one['to'], $window->to)];

                    if ($from === null || $to === null || $from <= $to) {
                        $voices[] = new Voice($company, $one['source'], $from, $to, $isDecided, $isDecided ? $window->version : null, $one['later']);
                    }
                }
            }
        }

        return $voices;
    }

    /**
     * @param  list<int>  $telling
     * @return list<array{source: int, from: ?string, to: ?string, later: list<int>}>
     */
    private function approved(Speaks $window, string $dataset, array $telling): array
    {
        $beside = array_values(array_diff($telling, $window->sources));
        $at = $window->approvedAt === null || $beside === [] ? null : CarbonImmutable::parse($window->approvedAt)->utc()->format('Y-m-d H:i:s.u');
        $since = $at === null ? [] : UsualOnes::since($window->company, $dataset);
        $later = $at === null ? [] : array_values(array_filter($beside, static fn (int $one): bool => ($since[$one] ?? '') > $at));

        return array_map(static fn (int $one): array => ['source' => $one, 'from' => null, 'to' => null, 'later' => $later], $window->sources);
    }
}
