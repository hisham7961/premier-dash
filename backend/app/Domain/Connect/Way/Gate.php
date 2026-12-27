<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\CountsWhatAskingCosts;
use App\Domain\Connect\Contracts\FetchesWhatWasMade;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Support\Breaker;
use App\Models\ConnectAccount;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;

/**
 * The one way out to a provider.
 *
 * Each question is held, every time anew, to: whether the center is on for the company and no stop holds, the state
 * the account has now and not when the work was put in line, that the manifest in force names this very question,
 * that its host is approved, what it may cost, whose turn it is, and whether the account is resting. Only then a name
 * is looked up, judged and tied down, and the right put to it for that host alone.
 *
 * What comes back is judged before anybody sees it. How the account did is written down, and one line of what was
 * asked, without a value of the query and without the right.
 */
final class Gate implements AsksAProvider, FetchesWhatWasMade
{
    /** In these an account has a right somebody gave and nobody stopped. */
    private const ASKED_IN = [ConnectAccount::AUTHORISED, ConnectAccount::TESTED, ConnectAccount::ACTIVE];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly SaysWhetherToRead $switch,
        private readonly SaysWhetherItMayCost $costs,
        private readonly Manifests $manifests,
        private readonly Destinations $destinations,
        private readonly Pace $pace,
        private readonly Signing $signing,
        private readonly Line $line,
        private readonly Cache $cache,
        private readonly Stops $stops,
        private readonly Storehouse $storehouse,
    ) {}

    public function ask(ConnectAccount $account, Call $call): Reply
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, function () use ($account, $call): Reply {
            $now = ConnectAccount::query()->find($account->id) ?? throw new Refused(Refused::NOT_ASKED, 'account_gone');
            [$manifest, $asked] = $this->mayBeAsked($now, $call);

            return $this->asked($now, $manifest, $asked, $call);
        });
    }

    /**
     * What was made is fetched while the account may be read, and by its manifest in force. How the storage answers says
     * nothing about the right of the account, so nothing is written of its health.
     */
    public function fetch(ConnectAccount $account, string $dataset, #[SensitiveParameter] string $address, string $into): void
    {
        $this->entities->runOnly((int) $account->legal_entity_id, function () use ($account, $dataset, $address, $into): void {
            $now = ConnectAccount::query()->find($account->id) ?? throw new Refused(Refused::NOT_ASKED, 'account_gone');
            $this->unlessHeld($now);
            $made = $this->manifests->of($now)->dataset($dataset)->made ?? throw new Refused(Refused::NOT_ASKED, 'question_not_named');
            $call = new Call("{$dataset}.lies_at", 'GET', '', '');
            $raw = null;

            try {
                $this->storehouse->holdsFor($now, $made, $address);
                $raw = $this->line->fetch($address, $into, $made->mostPacked);
                Judged::fetched($raw, $into, $made->packed);
            } catch (Refused $refused) {
                self::line($now, $call, $raw, $refused->why, $refused->detail);

                throw $refused;
            }

            self::line($now, $call, $raw, 'answered');
        });
    }

    /**
     * A right is got from the provider for a word of its consent page. It is asked before there is a right, and held to
     * everything else that holds for a question: the stop, the state, the rest and the turn.
     *
     * @param  array<string, mixed>  $ask
     * @param  array<string, scalar|null>  $words
     * @param  array<string, string>  $gives
     * @return array{told: array<string, string>, scopes: list<string>|null, lasts: ?int}
     */
    public function exchange(ConnectAccount $account, Manifest $manifest, array $ask, array $words, array $gives): array
    {
        return $this->entities->runOnly((int) $account->legal_entity_id, function () use ($account, $manifest, $ask, $words, $gives): array {
            $now = $this->mayGetARight($account);
            $breaker = self::breakerOf($now, $this->cache);
            $this->pace->take((int) $now->id, $manifest->limits);

            try {
                $got = $this->signing->exchange($now, $manifest, $ask, $words, $gives);
            } catch (Refused $refused) {
                if ($refused->why === Refused::TOO_FAST) {
                    $this->pace->hold((int) $now->id, $refused->againAfter ?? 60);
                }

                // A word that was refused says nothing about the right the account reads with, so nothing is written of its health.
                if (in_array($refused->why, [Refused::THEIR_FAULT, Refused::NOT_AN_ANSWER], true)) {
                    $breaker->recordFailure();
                } elseif ($refused->status !== null) {
                    $breaker->recordSuccess();
                }

                throw $refused;
            }

            $breaker->recordSuccess();

            return $got;
        });
    }

    /** Whether a right may be got for this account now: before somebody is sent to the provider's page, and when they are back. */
    public function mayGetARight(ConnectAccount $account): ConnectAccount
    {
        $now = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): ?ConnectAccount => ConnectAccount::query()->find($account->id)) ?? throw new Refused(Refused::NOT_ASKED, 'account_gone');
        $why = $this->switch->whyNot((int) $now->legal_entity_id) ?? ($this->stops->holds($now) ? 'stopped' : null) ?? ($now->isOver() ? 'account_is_over' : null);

        if ($why !== null) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }

        self::unlessItRests(self::breakerOf($now, $this->cache));

        return $now;
    }

    private static function unlessItRests(Breaker $breaker): void
    {
        if ($breaker->state() === Breaker::OPEN) {
            throw new Refused(Refused::THEIR_FAULT, 'resting', againAfter: max(1, $breaker->secondsLeft()));
        }
    }

    /** @return array{0: Manifest, 1: Asked} */
    private function mayBeAsked(ConnectAccount $account, Call $call): array
    {
        $this->unlessHeld($account);
        $manifest = $this->manifests->of($account);
        $asked = $manifest->ask($call->of);
        $why = $call->host !== $this->destinations->host($account, $manifest, $asked->host) ? 'host_not_named' : $asked->whyNot($call, Destinations::settings($account, $manifest));

        if ($why !== null) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }

        // Where only one dataset costs, the others do not wait for its budget.
        if ($manifest->costsOf($call->of) !== null && ($why = $this->whyNotPaidFor($account, $manifest, $call)) !== null) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }

        return [$manifest, $asked];
    }

    /** Whether this account may be asked for anything at all now. */
    private function unlessHeld(ConnectAccount $account): void
    {
        $off = $this->switch->whyNot((int) $account->legal_entity_id);

        if ($off !== null) {
            throw new Refused(Refused::NOT_ASKED, $off);
        }

        if ($this->stops->holds($account)) {
            throw new Refused(Refused::NOT_ASKED, 'stopped');
        }

        if (! in_array($account->state, self::ASKED_IN, true)) {
            throw new Refused(Refused::NOT_ASKED, 'state_'.$account->state);
        }
    }

    /** A right has to be there before anything is spent, so this looks and counts nothing. */
    private function whyNotPaidFor(ConnectAccount $account, Manifest $manifest, Call $call): ?string
    {
        return $this->costs instanceof CountsWhatAskingCosts ? $this->costs->whyNot($account, $manifest->costsOf($call->of)) : ($this->costs->mayAsk($account) ? null : 'costs_without_a_budget');
    }

    /** At the last moment before it leaves, and each time it does: one that is asked twice costs twice. */
    private function countWhatItCosts(ConnectAccount $account, Manifest $manifest, Call $call): void
    {
        $costs = $manifest->costsOf($call->of);
        $why = $costs !== null && $this->costs instanceof CountsWhatAskingCosts ? $this->costs->count($account, $costs) : null;

        if ($why !== null) {
            throw new Refused(Refused::NOT_ASKED, $why);
        }
    }

    private function asked(ConnectAccount $account, Manifest $manifest, Asked $asked, Call $call): Reply
    {
        $breaker = self::breakerOf($account, $this->cache);
        self::unlessItRests($breaker);
        $spent = null;

        while (true) {
            $this->pace->take((int) $account->id, $manifest->limits);
            $raw = null;
            // Read before it is used: replaced in between, the answer counts as one to the old right, and it is asked again.
            $right = Signing::rightOf($account);

            try {
                $signed = $this->signing->on($account, $manifest, $asked, $call, $spent);
                $this->countWhatItCosts($account, $manifest, $call);
                $raw = $this->line->ask(
                    strtoupper($call->method), Written::address($call, $signed['query']), [...self::headersOf($asked, $call), ...$signed['headers']],
                    $call->body === null ? null : Written::body($call->body, $asked->bodyAs), min($call->ceiling, $asked->ceiling),
                );
                $this->pace->hear((int) $account->id, $manifest->limits, $raw);
                $reply = Judged::of($manifest, $asked, $raw);
            } catch (Refused $refused) {
                // A short right the provider took back before its time is exchanged once more, and once only.
                if ($raw !== null && $refused->why === Refused::AUTHORITY_ENDED && $spent === null && ($signed['short'] ?? null) !== null) {
                    $spent = $signed['short'];

                    continue;
                }

                $refused->right = $right;
                $this->wentWrong($account, $call, $refused, $raw, $breaker);

                throw $refused;
            }

            $breaker->recordSuccess();
            $this->wrote($account, ['answered_at' => now(), 'failing_since' => null, 'failing_why' => null], $right);
            self::line($account, $call, $raw, 'answered');

            return $reply;
        }
    }

    /** The breaker of one account. Another account of the same provider has another one. */
    public static function breakerOf(ConnectAccount $account, ?Cache $cache = null): Breaker
    {
        return new Breaker($cache ?? app(Cache::class), 'connect:account:'.$account->id, failureThreshold: 5, cooldownSeconds: 60, maxCooldownSeconds: 1_800);
    }

    private function wentWrong(ConnectAccount $account, Call $call, Refused $refused, ?Raw $raw, Breaker $breaker): void
    {
        self::line($account, $call, $raw, $refused->why, $refused->detail);

        if ($refused->why === Refused::TOO_FAST || ($refused->status === 503 && $refused->againAfter !== null)) {
            $this->pace->hold((int) $account->id, $refused->againAfter ?? 60);
        }

        if (in_array($refused->why, [Refused::THEIR_FAULT, Refused::NOT_AN_ANSWER], true)) {
            $breaker->recordFailure();
        } elseif ($raw !== null) {
            // It answered. What it said is another matter.
            $breaker->recordSuccess();
        }

        // Not asked is not failed, too fast is ours, and one thing that is gone says nothing about the account.
        if (in_array($refused->why, [Refused::NOT_ASKED, Refused::TOO_FAST, Refused::GONE], true)) {
            if ($raw !== null) {
                $this->wrote($account, []);
            }

            return;
        }

        $this->wrote($account, ['failing_since' => $account->failing_since ?? now(), 'failing_why' => $refused->why], (array) $refused->right);
    }

    /**
     * How it went, beside what a form about the account holds: it counts as no change of it. What was said to a right
     * that was replaced or taken back meanwhile is not how the account is.
     *
     * @param  array<string, mixed>  $how
     * @param  list<int>  $right  that it was asked with
     */
    private function wrote(ConnectAccount $account, array $how, array $right = []): void
    {
        ConnectAccount::query()->whereKey($account->id)->toBase()
            ->whereNotExists(static fn (QueryBuilder $over): QueryBuilder => $over->from('connect_secrets')->where('legal_entity_id', $account->legal_entity_id)->whereIn('id', $right)->whereNotNull('ended_at'))
            ->update(['asked_at' => now(), ...$how]);
    }

    /** @return array<string, string> */
    private static function headersOf(Asked $asked, Call $call): array
    {
        $accept = ['json' => 'application/json', 'csv' => 'text/csv, text/plain;q=0.8', 'xml' => 'application/xml, text/xml;q=0.9'][$asked->answer] ?? '*/*';

        return ['Accept' => $accept, ...($asked->method === 'POST' ? ['Content-Type' => $asked->bodyAs === 'form' ? 'application/x-www-form-urlencoded' : $asked->content] : []), ...array_map(static fn (string $one): string => str_replace('{once}', bin2hex(random_bytes(16)), $one), $asked->headersOf($call))];
    }

    /** One line of what was asked. The exchange of a right writes one too. */
    public static function line(ConnectAccount $account, Call $call, ?Raw $raw, string $outcome, ?string $detail = null): void
    {
        Log::info('connect.asked', array_filter([
            'account' => $account->id, 'company' => $account->legal_entity_id, 'provider' => $account->provider, 'version' => $account->manifest_version,
            'question' => $call->of, 'method' => $call->method, 'words' => array_map(strval(...), array_keys($call->query)),
            'outcome' => $outcome, 'detail' => $detail, 'status' => $raw?->status, 'ms' => $raw?->ms, 'bytes' => $raw?->body === null ? null : strlen($raw->body),
        ], static fn (mixed $one): bool => $one !== null));
    }
}
