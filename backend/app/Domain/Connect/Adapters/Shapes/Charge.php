<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * What a cloud charges for, said in our words beside its own: the kind of cost by the name of the service, and the unit
 * as a code. `service` and `unit` are where the two stand, the first of several that holds something. Where a line has no
 * number of its own, `of` names everything that tells it from its neighbours, and `@what` is short for all of it: one that
 * looked the same as another would take its place, and its amount with it.
 */
final readonly class Charge implements ShapesARow
{
    /**
     * @param  list<string>  $service  names with points between them for what stands deeper
     * @param  list<string>  $unit
     * @param  list<string>  $of
     */
    public function __construct(private array $service, private array $unit = [], private array $of = []) {}

    public function shape(string $dataset, array $told): array
    {
        $service = self::first($told, $this->service);
        $unit = self::first($told, $this->unit);
        $told['@category'] = $service === null ? 'other' : ByName::of($service);
        $told['@unit'] = $unit === null ? null : self::code($unit);

        if ($this->of !== []) {
            $told['@what'] = substr(hash('sha256', implode("\x1f", array_map(static fn (string $place): string => (string) self::first($told, [$place]), $this->of))), 0, 24);
        }

        return [$told];
    }

    public static function code(string $said): ?string
    {
        $code = trim((string) preg_replace('/[^a-z0-9_.:-]+/', '_', strtolower($said)), '_');

        return $code === '' ? null : mb_substr($code, 0, 60);
    }

    /**
     * @param  array<array-key, mixed>  $told
     * @param  list<string>  $places
     */
    private static function first(array $told, array $places): ?string
    {
        foreach ($places as $place) {
            $at = $told;

            foreach (explode('.', $place) as $name) {
                $at = is_array($at) ? $at[$name] ?? null : null;
            }

            if (is_scalar($at) && trim((string) $at) !== '') {
                return (string) $at;
            }
        }

        return null;
    }
}
