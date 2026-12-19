<?php

declare(strict_types=1);

namespace App\Domain\Ai\Privacy;

/**
 * Whether data of a given classification may leave through a given provider, and why.
 *
 * A refusal carries its reason because the owner is owed one: "the AI cannot answer that" is
 * useless, and "no model approved for customer names is enabled" tells them exactly which
 * switch to look at. The sentence is also what a screen shows, in both languages.
 */
final class OutboundDecision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly string $classification,
        public readonly string $ceiling,
        /** Must identifying detail be pseudonymised before the request goes out? */
        public readonly bool $minimise,
        public readonly ?string $reason = null,
        /** @var array{en: string, ar: string}|null */
        public readonly ?array $said = null,
    ) {}

    public static function allow(string $classification, string $ceiling, bool $minimise): self
    {
        return new self(true, $classification, $ceiling, $minimise);
    }

    /** @param array{en: string, ar: string} $said */
    public static function refuse(string $classification, string $ceiling, string $reason, array $said): self
    {
        // A refusal still reports whether minimisation would have been required, so a caller
        // can tell "refused outright" from "would be allowed once names are stripped".
        return new self(false, $classification, $ceiling, true, $reason, $said);
    }
}
