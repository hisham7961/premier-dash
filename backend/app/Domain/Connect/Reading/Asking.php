<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Way\Destinations;
use App\Models\ConnectAccount;

/** Fills a question of the manifest. The gate holds the outcome to the same manifest again before anything leaves. */
final readonly class Asking
{
    /** @param  array<string, string>  $settings */
    public function __construct(private Manifest $manifest, private array $settings) {}

    public static function for(ConnectAccount $account, Manifest $manifest): self
    {
        return new self($manifest, Destinations::settings($account, $manifest));
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * @param  array<string, scalar|null>  $words  `since`, `source`, `cursor` and what else the reader knows
     * @param  array<string, scalar>|null  $turned  the whole query, where the provider handed out that of the next page
     * @param  array<string, scalar|null>  $more  words the pages add to the query
     */
    public function call(Asked $asked, array $words = [], ?array $turned = null, array $more = []): Call
    {
        $words += $this->settings;
        $graph = $asked->isGraph() ? ($asked->body['query'] ?? null) : null;
        $body = $asked->body === null ? null : Blanks::fill($graph === null ? $asked->body : array_diff_key($asked->body, ['query' => 1]), $words);

        return new Call(
            $asked->of, $asked->method, $this->manifest->hostsFor($this->settings)[$asked->host ?? $this->manifest->hosts[0]] ?? '',
            Blanks::path($asked->path, $words),
            $turned ?? [...Blanks::fill($asked->query, $words), ...array_filter($more, static fn (mixed $one): bool => $one !== null)],
            $graph === null ? $body : ['query' => $graph] + $body,
            $asked->ceiling,
            headers: Blanks::fill($asked->headersToFill(), $words),
        );
    }
}
