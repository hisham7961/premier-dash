<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Connect\Manifest\Messages;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Reading\Exact;
use JsonException;

/** What a message says, read only after its signature was good: places the manifest names, and nothing else of it. */
final readonly class Told
{
    /**
     * @param  array<array-key, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function __construct(private array $body, private array $headers) {}

    /** @param  array<string, string>  $headers  by name in small letters */
    public static function read(string $body, array $headers = []): ?self
    {
        try {
            $told = Exact::json($body);
        } catch (JsonException) {
            return null;
        }

        return is_array($told) ? new self($told, $headers) : null;
    }

    /** A plain word at a header or a place, or null. */
    public function word(string $at): ?string
    {
        $word = Messages::isAHeader($at) ? ($this->headers[strtolower($at)] ?? null) : $this->at($at);

        return is_string($word) || is_int($word) ? (trim((string) $word) === '' ? null : trim((string) $word)) : null;
    }

    public function at(string $place): mixed
    {
        return $place === '' ? $this->body : Place::read($place)->in($this->body, [], $this->body)[1];
    }
}
