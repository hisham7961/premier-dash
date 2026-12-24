<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Reputation;

use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\Stops;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\PublicTerm;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\StrategyMention;

/**
 * Looks for public pages that name us. Only words a person marked as public leave this platform, and what a
 * search names is read before it counts.
 */
final readonly class MentionScout
{
    private const MOST_SEARCHES = 6;

    private const MOST_PAGES = 20;

    /** Mentions that are looked at again, the oldest look first, so that what changed there is seen. */
    private const MOST_AGAIN = 10;

    private const AGAIN_AFTER_DAYS = 6;

    private const PURPOSE = 'presence';

    public function __construct(private WebSearch $search, private PageReader $pages, private Mentions $mentions) {}

    /** @return array{searches: int, pages: int, new: int, is_over: bool, could_not: list<Said>} */
    public function look(Knowledge $who, RunAllowance $allowance, Turn|\DateTimeInterface|null $until = null): array
    {
        $told = ['searches' => 0, 'pages' => 0, 'new' => 0, 'is_over' => false, 'could_not' => []];
        $terms = self::terms($who);
        $terms === [] && $told['could_not'][] = Said::of('strategy_presence.turn.no_public_name');
        $ours = OurSide::of($who);
        $addresses = StrategyMention::query()->whateverItNeeds()->where('last_seen_on', '<', now()->subDays(self::AGAIN_AFTER_DAYS)->toDateString())->where('state', '!=', StrategyMention::SET_ASIDE)
            ->where(static fn ($any) => $any->whereNull('looked_at')->orWhere('looked_at', '<', now()->subDays(self::AGAIN_AFTER_DAYS)))
            ->orderByRaw('greatest(looked_at, last_seen_on::timestamptz)')->orderBy('id')->limit(self::MOST_AGAIN)->pluck('address')->all();

        foreach (array_slice(self::asks($terms, $ours->markets), 0, self::MOST_SEARCHES) as $ask) {
            $answer = $this->search->find(new SearchRequest(...$ask, mayPay: $allowance->mayPay(RunAllowance::PAID_SEARCH)), $allowance);
            $allowance->heardSearch($answer);

            if ($answer->state !== SearchAnswer::ANSWERED) {
                $told['could_not'][] = Said::of('strategy_presence.turn.search_'.$answer->state);
                $told['is_over'] = in_array($answer->state, [SearchAnswer::PAUSED, SearchAnswer::OVER_BUDGET], true);

                break;
            }

            $told['searches']++;
            $addresses = [...$addresses, ...array_map(static fn ($hit): string => $hit->address, $answer->hits)];
        }

        foreach (array_slice(array_values(array_unique(array_filter($addresses, static fn (string $one): bool => ! $ours->isOurs($one)))), 0, self::MOST_PAGES) as $address) {
            if (Turn::isOver($until)) {
                $told['is_over'] = true;

                break;
            }

            $read = $this->pages->read(new PageRequest($address, self::PURPOSE), $allowance);
            $allowance->heard($read);

            if (Stops::theRound($read)) {
                $told['is_over'] = true;

                break;
            }

            // Also a page that is gone, or a site that rests, has had its look, and the next ones come before it.
            StrategyMention::query()->whateverItNeeds()->where('address_digest', hash('sha256', $address))->update(['looked_at' => now()]);

            $told['pages'] += $read->hasAPage() ? 1 : 0;
            $mention = $read->version === null ? null : $this->mentions->take($who, $read->version, 'search');
            $told['new'] += $mention?->wasRecentlyCreated === true ? 1 : 0;
        }

        $told['could_not'] = array_values(array_unique($told['could_not'], SORT_REGULAR));

        return $told;
    }

    /** @return list<PublicTerm> */
    public static function terms(Knowledge $who): array
    {
        $of = [Section::BRANDS => 0, Section::IDENTITY => 1, Section::ALIASES => 2];
        $terms = array_values(array_filter([...$who->publicTerms('en'), ...$who->publicTerms('ar')], static fn (PublicTerm $one): bool => isset($of[$one->section])));
        usort($terms, static fn (PublicTerm $a, PublicTerm $b): int => $of[$a->section] <=> $of[$b->section]);

        return $terms;
    }

    /**
     * Each name among all pages, the news and the shops, where we sell. With more names than one round can ask
     * for, each week begins with other ones.
     *
     * @param  list<PublicTerm>  $terms
     * @param  list<string>  $markets
     * @return list<array{words: string, language: string, country: string|null, kind: string}>
     */
    private static function asks(array $terms, array $markets): array
    {
        $all = [];

        $first = $terms === [] ? 0 : (intdiv(self::MOST_SEARCHES, 3) * (int) now()->isoWeek()) % count($terms);

        foreach ([...array_slice($terms, $first), ...array_slice($terms, 0, $first)] as $one) {
            foreach ([SearchRequest::PAGES, SearchRequest::NEWS, SearchRequest::SHOPS] as $kind) {
                $all[] = ['words' => '"'.str_replace('"', '', $one->term).'"', 'language' => $one->language, 'country' => $one->market ?? $markets[0] ?? null, 'kind' => $kind];
            }
        }

        return $all;
    }
}
