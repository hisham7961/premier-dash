<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Piece;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use Brick\Math\BigDecimal;

/** Every figure of our books is what its engine says when it is asked again: the same amount, currency, unit and day. */
final readonly class AgreesWithTheEngine implements Check
{
    public function key(): string
    {
        return 'agrees_with_the_engine';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Inspected $result): Found
    {
        $ours = array_filter($result->pieces, static fn (Piece $one): bool => $one->result->figures !== [] && ! $one->isOfPublicPages());

        if ($ours === []) {
            return Found::nothingToCheck('no_figure_of_the_books');
        }

        if (! $result->isIntact) {
            return Found::failed('changed_since_it_was_made');
        }

        $counted = ['compared' => 0, 'agreed' => 0, 'moved_on' => 0, 'not_asked' => 0];
        $wrong = [];

        foreach ($ours as $piece) {
            if ($piece->again === null) {
                $counted['not_asked'] += count($piece->result->figures);

                continue;
            }

            $now = self::byKey($piece->again);

            foreach ($piece->result->figures as $figure) {
                $why = self::against($figure, $now[self::nameOf($figure)] ?? null);
                $counted['compared']++;
                $counted['agreed'] += $why === null ? 1 : 0;
                $counted['moved_on'] += $why === 'the_books_moved_on' ? 1 : 0;
                $why === null || $wrong[$why][] = $figure->key;
            }
        }

        // The worst is said first: wrong is worse than old, and old is worse than not asked.
        foreach (['another_currency', 'another_amount', 'the_engine_has_no_such_figure', 'the_books_moved_on'] as $why) {
            if (isset($wrong[$why])) {
                return Found::failed($why, [...$counted, 'figures' => array_slice($wrong[$why], 0, 20)]);
            }
        }

        return $counted['not_asked'] > 0 ? Found::failed('the_engine_was_not_asked_again', $counted) : Found::passed($counted);
    }

    /** @return string|null why it does not agree */
    private static function against(Figure $said, ?Figure $now): ?string
    {
        return match (true) {
            $now === null => 'the_engine_has_no_such_figure',
            $said->currency !== $now->currency || $said->unit !== $now->unit => 'another_currency',
            $said->value === null && $now->value === null => null,
            $said->value !== null && $now->value !== null && BigDecimal::of($said->value)->isEqualTo($now->value) => null,
            // Another day of the books gives another amount: what was said is old, and is asked for anew.
            self::day($said->asOf) !== null && self::day($now->asOf) !== null && $said->asOf < $now->asOf => 'the_books_moved_on',
            default => 'another_amount',
        };
    }

    private static function day(?string $of): ?string
    {
        return $of === null || $of === '' ? null : $of;
    }

    /** @return array<string, Figure> */
    private static function byKey(SkillResult $of): array
    {
        $out = [];

        foreach ($of->figures as $figure) {
            $out[self::nameOf($figure)] = $figure;
        }

        return $out;
    }

    /** One figure may be there on several bases, each for itself. */
    private static function nameOf(Figure $figure): string
    {
        return $figure->key.'|'.($figure->basis ?? '');
    }
}
