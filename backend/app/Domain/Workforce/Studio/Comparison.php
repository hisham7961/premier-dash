<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Support\CanonicalJson;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\Terms;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Two versions of an employee beside each other, or a version beside nothing: each term that differs, with what came and
 * what went, and whether it is of those that are tested and approved anew. Which they are is said by {@see Terms::between()}.
 */
final readonly class Comparison
{
    private const PARTS = ['limits', 'budget', 'model', 'review', 'training'];

    public function __construct(private TermsInWords $words) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{material: bool, changes: list<array<string, mixed>>}
     */
    public function of(array $before, array $after, WorkforceOffice $office, User $reader): array
    {
        [$before, $after] = [Terms::whole($before), Terms::whole($after)];
        $between = Terms::between($before, $after);

        return [
            'material' => $between['material'] !== [],
            'changes' => array_map(fn (string $term): array => ['step' => Steps::ofTerm($term), 'material' => in_array($term, $between['material'], true)]
                + ['what' => TermsInWords::word('terms', $term)] + $this->change($term, $before[$term], $after[$term], $office, $reader), $between['changed']),
        ];
    }

    /** Instructions are read by whoever writes, approves or governs. Everybody else is told that they changed. */
    public static function readsInstructions(WorkforceOffice $office, User $reader): bool
    {
        return array_any([P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office));
    }

    /** @return array<string, mixed> */
    private function change(string $term, mixed $before, mixed $after, WorkforceOffice $office, User $reader): array
    {
        if ($term === 'instructions') {
            $reads = self::readsInstructions($office, $reader);

            return ['from' => $reads ? $before : null, 'to' => $reads ? $after : null, 'kept_from_you' => ! $reads];
        }

        if (in_array($term, self::PARTS, true)) {
            return ['parts' => array_values(array_map(fn (string $part): array => $this->part($term, $part, $before[$part], $after[$part]), array_filter(array_keys($after), static fn (string $part): bool => $before[$part] !== $after[$part])))];
        }

        if (is_array($after)) {
            $same = static fn (mixed $one): string => CanonicalJson::encode(['one' => $one]);
            $only = static fn (array $these, array $others): array => array_values(array_filter($these, static fn (mixed $one): bool => ! in_array($same($one), array_map($same, $others), true)));

            return ['added' => array_map(fn (mixed $one): array => $this->words->entry($term, $one), $only($after, $before)), 'taken_away' => array_map(fn (mixed $one): array => $this->words->entry($term, $one), $only($before, $after))];
        }

        $named = static fn (mixed $one): mixed => in_array($term, ['language', 'tone'], true) ? TermsInWords::word($term, $one) : $one;

        return ['from' => $named($before), 'to' => $named($after)];
    }

    /** @return array<string, mixed> */
    private function part(string $term, string $part, mixed $before, mixed $after): array
    {
        $said = static fn (mixed $one): mixed => match (true) {
            $term === 'review' => TermsInWords::word('review', $one),
            $term === 'model' && $part === 'policy' => TermsInWords::word('model', $one),
            default => $one,
        };
        $name = match ($term) {
            'limits', 'budget' => TermsInWords::word($term, $part),
            'review' => TermsInWords::word('risks', $part),
            default => TermsInWords::word('terms', $term.'_'.$part),
        };

        return ['part' => $name, 'from' => $said($before), 'to' => $said($after)];
    }
}
