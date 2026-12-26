<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Models\LegalEntity;
use Closure;

/** Every source there is, asked together. */
final readonly class Sources
{
    /** @param  Closure(): iterable<Source>  $all */
    public function __construct(private Closure $all) {}

    /** @param  list<string>  $words */
    public function ask(ActingFor $acting, array $words, string $today, int $atMost = 8): SourceAsk
    {
        // The companies are those of the office in scope; the scope of the entity answers for each.
        $companies = LegalEntity::query()->whereKey($acting->office->companyIds())->orderBy('id')->get()->all();

        return new SourceAsk($acting, $companies, $words, $today, $atMost);
    }

    /**
     * @param  (Closure(string): bool)|null  $among  which of them, by their keys; null for all
     * @return list<Known>
     */
    public function find(SourceAsk $ask, ?Closure $among = null): array
    {
        $found = [];

        foreach ($ask->words === [] ? [] : ($this->all)() as $source) {
            // One source is one question: who is asking is looked up once for it, and again for the next one.
            $found = $among !== null && ! $among($source->key()) ? $found : [...$found, ...array_slice(ReadOnce::during(static fn (): array => $source->find($ask)), 0, $ask->atMost)];
        }

        return $found;
    }

    public function named(string $key): ?Source
    {
        foreach (($this->all)() as $source) {
            if ($source->key() === $key) {
                return $source;
            }
        }

        return null;
    }
}
