<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Sanctions;

use App\Models\SanctionsListEntry;
use App\Models\SanctionsListVersion;
use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * How alike two names are written, and nothing about whether they are one person.
 *
 * A name is reduced to its letters: accents, Arabic vowel marks and the several ways of writing one
 * Arabic letter are folded, and the words are put in order so "Ali, Ahmad" meets "Ahmad Ali".
 * Likeness is the share of three-letter runs two names have in common, which PostgreSQL computes.
 * Nothing else about a person goes in, so nothing else can count for or against them.
 */
final class NameComparison
{
    /**
     * How alike two names must be written to be shown to a person.
     *
     * This platform's own setting, published with every run. Lower brings more names to look at
     * and higher hides more of them, and neither makes a likeness an identity.
     */
    public const LIKENESS_FROM = '0.45';

    /** The most likenesses one run keeps. A run that found more says how many it left out. */
    public const MOST_KEPT = 50;

    /** Arabic letters written several ways, folded to one. */
    private const FOLDED = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه', 'ـ' => '',
    ];

    public static function reduce(string $name): string
    {
        $plain = Normalizer::normalize($name, Normalizer::FORM_KD);
        $plain = preg_replace('/\p{Mn}+/u', '', $plain === false ? $name : $plain) ?? $name;
        $plain = mb_strtolower(strtr($plain, self::FOLDED));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        sort($words);

        return mb_substr(implode(' ', $words), 0, 255);
    }

    public static function isArabic(string $name): bool
    {
        return preg_match('/\p{Arabic}/u', $name) === 1;
    }

    /** Whether the list holds a single name in the script this one is written in. */
    public static function canCompare(SanctionsListVersion $list, string $name): bool
    {
        return SanctionsListEntry::query()
            ->where('sanctions_list_version_id', $list->id)
            ->whereRaw(self::isArabic($name) ? "compared_name ~ '[\u{0600}-\u{06FF}]'" : "compared_name ~ '[a-z]'")
            ->exists();
    }

    /**
     * The entries written most like a name, most alike first, one line per entry of the list.
     *
     * @return array{found: list<array{reference: string, name: string, likeness: string}>, left_out: int}
     */
    public static function against(SanctionsListVersion $list, string $name): array
    {
        $reduced = self::reduce($name);

        $rows = DB::select(<<<'SQL'
            SELECT entry_reference, name, likeness FROM (
                SELECT DISTINCT ON (entry_reference) entry_reference, name,
                       round(similarity(compared_name, ?)::numeric, 4) AS likeness
                FROM sanctions_list_entries
                WHERE sanctions_list_version_id = ? AND similarity(compared_name, ?) >= ?::real
                ORDER BY entry_reference, similarity(compared_name, ?) DESC, id
            ) alike
            ORDER BY likeness DESC, entry_reference
        SQL, [$reduced, $list->id, $reduced, self::LIKENESS_FROM, $reduced]);

        return [
            'found' => array_map(static fn (object $row): array => [
                'reference' => (string) $row->entry_reference,
                'name' => (string) $row->name,
                'likeness' => (string) $row->likeness,
            ], array_slice($rows, 0, self::MOST_KEPT)),
            'left_out' => max(0, count($rows) - self::MOST_KEPT),
        ];
    }
}
