<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Models\StrategyDecisionVersion;

/** Over what the board was asked, and over everything somebody says yes to. */
final class DecisionDigest
{
    /** The question with its options. Another one is a question the board was not heard about. */
    public static function ofTheQuestion(StrategyDecisionVersion $version): string
    {
        return Fact::markOf(self::sorted([
            $version->question, $version->scope, $version->baseline, $version->options, $version->weights, $version->weights_because, $version->assumptions,
        ]));
    }

    public static function ofAll(StrategyDecisionVersion $version): string
    {
        return Fact::markOf(self::sorted([
            self::ofTheQuestion($version), $version->decision_id, $version->version, $version->chosen, $version->because, $version->responsible_id, $version->holds_until?->toDateString(),
            $version->measure, $version->session_id, $version->session()->whateverItNeeds()->value('packet_digest'),
        ]));
    }

    /** The database gives the keys of a document back in an order of its own. */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }
}
