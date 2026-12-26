<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use LogicException;

/** All who hear, by name. */
final class Hearers
{
    /** @var array<string, Hears>|null */
    private ?array $all = null;

    /** @param  iterable<Hears>  $tagged */
    public function __construct(private readonly iterable $tagged) {}

    /** @return array<string, Hears> */
    public function all(): array
    {
        if ($this->all === null) {
            $all = [];

            foreach ($this->tagged as $one) {
                if (isset($all[$one->key()])) {
                    throw new LogicException("Two of those who hear are called {$one->key()}.");
                }

                $all[$one->key()] = $one;
            }

            $this->all = $all;
        }

        return $this->all;
    }

    public function find(string $key): ?Hears
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, list<string>> who hears of each of these types, asked inside the company */
    public function of(array $types): array
    {
        $kinds = array_map(static fn (Hears $one): array => $one->kinds(), $this->all());

        return array_combine($types, array_map(static fn (string $type): array => array_keys(array_filter($kinds, static fn (array $its): bool => in_array($type, $its, true))), $types));
    }
}
