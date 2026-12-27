<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Connect\Contracts\Call;

/** One question a manifest names, and the only judge of whether a call is it. */
final readonly class Asked
{
    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     * @param  list<string>  $more  words of the query that only turning a page brings in
     * @param  array<string, string>  $headers
     * @param  list<string>  $toldAs  kinds of content this provider names its answers besides the usual ones
     * @param  list<int>  $nothing  numbers of an answer that say there is nothing
     * @param  list<string>  $must  places without which it is no answer
     * @param  array<string, mixed>  $table
     */
    private function __construct(
        public string $of,
        public string $method,
        public ?string $host,
        public string $path,
        public array $query,
        public ?array $body,
        public string $bodyAs,
        public array $headers,
        public array $more,
        public string $answer,
        public array $toldAs,
        public array $nothing,
        public array $must,
        public bool $isBare,
        public bool $isPacked,
        public int $ceiling,
        public ?string $rows,
        public bool $mayMissRows,
        public bool $isOneRow,
        public bool $isAListInOne,
        public array $table,
        public ?string $format,
        public ?string $reading,
        public string $content,
    ) {}

    /**
     * @param  array<string, mixed>  $told
     * @param  array<string, mixed>  $beside  what stands beside the question: `rows`, `must`, `pages`
     */
    public static function read(string $of, array $told, array $beside = []): self
    {
        $pages = (array) ($beside['pages'] ?? []);

        return new self(
            $of,
            strtoupper((string) ($told['method'] ?? 'GET')),
            isset($told['host']) ? (string) $told['host'] : null,
            (string) ($told['path'] ?? ''),
            (array) ($told['query'] ?? []),
            isset($told['body']) ? (array) $told['body'] : null,
            (string) ($told['body_as'] ?? 'json'),
            array_map(strval(...), (array) ($told['headers'] ?? [])),
            array_values(array_filter([...(array) ($pages['words'] ?? []), $pages['param'] ?? null], is_string(...))),
            (string) ($told['answer'] ?? 'json'),
            array_map(strtolower(...), array_map(strval(...), (array) ($told['told_as'] ?? []))),
            array_map(intval(...), (array) ($told['nothing'] ?? [])),
            array_map(strval(...), (array) ($beside['must'] ?? $told['must'] ?? [])),
            (bool) ($told['bare'] ?? false),
            ($told['packed'] ?? null) === 'gzip',
            min(33_554_432, (int) ($told['ceiling'] ?? 8_388_608)),
            isset($beside['rows']) ? (string) $beside['rows'] : null,
            (bool) ($beside['rows_may_miss'] ?? false),
            (bool) ($beside['one_row'] ?? false),
            ($beside['one_row'] ?? false) === 'list',
            (array) ($told['table'] ?? []),
            isset($told['format']) ? (string) $told['format'] : null,
            isset($told['reading']) ? (string) $told['reading'] : null,
            (string) ($told['content'] ?? 'application/json'),
        );
    }

    public function isGraph(): bool
    {
        return preg_match('~/graphql(?:\.json)?$~D', $this->path) === 1;
    }

    /** @return array<string, string> the headers that say which account or which source is meant, before somebody filled them */
    public function headersToFill(): array
    {
        return array_filter($this->headers, static fn (string $one): bool => array_diff(Blanks::in($one), ['once']) !== []);
    }

    /** @return array<string, string> those of the manifest, filled as this call fills them. One whose word is not known is left out */
    public function headersOf(Call $call): array
    {
        return [...array_diff_key($this->headers, $this->headersToFill()), ...$call->headers];
    }

    /**
     * Why this call is not the question the manifest names.
     *
     * @param  array<string, string>  $settings
     */
    public function whyNot(Call $call, array $settings): ?string
    {
        $body = $this->body;
        $given = $call->body;

        if ($this->isGraph() && is_array($body) && is_array($given)) {
            // The text of such a question holds brackets of its own, so it is compared letter by letter.
            if (($body['query'] ?? null) !== ($given['query'] ?? null)) {
                return 'body_not_named';
            }

            unset($body['query'], $given['query']);
        }

        $isFree = $this->isBare && $this->path === '*';

        return match (true) {
            strtoupper($call->method) !== $this->method || ! in_array($this->method, ['GET', 'POST'], true) => 'method_not_named',
            ! ($isFree ? preg_match('~^/[^\s?#\\\\]*$~D', $call->path) === 1 : Blanks::fits($this->path, $call->path, $settings, isPath: true)) => 'path_not_named',
            ! $isFree && ! $this->namesTheQuery($call->query, $settings) => 'query_not_named',
            ($body === null) !== ($given === null) || ($body !== null && ! Blanks::fits($body, $given, $settings)) => 'body_not_named',
            ! Blanks::fits($this->headersToFill(), $call->headers, $settings) => 'header_not_named',
            default => null,
        };
    }

    /**
     * Every word is one the manifest names, and what it says is what the manifest says. Where a provider hands out the
     * question for the next page itself, it may leave words out and never bring one in that is not named.
     *
     * @param  array<string, mixed>  $given
     * @param  array<string, string>  $settings
     */
    private function namesTheQuery(array $given, array $settings): bool
    {
        $turns = array_intersect_key($given, array_flip($this->more));

        if (array_any($turns, static fn (mixed $one): bool => ! is_scalar($one))) {
            return false;
        }

        $rest = array_diff_key($given, $turns);

        return Blanks::fits($turns === [] ? $this->query : array_intersect_key($this->query, $rest), $rest, $settings);
    }
}
