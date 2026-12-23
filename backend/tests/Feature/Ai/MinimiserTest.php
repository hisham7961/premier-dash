<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Privacy\Minimiser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pseudonymisation, and the two ways it goes wrong.
 *
 * It goes wrong by **leaking**: a short name replaced before the long one it sits inside, so
 * the trading name is still legible in what went out. And it goes wrong by **inventing**: a
 * token the model made up, resolved to the nearest real customer, so the answer reads as
 * sourced and names the wrong company.
 *
 * The second is much the worse of the two, and it is the reason the tokens are opaque rather
 * than readable.
 */
final class MinimiserTest extends TestCase
{
    #[Test]
    public function a_name_goes_out_as_a_token_and_comes_back_as_itself(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 41, 'Al-Noor Trading Co.');

        $outbound = $minimiser->apply('Al-Noor Trading Co. owes 412,556.230 KWD.');

        $this->assertSame('[[C1]] owes 412,556.230 KWD.', $outbound);
        $this->assertStringNotContainsString('Al-Noor', $outbound);
        $this->assertSame(
            'Al-Noor Trading Co. is the largest debtor.',
            $minimiser->restore('[[C1]] is the largest debtor.'),
        );
    }

    #[Test]
    public function the_longest_name_is_replaced_first(): void
    {
        // Both are customers. Replacing the short one first leaves "[[C1]] Trading Co." — the
        // trading name still readable, which is the leak this ordering closes.
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 1, 'Al-Noor');
        $minimiser->learn('customer', 2, 'Al-Noor Trading Co.');

        $outbound = $minimiser->apply('Al-Noor Trading Co. and Al-Noor are separate accounts.');

        $this->assertStringNotContainsString('Trading Co.', $outbound);
        $this->assertSame('[[C2]] and [[C1]] are separate accounts.', $outbound);
    }

    #[Test]
    public function an_arabic_name_is_handled_the_same_way(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 7, 'شركة النور للتجارة');

        $outbound = $minimiser->apply('شركة النور للتجارة عليها ٤١٢ ألف دينار.');

        $this->assertStringNotContainsString('النور', $outbound);
        $this->assertStringContainsString('[[C1]]', $outbound);
        $this->assertStringContainsString('شركة النور للتجارة', $minimiser->restore($outbound));
    }

    /**
     * What a lookup returns is encoded before its names are taken out, and JSON writes some letters
     * of a name another way.
     */
    #[Test]
    public function a_name_is_found_however_the_payload_writes_it(): void
    {
        $names = [1 => 'شركة "الصقر" للتجارة', 2 => 'North/South Trading', 3 => 'O\'Neil & Sons "Est. 1961"', 4 => 'École Générale', 5 => '1961'];

        foreach ([0, JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, JSON_PRETTY_PRINT] as $flags) {
            $minimiser = new Minimiser;

            foreach ($names as $id => $name) {
                $minimiser->learn('customer', $id, $name);
            }

            $payload = ['rows' => array_values($names), 'said' => mb_strtoupper($names[2]).' and '.$names[1]];
            $encoded = json_encode($payload, $flags | JSON_THROW_ON_ERROR);
            $this->assertEqualsCanonicalizing(array_values($names), $minimiser->surviving($encoded), 'a name is there and was not seen');

            $outbound = $minimiser->apply($encoded);
            $this->assertSame([], $minimiser->surviving($outbound));
            $this->assertSame(
                ['rows' => ['[[C1]]', '[[C2]]', '[[C3]]', '[[C4]]', '[[C5]]'], 'said' => '[[C2]] and [[C1]]'],
                json_decode($outbound, true, flags: JSON_THROW_ON_ERROR),
            );
        }
    }

    /** A number that names somebody is taken where it stands by itself, and never out of the middle of a figure. */
    #[Test]
    public function a_number_that_names_somebody_leaves_the_figures_whole(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('registration', 1, '100234');

        $outbound = $minimiser->apply('Number 100234 owes 100234.500 of 1002345.000 KWD, on file as "100234".');

        $this->assertSame('Number [[R1]] owes 100234.500 of 1002345.000 KWD, on file as "[[R1]]".', $outbound);
        $this->assertSame([], $minimiser->surviving($outbound));
        $this->assertSame(['100234'], $minimiser->surviving('on file as 100234.'));
    }

    #[Test]
    public function the_same_entity_is_always_the_same_token(): void
    {
        $minimiser = new Minimiser;

        // Mentioned in a filter and again in a row: one customer, not two.
        $first = $minimiser->learn('customer', 41, 'Al-Noor Trading Co.');
        $second = $minimiser->learn('customer', 41, 'Al-Noor Trading Co.');

        $this->assertSame($first, $second);
        $this->assertCount(1, $minimiser->map());
    }

    #[Test]
    public function each_kind_of_entity_has_its_own_series(): void
    {
        $minimiser = new Minimiser;

        $this->assertSame('[[C1]]', $minimiser->learn('customer', 1, 'A Co'));
        $this->assertSame('[[S1]]', $minimiser->learn('supplier', 1, 'B Co'));
        $this->assertSame('[[P1]]', $minimiser->learn('product', 1, 'Widget'));
        $this->assertSame('[[C2]]', $minimiser->learn('customer', 2, 'C Co'));
    }

    #[Test]
    public function a_token_the_model_invented_is_left_visible_rather_than_resolved(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 41, 'Al-Noor Trading Co.');

        $answer = 'The largest debtors are [[C1]] and [[C9]].';

        // Resolving [[C9]] to the nearest real customer would name the wrong company in an
        // answer that reads as sourced. Left as it is, the owner can see the model referred to
        // something that does not exist.
        $this->assertSame(
            'The largest debtors are Al-Noor Trading Co. and [[C9]].',
            $minimiser->restore($answer),
        );
        $this->assertSame(['[[C9]]'], $minimiser->invented($answer));
    }

    #[Test]
    public function an_answer_with_only_real_tokens_has_nothing_invented(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 41, 'Al-Noor');

        $this->assertSame([], $minimiser->invented('[[C1]] owes the most.'));
        $this->assertSame([], $minimiser->invented('Nothing is owed.'));
    }

    #[Test]
    public function a_stored_map_restores_an_answer_saved_earlier(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 41, 'Al-Noor Trading Co.');

        // The map is stored beside the conversation in Premier's own database so an old answer
        // can still be read. It is never part of an outbound request.
        $later = Minimiser::fromMap($minimiser->map());

        $this->assertSame('Al-Noor Trading Co. owes the most.', $later->restore('[[C1]] owes the most.'));
    }

    #[Test]
    public function an_entity_with_no_name_still_gets_a_token_and_is_never_restored_to_blank(): void
    {
        $minimiser = new Minimiser;
        $token = $minimiser->learn('customer', 41, null);

        $this->assertSame('[[C1]]', $token);
        // Nothing to put back, so the token stays rather than becoming an empty gap in the
        // sentence.
        $this->assertSame('[[C1]] owes the most.', $minimiser->restore('[[C1]] owes the most.'));
    }

    #[Test]
    public function text_with_nothing_learned_passes_through_untouched(): void
    {
        $minimiser = new Minimiser;

        $this->assertTrue($minimiser->isEmpty());
        $this->assertSame('Revenue rose 12%.', $minimiser->apply('Revenue rose 12%.'));
    }

    #[Test]
    public function a_name_with_regex_characters_in_it_is_matched_literally(): void
    {
        // A trading name is free text and can contain anything. Unescaped, this one is a
        // pattern that matches almost nothing — or everything.
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 1, 'A.B.C (Kuwait) Ltd.');

        $this->assertSame('[[C1]] owes 10.', $minimiser->apply('A.B.C (Kuwait) Ltd. owes 10.'));
        $this->assertSame('AxBxC (Kuwait) Ltd. owes 10.', $minimiser->apply('AxBxC (Kuwait) Ltd. owes 10.'));
    }

    #[Test]
    public function a_name_is_matched_whatever_case_it_appears_in(): void
    {
        $minimiser = new Minimiser;
        $minimiser->learn('customer', 1, 'Al-Noor Trading');

        $this->assertSame('[[C1]] owes 10.', $minimiser->apply('AL-NOOR TRADING owes 10.'));
        $this->assertSame('[[C1]] owes 10.', $minimiser->apply('al-noor trading owes 10.'));
    }

    // ─── Contact details ──────────────────────────────────────────────────────────────────

    #[Test]
    public function contact_details_are_removed_rather_than_pseudonymised(): void
    {
        // A token standing for a phone number would still mark where one was. Under protected
        // mode personal contact details do not leave the building in any form.
        $scrubbed = Minimiser::scrubContacts('Call 965 2222 3333 or write to buyer@example.com about the order.');

        $this->assertStringNotContainsString('2222', $scrubbed);
        $this->assertStringNotContainsString('buyer@example.com', $scrubbed);
        $this->assertStringContainsString('[contact removed]', $scrubbed);
        $this->assertStringContainsString('about the order', $scrubbed);
    }

    #[Test]
    public function an_eight_digit_kuwaiti_number_is_caught(): void
    {
        // Eight digits, not ten. A pattern written for North American numbers misses every
        // number in the country this is used in.
        $this->assertStringNotContainsString('22223333', Minimiser::scrubContacts('Mobile 22223333.'));
    }

    #[Test]
    public function a_number_anyone_can_be_called_on_is_caught_however_it_is_written(): void
    {
        foreach ([
            '22223333',
            '965 2222 3333',
            '+965 2222 3333',
            '+96522223333',
            '(965) 22223333',
            '+965-2222-3333',
            'Mobile 22223333.',
        ] as $text) {
            $this->assertStringContainsString('[contact removed]', Minimiser::scrubContacts($text), $text);
        }
    }

    #[Test]
    public function a_money_figure_or_a_date_is_not_mistaken_for_a_phone_number(): void
    {
        // The figures are the point of the question. A pattern loose enough to catch
        // "965 2222 3333" catches "412,556.230" and "2026-05-01" too, and an answer stripped
        // of the numbers it is about is useless in a different way.
        foreach ([
            '412,556.230 KWD',
            '1,250.000',
            '99.750 KWD',
            '2026-05-01',
            'Order 2026-05-01',
            '2026-05-01 10:30',
            'Top 100 products',
            'Order 4521',
            '3.000',
        ] as $text) {
            $this->assertSame($text, Minimiser::scrubContacts($text), $text);
        }
    }

    #[Test]
    public function a_reference_the_model_has_to_cite_is_not_mistaken_for_a_phone_number(): void
    {
        // A document reference is a long run of digits attached to something that is not a
        // digit. It is not a number anyone can be called on, and the model needs it to cite
        // what it read — so what sits immediately before the digits decides.
        foreach ([
            'SO-00012345',
            'INV/2026/00012345',
            'ORDER_12345678',
            'Reference #00012345',
            'See SO-00012345 for the detail',
        ] as $text) {
            $this->assertSame($text, Minimiser::scrubContacts($text), $text);
        }
    }

    #[Test]
    public function the_reference_exception_does_not_let_a_real_number_through(): void
    {
        // A number written with separators matches as one run from its first digit, so the
        // character before it is whatever precedes the number — never one of its own hyphens.
        foreach ([
            'Call 965-22223333 today',
            'Mobile: 2222-3333',
            'Tel +965 2222 3333',
            '(965) 2222 3333',
            '22223333',
        ] as $text) {
            $this->assertStringContainsString(
                '[contact removed]',
                Minimiser::scrubContacts($text),
                $text,
            );
        }
    }
}
