<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceQualityRule;
use Illuminate\Support\Facades\DB;

/**
 * What an office asks of its results. The platform has a floor for each kind of work; an office may ask for more, for
 * a department or for a kind of work, and never for less. Every change is a new version with its reason.
 */
final readonly class QualityRules
{
    /** What holds where nobody said anything. @var array<string, mixed> */
    public const LEAST_COUNTED = 20;

    public const DEFAULT = [
        'look' => ['routine' => 'checks', 'moderate' => 'reviewer', 'sensitive' => 'person'],
        'sample' => ['routine' => 5, 'moderate' => 15, 'sensitive' => 25],
        'least_sample' => self::LEAST_COUNTED, 'books_days' => 3, 'public_days' => 180, 'kinds' => [], 'departments' => [],
    ];

    /** The law and money ask for more, whatever an office says. @var array<string, array<string, string>> */
    private const FLOOR = [
        KindOfWork::LAW => ['routine' => 'reviewer', 'moderate' => 'person', 'sensitive' => 'qualified'],
        KindOfWork::FINANCE => ['routine' => 'checks', 'moderate' => 'reviewer', 'sensitive' => 'person'],
    ];

    /** The least and the most of each number. @var array<string, array{0: int, 1: int}> */
    public const BOUNDS = ['least_sample' => [10, 200], 'books_days' => [1, 14], 'public_days' => [7, 365]];

    /** Of a hundred: less than this is no sample at all. @var array<string, int> */
    public const LEAST_DRAWN = ['routine' => 2, 'moderate' => 5, 'sensitive' => 10];

    public function __construct(private OfficeTrail $trail) {}

    public function for(WorkforceOffice $office, string $kind = KindOfWork::OTHER, ?string $department = null): Rule
    {
        // Asked for one employee after the other: within one answer it is one rule.
        [$number, $body] = ReadOnce::of('quality rule of the office '.$office->id, fn (): array => $this->held($office));
        $look = $body['look'];
        $sample = $body['sample'];

        foreach ([self::DEFAULT['look'], self::FLOOR[$kind] ?? [], $body['kinds'][$kind]['look'] ?? [], $body['departments'][$department]['look'] ?? []] as $more) {
            foreach ($more as $risk => $asks) {
                $look[$risk] = WhoLooks::stricter($look[$risk], $asks);
            }
        }

        foreach ([$body['kinds'][$kind]['sample'] ?? [], $body['departments'][$department]['sample'] ?? []] as $more) {
            foreach ($more as $risk => $drawn) {
                $sample[$risk] = max($sample[$risk], (int) $drawn);
            }
        }

        return new Rule($look, $sample, (int) $body['least_sample'], (int) $body['books_days'], (int) $body['public_days'], $number);
    }

    /** @return array{0: int, 1: array<string, mixed>} its number, nought where it is the one of the platform, and all of it */
    public function held(WorkforceOffice $office): array
    {
        $last = WorkforceQualityRule::query()->where('office_id', $office->id)->orderByDesc('number')->first();

        return [$last->number ?? 0, self::whole($last->body ?? [])];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string> what stood in the way
     */
    public function change(WorkforceOffice $office, array $body, string $why, User $by, int $seen): array
    {
        $body = self::whole($body);
        $problems = [
            ...array_keys(array_filter(['not_yours_to_change' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office), 'say_why' => trim($why) === ''])),
            ...self::problems($body),
        ];

        return $problems !== [] ? $problems : DB::transaction(function () use ($office, $body, $why, $by, $seen): array {
            WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->firstOrFail();
            [$number, $before] = $this->held($office);

            if ($number !== $seen) {
                return ['changed_meanwhile'];
            }

            if ($before === $body) {
                return ['nothing_changed'];
            }

            $made = WorkforceQualityRule::query()->create(['office_id' => $office->id, 'number' => $number + 1, 'body' => $body, 'why' => trim($why), 'made_by' => $by->id]);
            $this->trail->write('workforce.quality_rules.changed', $office, $made, $by, ['number' => ['before' => $number, 'after' => $number + 1], ...self::between($before, $body)]);

            return [];
        });
    }

    /** @return list<string> */
    public static function problems(array $body): array
    {
        $risks = ['routine', 'moderate', 'sensitive'];
        $parts = [$body, ...array_values($body['kinds']), ...array_values($body['departments'])];
        $known = static fn (array $given, array $of): bool => array_diff(array_keys($given), $of) === [];

        return array_keys(array_filter([
            'rule_has_an_unknown_part' => ! $known($body, array_keys(self::DEFAULT)) || ! $known($body['kinds'], KindOfWork::ALL) || ! $known($body['departments'], array_keys(TemplateCatalogue::DEPARTMENTS))
                || array_any([...array_values($body['kinds']), ...array_values($body['departments'])], static fn (mixed $one): bool => ! is_array($one) || ! $known($one, ['look', 'sample'])),
            'look_is_not_known' => array_any($parts, static fn (array $one): bool => ! $known($one['look'] ?? [], $risks) || array_diff($one['look'] ?? [], WhoLooks::LEVELS) !== []),
            'less_than_the_least' => array_any($parts, static fn (array $one): bool => array_any($one['look'] ?? [], static fn (string $asks, string $risk): bool => WhoLooks::stricter($asks, self::DEFAULT['look'][$risk] ?? 'checks') !== $asks)
                || array_any($one['sample'] ?? [], static fn (mixed $drawn, string $risk): bool => ! is_int($drawn) || $drawn < (self::LEAST_DRAWN[$risk] ?? 0) || $drawn > 100)),
            'less_than_the_least_of_a_kind' => array_any($body['kinds'], static fn (mixed $one, string $kind): bool => array_any($one['look'] ?? [], static fn (string $asks, string $risk): bool => WhoLooks::stricter($asks, self::FLOOR[$kind][$risk] ?? 'checks') !== $asks)),
            'number_out_of_bounds' => array_any(self::BOUNDS, static fn (array $of, string $key): bool => ! is_int($body[$key]) || $body[$key] < $of[0] || $body[$key] > $of[1]),
        ]));
    }

    /** @return array<string, mixed> */
    private static function whole(array $body): array
    {
        $whole = array_replace(self::DEFAULT, $body);
        $whole['look'] = array_replace(self::DEFAULT['look'], $whole['look']);
        $whole['sample'] = array_replace(self::DEFAULT['sample'], $whole['sample']);

        return $whole;
    }

    /** @return array<string, array{before: mixed, after: mixed}> */
    private static function between(array $before, array $after): array
    {
        $changed = [];

        foreach (['least_sample', 'books_days', 'public_days'] as $key) {
            $before[$key] === $after[$key] || $changed[$key] = ['before' => $before[$key], 'after' => $after[$key]];
        }

        return $changed;
    }
}
