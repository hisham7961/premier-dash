<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\Metric;
use JsonSerializable;

/**
 * One group of the answer: what it is, and every figure measured over it.
 */
final class ResultRow implements JsonSerializable
{
    /**
     * @param  array<string, scalar|null>  $keys  Dimension id to the group's key.
     * @param  array<string, string|null>  $labels  Dimension id to the group's readable name.
     * @param  array<string, Metric>  $metrics
     */
    public function __construct(
        public readonly array $keys,
        public readonly array $labels,
        public readonly ?string $bucket,
        public readonly array $metrics,
    ) {}

    /** The identity of this group, used to merge contributions from several fact sources. */
    public function fingerprint(): string
    {
        return self::makeFingerprint($this->keys, $this->bucket);
    }

    /** @param array<string, scalar|null> $keys */
    public static function makeFingerprint(array $keys, ?string $bucket): string
    {
        ksort($keys);

        return ($bucket ?? '-').'|'.implode('|', array_map(
            static fn ($value): string => $value === null ? "\0" : (string) $value,
            $keys,
        ));
    }

    public function withMetrics(array $metrics): self
    {
        return new self($this->keys, $this->labels, $this->bucket, $metrics);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = ['metrics' => $this->metrics];

        if ($this->bucket !== null) {
            $payload['bucket'] = $this->bucket;
        }

        if ($this->keys !== []) {
            $payload['keys'] = $this->keys;
            $payload['labels'] = $this->labels;
        }

        return $payload;
    }
}
