<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

/**
 * Reading one argument a model wrote, as the type its schema declared.
 *
 * A JSON schema sent to a model is a request, not a guarantee. The registry drops keys no
 * schema declares, which stops `company_id` ever reaching a tool — but a key that *is* declared
 * arrives with whatever shape the model gave it, and `"range": ["last_30_days"]` is an ordinary
 * mistake for a model to make.
 *
 * What made it more than a mistake is PHP: `(string) []` raises a warning, Laravel's error
 * handler turns the warning into an `ErrorException`, and an `ErrorException` is not a
 * `ToolRefused`. It therefore passed through `ToolRegistry::invoke()` and out of
 * `Answerer::answer()`, ending the whole turn — no assistant message written, and the budget
 * reservation taken before the first call neither released nor settled.
 *
 * So every declared argument is read through here, and a wrong type comes back as a refusal
 * naming the shape the argument should have had. *"Malformed tool call → typed error."*
 */
final class Argument
{
    /**
     * One argument as the single text value its schema promises, or null when it was not given.
     *
     * @param  array<string, mixed>  $arguments  As the model wrote them. Untrusted.
     *
     * @throws ToolRefused
     */
    public static function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw ToolRefused::badArguments(
                "'".$key."' must be a single value written as text, not a ".get_debug_type($value).'.',
            );
        }

        return (string) $value;
    }

    /**
     * One argument as a whole number, clamped to what the tool will serve.
     *
     * Clamped rather than refused, because a model asking for five hundred rows has asked for
     * something reasonable in the wrong units; a model sending `{"limit": {}}` has not.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefused
     */
    public static function whole(array $arguments, string $key, int $default, int $least, int $most): int
    {
        $value = $arguments[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            $value = (int) trim($value);
        }

        if (! is_int($value)) {
            throw ToolRefused::badArguments("'".$key."' must be a whole number.");
        }

        return min($most, max($least, $value));
    }
}
