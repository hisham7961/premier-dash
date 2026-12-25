<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\NamesItsPayer;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\Address;
use App\Domain\Research\WebSearch;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Asks the free ways first, and then at the most one that costs money.
 *
 * Which one that is, is settled before anybody is asked: the search service where it is on and looks
 * for this kind of page, and otherwise the model with web search where that is on. When it fails the other is not asked in its place, because
 * nobody agreed to pay twice. A hit is a lead: it says where to read, and nothing about what stands there.
 */
final class Searches implements WebSearch
{
    /**
     * @param  list<FindsPages>  $free  in the order they are asked
     * @param  list<FindsPages>  $paid  the first that is turned on is the one
     */
    public function __construct(
        private readonly KillSwitch $switch,
        private readonly HostRules $rules,
        private readonly array $free,
        private readonly array $paid,
    ) {}

    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        $off = $this->switch->whyNot();

        if ($off !== null) {
            return new SearchAnswer(SearchAnswer::PAUSED, reason: $off);
        }

        if (! Words::mayGoOut($request->words)) {
            return new SearchAnswer(SearchAnswer::FAILED, reason: SearchWhy::NOT_THESE_WORDS);
        }

        if (! $allowance->take(Allowance::SEARCHES, 1)) {
            return new SearchAnswer(SearchAnswer::OVER_BUDGET, reason: $allowance->why());
        }

        $answers = [];
        $hits = [];

        foreach ($this->free as $way) {
            $why = $way->whyNot();
            $answers[] = $answer = $why === null ? $way->find($request, $allowance) : new SearchAnswer(SearchAnswer::NO_PROVIDER, adapter: $way->key(), reason: $why);
            $hits = $this->joined($hits, $answer->hits, $request->most);
        }

        $wide = null;

        if (count($hits) < $request->most) {
            $wide = $this->wide($request, $allowance);
            $answers[] = $wide;
            $hits = $this->joined($hits, $wide->hits, $request->most);
        }

        return $this->told($answers, $wide, $hits);
    }

    /**
     * What so many searches may cost at the most, in US dollars and in tokens of a model, by the dearest way that could
     * be asked now. Lists and the sites themselves cost nothing, and where nothing else is turned on it comes to that.
     *
     * @return array{0: string, 1: int}
     */
    public function mostFor(int $searches): array
    {
        $ways = array_filter($this->paid, static fn (FindsPages $way): bool => $way->whyNot() === null);
        $dearest = static fn (string $of): int => $ways === [] ? 0 : max(array_map(static fn (FindsPages $way): int => $of === 'money' ? $way->price() : $way->tokens(), $ways));

        return [BigDecimal::of($dearest('money') * $searches)->dividedBy(1_000_000, 6, RoundingMode::Up)->__toString(), $dearest('tokens') * $searches];
    }

    private function wide(SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        $why = null;
        $by = null;

        foreach ($this->paid as $way) {
            if ($allowance instanceof NamesItsPayer && ! $allowance->reaches($way->key())) {
                continue;
            }

            $no = $way->whyNot($allowance);

            if ($no === SearchWhy::TURNED_OFF) {
                $why ??= $no;

                continue;
            }

            if (! $way->finds($request->kind)) {
                [$why, $by] = [SearchWhy::NO_LIST_FOR_THIS, $way->key()];

                continue;
            }

            // The free ways took their time, and somebody may have stopped everything meanwhile.
            $off = $this->switch->whyNot();

            return match (true) {
                $off !== null => new SearchAnswer(SearchAnswer::PAUSED, adapter: $way->key(), reason: $off),
                $no === SearchWhy::DAY_IS_FULL => new SearchAnswer(SearchAnswer::OVER_BUDGET, adapter: $way->key(), reason: $no),
                $no !== null => new SearchAnswer(SearchAnswer::NO_PROVIDER, adapter: $way->key(), reason: $no),
                ! $request->mayPay => new SearchAnswer(SearchAnswer::NO_PROVIDER, adapter: $way->key(), reason: SearchWhy::NOT_ALLOWED_TO_PAY),
                ! $allowance->take(Allowance::MONEY, $way->price()) => new SearchAnswer(SearchAnswer::OVER_BUDGET, adapter: $way->key(), reason: $allowance->why()),
                default => $this->whatWasPaidFor($way, $request, $allowance),
            };
        }

        return new SearchAnswer(SearchAnswer::NO_PROVIDER, adapter: $by, reason: $why ?? SearchWhy::TURNED_OFF);
    }

    /** What was paid for and then asked of nobody, because somebody else took the last search of the day, is not spent. */
    private function whatWasPaidFor(FindsPages $way, SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        $answer = $way->find($request, $allowance);

        if ($allowance instanceof RunAllowance && in_array($answer->state, [SearchAnswer::OVER_BUDGET, SearchAnswer::NO_PROVIDER], true)) {
            $allowance->wasNotAsked();
        }

        return $answer;
    }

    /**
     * @param  list<SearchAnswer>  $answers
     * @param  list<SearchHit>  $hits
     */
    private function told(array $answers, ?SearchAnswer $wide, array $hits): SearchAnswer
    {
        $asked = array_values(array_map(static fn (SearchAnswer $one): array => [
            'adapter' => (string) $one->adapter, 'state' => $one->state, 'reason' => $one->reason, 'hits' => count($one->hits),
        ], array_filter($answers, static fn (SearchAnswer $one): bool => $one->adapter !== null)));
        $answered = array_values(array_filter($answers, static fn (SearchAnswer $one): bool => $one->state === SearchAnswer::ANSWERED));

        if ($answered === []) {
            // The way to the whole web says more about why there is no answer than a list that is empty.
            $last = $wide ?? $answers[array_key_last($answers)];

            return new SearchAnswer($last->state, adapter: $last->adapter, reason: $last->reason, asked: $asked, by: $last->by);
        }

        $by = array_find($answered, static fn (SearchAnswer $one): bool => $one->hits !== []) ?? $answered[0];
        // Lists were looked through and the web was not. That is no "nothing there".
        $isPart = $wide !== null && $wide->state !== SearchAnswer::ANSWERED;

        return new SearchAnswer(SearchAnswer::ANSWERED, $hits, $by->adapter, $wide?->cost, $wide?->currency, $isPart ? SearchWhy::ONLY_KNOWN_PLACES : null, $asked, $wide->said ?? [], $wide?->by);
    }

    /**
     * Without the addresses that are none, those that are never read, and what is there already.
     *
     * @param  list<SearchHit>  $hits
     * @param  list<SearchHit>  $more
     * @return list<SearchHit>
     */
    private function joined(array $hits, array $more, int $most): array
    {
        $seen = array_fill_keys(array_map(static fn (SearchHit $one): string => $one->address, $hits), true);

        foreach ($more as $one) {
            $to = Address::of($one->address);

            if ($to === null || $to->hasNoEnd() || isset($seen[$to->url]) || count($hits) >= $most || $this->rules->whyNot($to) !== null) {
                continue;
            }

            $seen[$to->url] = true;
            $hits[] = new SearchHit($to->url, self::line($one->title, 200), self::line($one->snippet, 300));
        }

        return $hits;
    }

    private static function line(string $said, int $length): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(mb_scrub($said)), ENT_QUOTES | ENT_HTML5))), 0, $length);
    }
}
