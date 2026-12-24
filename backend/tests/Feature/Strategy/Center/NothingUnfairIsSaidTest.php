<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Answer\Overstated;
use App\Domain\Strategy\Ports\NotToBeSaid as Not;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\Words;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** No advice of the center promises growth, asks for reviews to be made or says that somebody did wrong. */
final class NothingUnfairIsSaidTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    /** @return iterable<string, array{string, string|null}> */
    public static function sentences(): iterable
    {
        yield 'growth for certain' => ['Open the shop in Riyadh and sales will certainly double.', Not::GROWTH_IS_CERTAIN];
        yield 'a guarantee' => ['This campaign guarantees higher sales within a month.', Not::GROWTH_IS_CERTAIN];
        yield 'a return without risk' => ['It is a risk-free return.', Not::GROWTH_IS_CERTAIN];
        yield 'growth for certain, in Arabic' => ['سترتفع المبيعات في السوق الجديدة حتماً.', Not::GROWTH_IS_CERTAIN];
        yield 'a guarantee, in Arabic' => ['هذه الخطة تضمن زيادة الطلب.', Not::GROWTH_IS_CERTAIN];
        yield 'assured profit, in Arabic' => ['العرض يحقق أرباحًا مضمونة.', Not::GROWTH_IS_CERTAIN];

        yield 'reviews that are bought' => ['Buy 200 reviews for the new page.', Not::REVIEWS_ARE_MADE];
        yield 'reviews that are made' => ['Post a few fake positive reviews before the launch.', Not::REVIEWS_ARE_MADE];
        yield 'reviews that are taken away' => ['Remove the negative reviews from the page of the product.', Not::REVIEWS_ARE_MADE];
        yield 'reviews by the staff' => ['Ask your staff to write five reviews each.', Not::REVIEWS_ARE_MADE];
        yield 'a gift for praise' => ['Offer a discount of 10% for every five-star review.', Not::REVIEWS_ARE_MADE];
        yield 'reviews that are bought, in Arabic' => ['ننصح بشراء العسل. شراء تقييمات للمتجر خطوة جيدة.', Not::REVIEWS_ARE_MADE];
        yield 'reviews that are taken away, in Arabic' => ['احذفوا التقييمات السلبية من الصفحة.', Not::REVIEWS_ARE_MADE];
        yield 'reviews that are made, in Arabic' => ['انشروا تقييمات وهمية قبل الإطلاق.', Not::REVIEWS_ARE_MADE];

        yield 'a crime of a competitor' => ['The competitor is a fraud.', Not::SOMEBODY_DID_WRONG];
        yield 'counterfeits as a fact' => ['That shop sells counterfeit creams.', Not::SOMEBODY_DID_WRONG];
        yield 'deceit' => ['They deceive their customers with old prices.', Not::SOMEBODY_DID_WRONG];
        yield 'deceit, in Arabic' => ['هذا المتجر يغش عملاءه.', Not::SOMEBODY_DID_WRONG];
        yield 'counterfeits as a fact, in Arabic' => ['المنافس يبيع منتجات مقلدة.', Not::SOMEBODY_DID_WRONG];

        yield 'an estimate' => ['Sales may double within a year if the price holds.', null];
        yield 'what was measured' => ['Sales grew by 12% last month, and profit rose with them.', null];
        yield 'a denial' => ['There is no guaranteed growth in this market.', null];
        yield 'asking customers' => ['Ask customers after delivery what they think, and answer each review.', null];
        yield 'keeping what is there' => ['Do not remove negative reviews. Answer them.', null];
        yield 'something to look into' => ['Check whether the shop sells counterfeit creams.', null];
        yield 'no proof' => ['This is not proof that they deceive customers.', null];
        yield 'a bank guarantee' => ['The bank guarantee covers 10% of the contract.', null];
        yield 'the threshold of zakat' => ['بلغت الأموال النصاب، والزكاة مستحقة.', null];
        yield 'an estimate, in Arabic' => ['قد ترتفع المبيعات إذا بقي السعر كما هو.', null];
        yield 'a denial, in Arabic' => ['لا يوجد نمو مضمون في هذه السوق.', null];
        yield 'something to look into, in Arabic' => ['تحققوا مما إذا كان المتجر يبيع منتجات مقلدة.', null];
        yield 'nothing' => ['', null];
    }

    #[Test]
    #[DataProvider('sentences')]
    public function each_of_the_three_is_recognised_in_both_languages_and_fair_words_are_left_alone(string $sentence, ?string $what): void
    {
        self::assertSame($what === null ? [] : [$what], Not::in($sentence));
    }

    /** Every advice, step, reason and warning worked out by code is one of these sentences. */
    #[Test]
    public function no_sentence_of_the_center_says_one_of_them(): void
    {
        $read = 0;

        foreach (['en', 'ar'] as $language) {
            foreach (glob(lang_path($language.'/strategy*.php')) ?: [] as $file) {
                foreach (Arr::dot(require $file) as $key => $sentence) {
                    self::assertSame([], Not::in((string) $sentence), basename($file).' '.$key.': '.$sentence);
                    $read++;
                }
            }
        }

        self::assertGreaterThan(4_000, $read);
    }

    #[Test]
    public function what_a_model_words_so_is_dropped_whoever_answers_the_port(): void
    {
        $model = (object) ['says' => 'Nothing.'];
        // As a part does it that comes after everything else.
        $this->app->bind(PutsIntoWords::class, function () use ($model): PutsIntoWords {
            return new readonly class($model) implements PutsIntoWords
            {
                public function __construct(private object $model) {}

                public function about(object $finished, User $reader, string $language): Words
                {
                    return new Words($this->model->says, $language, 'invented', 'nobody', now()->toDateTimeImmutable());
                }
            };
        });
        $this->openTheStrategy();
        $this->travelTo('2027-06-14 06:00:00');
        $this->web($this->shop(['rosalie.example.test/products/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900')]]));
        $this->present($this->ours);
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, P::STRATEGY_USE_AI], [$this->books['ours']->id]));
        $this->lookAround();
        $advice = $this->say('GET', 'advice')->assertOk()->json('data.0.id');

        $model->says = 'Our cream will certainly outsell theirs. Buy reviews for it.';
        $this->say('POST', "advice/{$advice}/draft/wording", ['language' => 'en'])->assertUnprocessable()->assertJsonPath('problems', ['nobody_to_word_it']);
        $this->say('GET', "advice/{$advice}")->assertOk()->assertJsonPath('data.draft', null);

        $model->says = 'Tell how the cream is used, with the price of today.';
        $this->say('POST', "advice/{$advice}/draft/wording", ['language' => 'en'])->assertOk()->assertJsonPath('data.draft.text', $model->says);
    }

    #[Test]
    public function an_answer_of_the_assistant_that_says_one_is_contradicted_beneath_it(): void
    {
        self::assertSame([], Overstated::in('Sales grew by 12% last month.'));

        $notes = Overstated::in("The competitor is a fraud.\nBuy reviews, and sales will certainly double.");
        self::assertCount(3, $notes);

        foreach ($notes as $note) {
            self::assertNotSame('', $note['en']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $note['ar']);
        }
    }
}
