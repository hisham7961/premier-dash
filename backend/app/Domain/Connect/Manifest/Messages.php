<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

/**
 * What a manifest says of the messages a provider sends: how they are signed, which number and which kind they carry, and
 * which row of which dataset each kind means.
 *
 * A name with a hyphen in it is a header, every other one a place in the body. Only what is signed is believed, so
 * whatever stands in a header beside the signature decides at most what is read again at the source.
 */
final readonly class Messages
{
    public const OURS = 'ours';

    public const THEIRS = 'theirs';

    /**
     * @param  string  $kind  `hmac_sha256`, `hmac_sha512`, `hmac_sha1`, or `token`: the secret itself in the header
     * @param  string  $before  what stands before the signature in its header
     * @param  ?array{moment: ?string, mark: string}  $parts  where the header is a list such as `t=…,v1=…`: the names in it
     * @param  bool  $isTheMomentSigned  whether the signature is over the moment too
     * @param  ?string  $moment  the header with the moment of sending
     * @param  string  $once  its own number at the provider
     * @param  string  $of  which kind of message it is
     * @param  array<string, array{dataset: string, key: string, row: string}>  $means  by the word of the provider
     * @param  ?string  $source  where the number of the store or account it is about stands
     * @param  ?string  $host  what stands there instead where the provider names it by its address: that of this account
     * @param  bool  $takes  whether the message is the whole row; otherwise the row is read again at the source
     * @param  string  $secret  `ours` is made here and entered at the provider, `theirs` is shown there and entered here
     * @param  array{en: string, ar: string}  $how
     */
    private function __construct(
        public string $kind,
        public string $header,
        public string $before,
        public ?array $parts,
        public bool $isTheMomentSigned,
        public string $as,
        public ?string $moment,
        public int $within,
        public string $once,
        public string $of,
        public array $means,
        public ?string $source,
        public ?string $host,
        public bool $takes,
        public string $secret,
        public array $how,
    ) {}

    /** @param  array<string, string>  $settings  of the account whose messages they are */
    public static function of(Manifest $manifest, array $settings = []): ?self
    {
        $told = $manifest->told['messages'] ?? null;

        if ($told === null) {
            return null;
        }

        $signed = $told['signed'];

        return new self(
            $signed['kind'], $signed['header'], $signed['before'] ?? '', isset($signed['parts']) ? ['moment' => $signed['parts']['moment'] ?? null, 'mark' => $signed['parts']['mark']] : null,
            ($signed['over'] ?? 'body') === 't.body', $signed['as'] ?? 'hex', $signed['moment'] ?? null, (int) ($signed['within_minutes'] ?? 5) * 60,
            $told['once'], $told['kind'], array_map(static fn (array $one): array => ['dataset' => $one[0], 'key' => $one[1], 'row' => $one[2] ?? ''], $told['means'] ?? []),
            ((array) ($told['source'] ?? null))[0] ?? null, is_array($told['source'] ?? null) && $settings !== [] ? Blanks::host($told['source'][1], $settings) : null, (bool) ($told['takes'] ?? false), $told['secrets'] ?? self::OURS, $told['how'],
        );
    }

    public static function isAHeader(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9]+(-[A-Za-z0-9]+)+$/D', $name) === 1;
    }

    /** Whether it says when it was sent. */
    public function tellsAMoment(): bool
    {
        return $this->moment !== null || ($this->parts['moment'] ?? null) !== null;
    }
}
