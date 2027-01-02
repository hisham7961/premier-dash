<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * That a figure is nowhere in an answer.
 *
 * The ids of a run go on from one test to the next, so in a long run one of them spells any short figure
 * by chance, and a test that passes alone fails beside the others. No figure is given under the name of an
 * id, in the address of a page or of a person, in the name `TestCase` gives a person it makes up or inside a
 * fingerprint, so those are left out and the rest is searched whole.
 */
trait LooksForAFigure
{
    protected static function assertFigureNowhere(string $figure, mixed $answer, string $message = ''): void
    {
        self::assertStringNotContainsString($figure, self::withoutRecordNumbers($answer), $message);
    }

    /** An answer as text, without the numbers its records are told apart by. */
    protected static function withoutRecordNumbers(mixed $answer): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;
        $given = is_string($answer) ? $answer : json_encode($answer, $flags);
        $read = json_decode($given, true, flags: JSON_BIGINT_AS_STRING);

        return is_array($read) ? json_encode(self::leftToSearch($read), $flags) : $given;
    }

    private static function leftToSearch(mixed $value, string $under = ''): mixed
    {
        if (is_array($value)) {
            $left = [];

            foreach ($value as $key => $one) {
                // A map may be kept by id, and those are its keys.
                is_int($key) ? $left[] = self::leftToSearch($one, $under) : $left[$key] = self::leftToSearch($one, $key);
            }

            return $left;
        }

        if (preg_match('/(^|_)ids?$/', $under) === 1) {
            return null;
        }

        return is_string($value) ? self::textToSearch($value) : $value;
    }

    private static function textToSearch(string $text): mixed
    {
        // A column of JSON comes out of a table as the text of it.
        $read = in_array($text[0] ?? '', ['{', '['], true) ? json_decode($text, true) : null;

        return match (true) {
            is_array($read) => self::leftToSearch($read),
            preg_match('/^[0-9a-f]{32,128}$|^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $text) === 1 => null,
            // The seal on an entry of the audit trail: two ids and a fingerprint.
            preg_match('#^\d*/\d*/[^/:\s]+:[0-9a-f]{64}$#', $text) === 1 => null,
            // A matter of the towers has its kind before its number in its address: `/alerts/enterprise.account-12`.
            preg_match('#^(/|https?://)\S*$#', $text) === 1 => preg_replace('#(?<=[/=])((?:[a-z_]+\.[a-z_]+-)?)\d+(?=[/?&\#]|$)#', '$1', $text),
            preg_match('/^[a-z_]+[:#]\d+$/', $text) === 1 => preg_replace('/\d+$/', '', $text),
            // A row of the towers: the kind of what it is about, the number of that and the number of its company.
            preg_match('/^[a-z_]+\.[a-z_]+:\d+-\d+$/', $text) === 1 => preg_replace('/\d+-\d+$/', '', $text),
            // The people a test makes up are counted on as well, in their address and in their name.
            default => preg_replace(['/[\w.+-]+@[\w-]+(\.[\w-]+)+/', '/\bTest User \d+\b/'], ['', 'Test User'], $text),
        };
    }
}
