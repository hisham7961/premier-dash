<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Call;

/** A call as it goes over the line, written one way, so that a signature over it is a signature over what is sent. */
final class Written
{
    /** @param  array<string, mixed>  $query */
    public static function query(array $query): string
    {
        $pairs = [];

        foreach ($query as $name => $value) {
            foreach (is_array($value) ? $value : [$value] as $one) {
                if ($one !== null) {
                    $pairs[] = rawurlencode((string) $name).'='.rawurlencode(is_bool($one) ? ($one ? 'true' : 'false') : (string) $one);
                }
            }
        }

        return implode('&', $pairs);
    }

    /** @param  array<string, mixed>  $more  what a signature adds */
    public static function address(Call $call, array $more = []): string
    {
        $query = self::query($call->query + $more);

        return 'https://'.$call->host.$call->path.($query === '' ? '' : '?'.$query);
    }

    /** @param  array<array-key, mixed>|null  $body */
    public static function body(?array $body, string $as = 'json'): string
    {
        return match (true) {
            $body === null => '',
            $as === 'form' => self::query($body),
            default => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
