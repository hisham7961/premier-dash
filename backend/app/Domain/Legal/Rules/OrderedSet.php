<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

/**
 * A set whose members each carry the figure they are ordered by, and the claim that backs it.
 *
 * {@see HeldSet} travels with one claim because one claim is all an unordered question needs. An
 * ordered question needs two more things, and both are stated here rather than assumed:
 *
 * - **A position per member.** "The three largest shareholders" is unanswerable without the figure
 *   each is largest by. It is a decimal and it is a string, for the reason `RuleInputs` gives: a
 *   float cannot represent 0.1, and a tie between 25.0 and 25.000000000000004 is a tie this engine
 *   would have created.
 * - **The unit those figures are in.** A set of shareholders ordered by percentage and the same set
 *   ordered by paid-up capital are different orders over the same members, so the order is not
 *   stated until the unit is. The declaration names the expected unit and
 *   `RuleEvaluator::resolveOrderedSet()` refuses evidence in another one — never converting, for
 *   the reason the scalar path never converts: a conversion needs a rate, and a rate nobody stated
 *   is a figure this engine invented.
 *
 * ## Why the unit makes the two envelopes unmistakable
 *
 * `HeldSet::fromEvidence()` refuses any third key and this refuses anything but its three, so an
 * unordered envelope can never be read as an ordered one or the other way about. Which is read is
 * still decided from the **declaration** — `reads: set` against `reads: ordered_set` — and never
 * from the shape that arrived; the shapes being disjoint is the second answer, not the first.
 *
 * ## It does not throw, and an empty set is an absence
 *
 * Both for the reasons {@see HeldSet} states at length. Evidence arrives at run time from a
 * simulator or an import, and the honest report is a named refusal in the verdict rather than an
 * exception on a path this module documents as never raising for evidence.
 */
final readonly class OrderedSet
{
    /** @param list<array{member: string, position: string}> $entries */
    public function __construct(
        public array $entries,
        public string $completeness,
        public string $unit,
    ) {}

    /**
     * The same evidence read as an unordered set.
     *
     * So that `any_in` and `all_in` can be asked of a `reads: ordered_set` input without the
     * curator declaring the same facts twice. An ordered set is a set with more stated about it,
     * and the unordered question over it has exactly the answer it has over the members alone —
     * dropping the positions loses nothing a membership question was going to read.
     */
    public function asHeldSet(): HeldSet
    {
        return new HeldSet(array_column($this->entries, 'member'), $this->completeness);
    }

    /**
     * The envelope as it travels in an evidence map.
     *
     * @return array{members: list<array{member: string, position: string}>, completeness: string, unit: string}
     */
    public function toEvidence(): array
    {
        return [
            'members' => $this->entries,
            'completeness' => $this->completeness,
            'unit' => $this->unit,
        ];
    }

    /**
     * Read an envelope back, or `null` when it is not one.
     *
     * Every malformation is one answer, as in {@see HeldSet::fromEvidence()}: a member with no
     * position, a position that is a float, an extra key, a bare list of names. Nothing is
     * defaulted and nothing is dropped — an entry missing its position refuses the whole input
     * rather than ordering the rest and calling that the record.
     */
    public static function fromEvidence(mixed $supplied): ?self
    {
        if (! is_array($supplied)
            || ! array_key_exists('members', $supplied)
            || ! array_key_exists('completeness', $supplied)
            || ! array_key_exists('unit', $supplied)
            || array_diff(array_keys($supplied), ['members', 'completeness', 'unit']) !== []) {
            return null;
        }

        $members = $supplied['members'];
        $completeness = $supplied['completeness'];
        $unit = $supplied['unit'];

        if (! is_array($members) || ! array_is_list($members) || ! is_string($completeness) || ! is_string($unit)) {
            return null;
        }

        $entries = [];

        foreach ($members as $entry) {
            if (! is_array($entry)
                || array_diff(array_keys($entry), ['member', 'position']) !== []
                || ! array_key_exists('member', $entry)
                || ! array_key_exists('position', $entry)
                || ! is_string($entry['member'])) {
                return null;
            }

            $position = $entry['position'];

            // An integer is exact and is widened; a float never is, whatever its value. The one
            // place a position could smuggle in an inexact figure, and the tie this class exists to
            // refuse is exactly what an inexact figure would hide.
            if (is_int($position)) {
                $position = (string) $position;
            }

            if (! is_string($position) || $position === '') {
                return null;
            }

            $entries[] = ['member' => $entry['member'], 'position' => $position];
        }

        return new self($entries, $completeness, $unit);
    }
}
