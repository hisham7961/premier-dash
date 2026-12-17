<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Abc;

/**
 * What a ranked entity turned out to be, including the three answers that are not a letter.
 *
 * §32 names three classes and leaves the thresholds editable. It also asks that ties, zero
 * values, negative contributions and missing costs be *handled correctly* rather than forced,
 * and those are three different facts about an entity that a letter cannot carry:
 *
 * - An entity that contributed **nothing** is dormant. In a revenue ranking it did not sell; in
 *   an inventory ranking it holds no stock. It is not "the least important of the C items", it
 *   is outside the apportionment altogether, because nought divided by anything contributes
 *   nought of the cumulative and so cannot sit anywhere on the curve.
 * - An entity whose contribution is **negative** took value out: a customer whose credit notes
 *   outran their invoices, a product sold below cost in a gross-profit ranking. Filing it as C
 *   says "barely matters" about the one row on the screen that an owner most needs to look at,
 *   and it is the opposite of a small positive rather than a smaller one.
 * - An entity whose figure could **not be measured** is not a zero. §58 forbids that reading
 *   outright, and this is where it would most plausibly creep in: a product Odoo never priced
 *   has no cost, so its gross profit is unknown, and an unknown ranked last reads as a product
 *   that earns nothing.
 *
 * So the three live beside A, B and C as classes of their own, each with its own sentence, and
 * the payload never pretends the set was fully classified when it was not.
 */
final class AbcClass
{
    /** The few that account for most of the figure. */
    public const A = 'a';

    /** The middle, by contribution rather than by count. */
    public const B = 'b';

    /** The long tail. */
    public const C = 'c';

    /** Measured, and contributed exactly nothing. */
    public const ZERO = 'zero';

    /** Measured, and contributed less than nothing. */
    public const NEGATIVE = 'negative';

    /** Not measured for this entity — see the row's own reason. */
    public const UNMEASURED = 'unmeasured';

    /** The three the thresholds apportion, in order. */
    public const RANKED = [self::A, self::B, self::C];

    /** @return list<string> */
    public static function all(): array
    {
        return [self::A, self::B, self::C, self::ZERO, self::NEGATIVE, self::UNMEASURED];
    }

    /** Whether this class was arrived at by cumulative contribution. */
    public static function isRanked(string $class): bool
    {
        return in_array($class, self::RANKED, true);
    }

    /** @return array{en: string, ar: string} */
    public static function label(string $class): array
    {
        return match ($class) {
            self::A => ['en' => 'Class A', 'ar' => 'الفئة أ'],
            self::B => ['en' => 'Class B', 'ar' => 'الفئة ب'],
            self::C => ['en' => 'Class C', 'ar' => 'الفئة ج'],
            self::ZERO => ['en' => 'No contribution', 'ar' => 'بلا مساهمة'],
            self::NEGATIVE => ['en' => 'Negative contribution', 'ar' => 'مساهمة سالبة'],
            self::UNMEASURED => ['en' => 'Not measured', 'ar' => 'غير مقاس'],
            default => ['en' => $class, 'ar' => $class],
        };
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $class): array
    {
        return match ($class) {
            self::A => [
                'en' => 'The entities that together make up the first share of the figure. Few of them, and most of the value: these are the ones worth individual attention.',
                'ar' => 'الكيانات التي تشكّل معاً الحصة الأولى من الرقم. قليلة العدد، وأكثر القيمة: وهي الجديرة بالمتابعة الفردية.',
            ],
            self::B => [
                'en' => 'The middle of the distribution. Worth managing as a group, and worth watching for anything moving up into Class A or down out of it.',
                'ar' => 'وسط التوزيع. تُدار كمجموعة، ويُراقَب فيها ما يصعد إلى الفئة أ أو يهبط عنها.',
            ],
            self::C => [
                'en' => 'The long tail: many entities, little of the figure between them. Worth managing by rule rather than one at a time.',
                'ar' => 'الذيل الطويل: كيانات كثيرة لا تمثّل مجتمعة إلا القليل من الرقم. تُدار بقاعدة عامة لا واحدة واحدة.',
            ],
            self::ZERO => [
                'en' => 'Measured, and contributed exactly nothing in this period. It sits outside the classification rather than at the bottom of it: nothing contributes no part of a cumulative share, so there is no place on the curve for it.',
                'ar' => 'مقاس، ولم يساهم بشيء في هذه الفترة. يقع خارج التصنيف لا في أسفله: فالعدم لا يساهم بأي جزء من الحصة التراكمية، فلا موضع له على المنحنى.',
            ],
            self::NEGATIVE => [
                'en' => 'Measured, and took value out rather than adding it — returns beyond sales, or a sale below cost. It is not a small contribution, it is the opposite of one, so it is reported on its own rather than filed in the tail.',
                'ar' => 'مقاس، وقد سحب قيمة بدل أن يضيفها — مرتجعات تفوق المبيعات، أو بيع دون التكلفة. ليست مساهمة صغيرة بل نقيض المساهمة، فتُعرض منفردة لا ضمن الذيل.',
            ],
            self::UNMEASURED => [
                'en' => 'The figure could not be measured for this entity, so it cannot be ranked. A figure that is missing is not a figure of nothing, and the row carries the reason it is missing.',
                'ar' => 'تعذّر قياس الرقم لهذا الكيان فلا يمكن ترتيبه. والرقم الغائب ليس رقماً بالصفر، ويحمل الصف سبب غيابه.',
            ],
            default => ['en' => '', 'ar' => ''],
        };
    }

    /** @return list<array<string, mixed>> */
    public static function catalogue(): array
    {
        return array_map(static function (string $class): array {
            $label = self::label($class);
            $describe = self::describe($class);

            return [
                'class' => $class,
                'label' => $label['en'],
                'label_ar' => $label['ar'],
                'description' => $describe['en'],
                'description_ar' => $describe['ar'],
                'ranked' => self::isRanked($class),
            ];
        }, self::all());
    }
}
