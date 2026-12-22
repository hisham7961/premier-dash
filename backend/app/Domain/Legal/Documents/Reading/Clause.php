<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Legal\Documents\DocumentCategory;

/**
 * The passages a document is read for, by kind of document.
 *
 * A closed list, because "nothing of this kind was found" is only a statement when somebody can say
 * which kinds were looked for.
 */
final class Clause
{
    public const OBLIGATION = 'obligation';

    public const AUTO_RENEWAL = 'auto_renewal';

    public const PENALTY = 'penalty';

    public const TERMINATION = 'termination';

    public const UNLIMITED_LIABILITY = 'unlimited_liability';

    public const INDEMNITY = 'indemnity';

    public const EXCLUSIVITY = 'exclusivity';

    public const UNILATERAL_CHANGE = 'unilateral_change';

    /** What an authority's letter asks for. */
    public const DEMAND = 'demand';

    /** @var list<string> */
    public const ALL = [
        self::OBLIGATION, self::AUTO_RENEWAL, self::PENALTY, self::TERMINATION,
        self::UNLIMITED_LIABILITY, self::INDEMNITY, self::EXCLUSIVITY, self::UNILATERAL_CHANGE,
        self::DEMAND,
    ];

    /** What a contract is read for, in the order a reviewer goes through it. @var list<string> */
    public const IN_A_CONTRACT = [
        self::OBLIGATION, self::AUTO_RENEWAL, self::TERMINATION, self::PENALTY,
        self::UNLIMITED_LIABILITY, self::INDEMNITY, self::EXCLUSIVITY, self::UNILATERAL_CHANGE,
    ];

    /** The ones worth a second look before signing or renewing. @var list<string> */
    public const RISKY = [
        self::PENALTY, self::UNLIMITED_LIABILITY, self::INDEMNITY, self::EXCLUSIVITY, self::UNILATERAL_CHANGE,
    ];

    /** @return list<string> */
    public static function lookedForIn(string $category): array
    {
        return match ($category) {
            DocumentCategory::CONTRACT => self::IN_A_CONTRACT,
            DocumentCategory::GOVERNMENT_CORRESPONDENCE => [self::DEMAND],
            default => [],
        };
    }

    public static function isRisky(string $clause): bool
    {
        return in_array($clause, self::RISKY, true);
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::OBLIGATION => ['en' => 'Obligation', 'ar' => 'التزام'],
            self::AUTO_RENEWAL => ['en' => 'Automatic renewal', 'ar' => 'تجديد تلقائي'],
            self::PENALTY => ['en' => 'Penalty', 'ar' => 'شرط جزائي'],
            self::TERMINATION => ['en' => 'Termination', 'ar' => 'إنهاء العقد'],
            self::UNLIMITED_LIABILITY => ['en' => 'Unlimited liability', 'ar' => 'مسؤولية غير محدودة'],
            self::INDEMNITY => ['en' => 'Indemnity', 'ar' => 'تعهّد بالتعويض'],
            self::EXCLUSIVITY => ['en' => 'Exclusivity', 'ar' => 'حصرية'],
            self::UNILATERAL_CHANGE => ['en' => 'Change by one side alone', 'ar' => 'تعديل بإرادة منفردة'],
            self::DEMAND => ['en' => 'What the letter asks for', 'ar' => 'ما تطلبه الرسالة'],
        ];
    }
}
