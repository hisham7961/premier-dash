<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Piece;
use App\Domain\Workforce\Quality\Severity;

/** A result has the form that was asked for, in the language that was asked for. Whether its parts answer the question a reader sees. */
final readonly class IsWhatWasAsked implements Check
{
    public function key(): string
    {
        return 'is_what_was_asked';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        if ($result->isEmpty()) {
            return Found::failed('nothing_was_made', ['parts' => count($result->pieces)]);
        }

        // Looked and found nothing is an answer, whatever form was asked for.
        if (! array_any($result->pieces, static fn (Piece $one): bool => $one->result->isDone())) {
            return Found::passed(['parts' => count($result->pieces), 'found' => 0]);
        }

        $has = static fn (string $what): bool => array_any($result->pieces, static fn (Piece $one): bool => $one->result->{$what} !== [] && $one->result->{$what} !== null);
        $words = $result->worded() !== '';
        $says = $words || $has('findings') || $has('figures') || $has('tables');
        $form = (string) ($result->expects['form'] ?? 'answer');
        $fits = match ($form) {
            'report' => $has('figures') || $has('tables') || $has('findings'),
            'table' => $has('tables'),
            'list' => $has('tables') || $has('findings'),
            'draft' => $has('made') || $words,
            'decision_paper' => $has('sources') && ($words || $has('findings')),
            default => $says || $has('made'),
        };

        if (! $fits) {
            return Found::failed('not_in_the_form', ['form' => $form]);
        }

        if (! self::speaks($result, (string) ($result->expects['language'] ?? 'any'))) {
            return Found::failed('not_in_the_language', ['language' => (string) $result->expects['language']]);
        }

        $parts = count($result->expects['parts'] ?? []);

        return $parts === 0 ? Found::passed(['form' => $form]) : Found::noted('parts_are_for_a_reader', ['form' => $form, 'parts' => $parts]);
    }

    /** Only what a model wrote is held to a language: everything else is there in both. */
    private static function speaks(Inspected $result, string $language): bool
    {
        $words = $result->worded();
        $said = $result->words['language'] ?? null;

        return $words === '' || match ($language) {
            'ar' => $said === 'ar' && preg_match('/\p{Arabic}{2}/u', $words) === 1,
            'en' => $said === 'en' && preg_match('/[A-Za-z]{3}/', $words) === 1,
            // The lines above a wording are always in both languages. It is written in one of them.
            default => true,
        };
    }
}
