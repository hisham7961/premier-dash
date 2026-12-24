<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * What each company's tax comes to and how ready it is for an audit, kept between requests.
 *
 * Both are worked out of a year of books and take seconds for a whole business. Each company's own part is
 * kept under everything it rests on, {@see RestsOn}, so it is another part as soon as any of that changes.
 * What is said about several companies together is added up again each time out of their parts.
 *
 * This is the one door to them: whoever shows either figure beside another asks here and not the engine,
 * and says with it when it was worked out.
 */
final readonly class KeptParts
{
    /** No part is told for longer, whatever says that nothing changed. */
    public const SECONDS = 600;

    private const TAX = 'tax';

    private const READINESS = 'readiness';

    public function __construct(
        private TaxInScope $tax,
        private ReadinessForAudit $readiness,
        private RestsOn $rests,
        private LegalEntityContext $entities,
    ) {}

    /** @return array{period: array{key: string, from: string, to: string}, estimated: Metric, recorded: Metric, companies: array<int, array{estimated: Metric, recorded: Metric}>, worked_out_at: ?string} */
    public function tax(TowerScope $scope): array
    {
        [$companies, $at] = $this->kept(
            self::TAX, $scope,
            fn (LegalEntity $entity): array => $this->tax->twoOf($entity, $scope),
            static fn (array $two): array => array_map(static fn (Metric $one): array => $one->toKept(), $two),
            static fn (array $two): array => array_map(Metric::fromKept(...), $two),
        );

        return self::dated($this->tax->of($scope, $companies), $at);
    }

    /** @return array{figure: Metric, companies: array<int, Metric>, worked_out_at: ?string} */
    public function readiness(TowerScope $scope): array
    {
        [$companies, $at] = $this->kept(
            self::READINESS, $scope,
            fn (LegalEntity $entity): array => $this->readiness->ofOne($entity, $scope),
        );

        return self::dated($this->readiness->of($scope, $companies), $at);
    }

    /**
     * When the oldest part of an answer was worked out, on the answer and on each of its figures.
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function dated(array $answer, ?string $at): array
    {
        return [
            ...array_map(static fn (mixed $said): mixed => $said instanceof Metric ? $said->withMeta(['worked_out_at' => $at]) : $said, $answer),
            'worked_out_at' => $at,
        ];
    }

    /**
     * @template T of array
     *
     * @param  Closure(LegalEntity): T  $workOut
     * @param  (Closure(T): array<mixed>)|null  $pack
     * @param  (Closure(array<mixed>): T)|null  $unpack
     * @return array{0: array<int, T>, 1: ?string} by company, and when the oldest of them was worked out
     */
    private function kept(string $part, TowerScope $scope, Closure $workOut, ?Closure $pack = null, ?Closure $unpack = null): array
    {
        // Read before anything is worked out: what changes meanwhile makes the next reader ask again.
        $view = hash('sha256', $this->entities->cacheFingerprint());
        $keys = array_map(static fn (string $rests): string => implode(':', ['legal-kept', $part, $view, $rests]), $this->rests->of($scope));
        $held = $keys === [] ? [] : Cache::many(array_values($keys));
        [$parts, $new, $at] = [[], [], []];

        foreach ($scope->entities as $id => $entity) {
            $id = (int) $id;
            $known = $held[$keys[$id]] ?? null;

            if (is_array($known) && isset($known['at'], $known['part'])) {
                try {
                    $parts[$id] = $unpack === null ? $known['part'] : $unpack($known['part']);
                    $at[] = (string) $known['at'];

                    continue;
                } catch (Throwable) {
                    // Kept by another release in another shape: nothing is told from it.
                }
            }

            $now = CarbonImmutable::now()->toIso8601String();
            $parts[$id] = $workOut($entity);
            $at[] = $now;
            $plain = $pack === null ? $parts[$id] : $pack($parts[$id]);

            if (self::isPlain($plain)) {
                $new[$keys[$id]] = ['at' => $now, 'part' => $plain];
            }
        }

        if ($new !== []) {
            Cache::putMany($new, self::SECONDS);
        }

        return [$parts, $at === [] ? null : min($at)];
    }

    /** Only plain data comes out of what is kept as it went in. */
    private static function isPlain(mixed $value): bool
    {
        return is_array($value) ? array_all($value, self::isPlain(...)) : $value === null || is_scalar($value);
    }
}
