<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Consolidation\Governing;
use App\Domain\Consolidation\Ports\CompanyRegisters;

/**
 * Whether the two documents of a pair are with each other's company.
 *
 * Taking a pair out of a report says that nothing of it was sold to anybody else or bought from anybody
 * else. So each of the two has to be made out to the company the other is of, as far as contacts are
 * known here. One contact may be left that is not known for certain, where a person answers for it with
 * a note. A contact that is known to be somebody else is never argued with here.
 */
final readonly class WithEachOther
{
    /** The contact on one of the two is another company of the group, or none of it. */
    public const SOMEBODY_ELSE = 'with_somebody_else';

    /** Nothing says who the contact on one of the two is. */
    public const NOT_RECOGNISED = 'contact_not_recognised';

    /** Of a company kept twice, the books nothing is taken from. */
    public const BESIDE = 'in_books_that_do_not_count';

    public function __construct(private KnownPartners $partners, private CompanyRegisters $registers, private Governing $governing) {}

    /**
     * @param  list<array{sold: array<string, mixed>, bought: array<string, mixed>}>  $pairs
     * @return list<array{problem: string|null, remark: string|null}> in the same order: what stops a pair from being verified, or what somebody has to answer for
     */
    public function of(int $groupId, array $pairs): array
    {
        if ($pairs === []) {
            return [];
        }

        $documents = [...array_column($pairs, 'sold'), ...array_column($pairs, 'bought')];
        $known = $this->partners->these($groupId, array_values(array_unique(array_filter([...array_column($documents, 'contact'), ...array_column($documents, 'business')]))));
        $copies = $this->governing->copies($groupId);
        $related = null;
        $said = [];

        foreach ($pairs as ['sold' => $sold, 'bought' => $bought]) {
            [$one, $other] = [self::whom($sold, $bought['company'], $known), self::whom($bought, $sold['company'], $known)];
            $unknown = count(array_filter([$one, $other], static fn (?string $whom): bool => $whom === self::NOT_RECOGNISED));

            // The other of the two still speaks for it, and the register of legal entities does.
            if ($unknown === 1) {
                $related ??= array_map(static fn (array $two): string => implode(':', $two), $this->registers->related(array_values(array_unique(array_column($documents, 'company')))));
            }

            $said[] = match (true) {
                isset($copies[$sold['company']]), isset($copies[$bought['company']]) => self::stops(self::BESIDE),
                $one === self::SOMEBODY_ELSE, $other === self::SOMEBODY_ELSE => self::stops(self::SOMEBODY_ELSE),
                $unknown === 1 && in_array(min($sold['company'], $bought['company']).':'.max($sold['company'], $bought['company']), $related, true) => self::asks(self::NOT_RECOGNISED),
                $unknown > 0 => self::stops(self::NOT_RECOGNISED),
                default => self::asks($one ?? $other),
            };
        }

        return $said;
    }

    /**
     * Whom one document is with, seen from the company it should be with.
     *
     * @param  array<string, mixed>  $document
     * @param  array{known: array<int, array<int, int>>, open: array<int, array<int, array<string, mixed>>>, nobody: array<int, array<int, true>>}  $all
     * @return string|null null where it is that company
     */
    private static function whom(array $document, int $company, array $all): ?string
    {
        [$known, $open, $nobody] = [$all['known'][$document['company']] ?? [], $all['open'][$document['company']] ?? [], $all['nobody'][$document['company']] ?? []];

        foreach (array_filter([$document['contact'], $document['business']]) as $number) {
            $answer = match (true) {
                isset($known[$number]) => $known[$number] === $company ? null : self::SOMEBODY_ELSE,
                isset($open[$number]) => in_array($company, $open[$number]['may_be'], true) ? MatchFinder::NOT_SETTLED : self::SOMEBODY_ELSE,
                isset($nobody[$number]) => self::SOMEBODY_ELSE,
                default => self::NOT_RECOGNISED,
            };

            if ($answer !== self::NOT_RECOGNISED) {
                return $answer;
            }
        }

        return self::NOT_RECOGNISED;
    }

    /** @return array{problem: string, remark: null} */
    private static function stops(string $why): array
    {
        return ['problem' => $why, 'remark' => null];
    }

    /** @return array{problem: null, remark: string|null} */
    private static function asks(?string $about): array
    {
        return ['problem' => null, 'remark' => $about];
    }
}
