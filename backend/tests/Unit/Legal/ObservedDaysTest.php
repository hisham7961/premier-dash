<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Discovery\ObservedDays;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A day is taken for the day of effect only where the text says so plainly. Every sentence is invented. */
final class ObservedDaysTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function plain(): array
    {
        return [
            'on a day' => ['This act comes into force on 1 July 2026.', '2026-07-01'],
            'after a word on its publication' => ['It shall be published in the Gazette and shall come into force on 1 July 2026.', '2026-07-01'],
            'after what was done before' => ['The act was approved by the council, and comes into force on 1 July 2026.', '2026-07-01'],
            'with the day of the week' => ['With effect from Wednesday, 1 July 2026, the tax is paid monthly.', '2026-07-01'],
            'a label beside another' => ["Effective date: 1 July 2026\nPublished: 3 March 2026", '2026-07-01'],
            'broken over two lines' => ["This act shall come\ninto force on 1 July 2026.", '2026-07-01'],
            'in Arabic' => ['ينشر هذا القانون في الجريدة الرسمية ويُعمل به اعتبارًا من 1 يوليو 2026.', '2026-07-01'],
            'in Arabic of its articles' => ['يُعمل بأحكام هذا القرار من ١ يوليو ٢٠٢٦', '2026-07-01'],
            'by both calendars' => ['تسري أحكام هذا القانون اعتبارا من 1 محرم 1448هـ الموافق 16 يونيو 2026', '2026-06-16'],
            'said twice' => ['This act comes into force on 1 July 2026. The tax takes effect on 1 July 2026.', '2026-07-01'],
        ];
    }

    #[Test]
    #[DataProvider('plain')]
    public function a_day_that_is_plainly_said_is_kept_with_its_sentence(string $text, string $day): void
    {
        $read = ObservedDays::in($text);

        self::assertSame([$day, null], [$read->day, $read->doubt]);
        self::assertNotNull($read->quote);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function doubtful(): array
    {
        return [
            'counted from publication' => ['This act comes into force ninety days after its publication in the Gazette on 1 March 2026.', ObservedDays::COUNTED],
            'counted from publication, in Arabic' => ['يعمل بهذا القانون بعد تسعين يوما من تاريخ نشره في 1 مارس 2026', ObservedDays::COUNTED],
            'counted from a day said before' => ['Published on 1 March 2026, it comes into force ninety days later.', ObservedDays::COUNTED],
            'the periods that begin after it' => ['It takes effect from tax periods beginning on or after 1 July 2026.', ObservedDays::COUNTED],
            'an article with a day of its own' => ['This act comes into force on 1 January 2026, except Article 1, which comes into force on 1 July 2026.', ObservedDays::SEVERAL],
            'an article that waits' => ['This act comes into force on 1 January 2026, except Article 9, which waits for a decision.', ObservedDays::SEVERAL],
            'an article counted from it' => ['This act comes into force on 1 January 2026 and Article 3 comes into force ninety days later.', ObservedDays::SEVERAL],
            'two sentences with two days' => ['This act comes into force on 1 January 2026. Article 1 comes into force on 1 July 2026.', ObservedDays::SEVERAL],
            'denied' => ['This act shall not come into force on 1 July 2026.', ObservedDays::NOT_PLAIN],
            'denied over two lines' => ["This act shall not\ncome into force on 1 July 2026.", ObservedDays::NOT_PLAIN],
            'denied with a remark between' => ['It shall not, save as said, come into force on 1 July 2026.', ObservedDays::NOT_PLAIN],
            'denied, in Arabic' => ['لا يعمل به قبل 1 يوليو 2026', ObservedDays::NOT_PLAIN],
            'over' => ['The rate in force on 1 January 2018 was five; now it is seven.', ObservedDays::NOT_PLAIN],
            'replaced' => ['The rate effective from 1 January 2018 is replaced by seven.', ObservedDays::NOT_PLAIN],
            'its end' => ['يسري حتى 31 ديسمبر 2026', ObservedDays::NOT_PLAIN],
            'on a condition' => ['The tax takes effect on 1 July 2026 if the council agrees.', ObservedDays::NOT_PLAIN],
            'day and month either way' => ['This act comes into force on 03/04/2026.', ObservedDays::DAY_OR_MONTH],
        ];
    }

    #[Test]
    #[DataProvider('doubtful')]
    public function any_other_day_beside_the_words_is_a_doubt_with_its_sentence_and_no_day(string $text, string $doubt): void
    {
        $read = ObservedDays::in($text);

        self::assertSame([null, $doubt], [$read->day, $read->doubt]);
        self::assertNotNull($read->quote);
    }

    #[Test]
    public function a_text_that_names_no_day_of_effect_is_left_without_one_and_without_a_doubt(): void
    {
        foreach (['This act comes into force on the day of its publication.', 'Shops that sell on 1 July 2026 pay the tax.', '', null] as $text) {
            $read = ObservedDays::in($text);
            self::assertSame([null, null, null], [$read->day, $read->quote, $read->doubt]);
        }
    }
}
