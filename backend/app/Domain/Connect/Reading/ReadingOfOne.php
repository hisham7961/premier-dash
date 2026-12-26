<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Manifest\Reads;
use App\Models\ConnectAccount;

/** One reading of one dataset of one source: what is the same for all its questions. */
final class ReadingOfOne
{
    public function __construct(private readonly AsksAProvider $gate, private readonly ConnectAccount $account, private readonly Asking $asking, private readonly Reads $reads, private readonly string $source, private readonly ?string $currency = null) {}

    /**
     * @param  array<string, scalar|null>  $words
     * @param  array<string, scalar>|null  $turned
     * @param  array<string, scalar|null>  $more
     * @return array{0: Call, 1: Reply}
     */
    public function ask(Asked $asked, array $words, ?array $turned = null, array $more = []): array
    {
        $call = $this->asking->call($asked, ['source' => $this->source, 'currency' => $this->currency, ...$words], $turned, $more);

        return [$call, $this->gate->ask($this->account, $call)];
    }

    /** What a class that makes a report wants to ask. The gate holds it to the manifest like any other. */
    public function say(Call $call): Reply
    {
        return $this->gate->ask($this->account, $call);
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return $this->asking->settings() + ['source' => $this->source];
    }

    /**
     * One further question for a row, where the row says that there is more. What comes back stands in the row at `@name`.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @return list<array{0: mixed, 1: list<mixed>}>
     */
    public function further(Rows $rows, array $slice, mixed $whole): array
    {
        $asked = 0;

        foreach ($slice as $nth => [$raw, $around]) {
            foreach (is_array($raw) ? $this->reads->then : [] as $name => $then) {
                if ($then['only_if'] !== null && in_array(Place::read($then['only_if'])->in($raw, $around, $whole)[1], [null, false, 0, '0', '', []], true)) {
                    continue;
                }

                if (++$asked > Reader::MOST_THEN) {
                    throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_questions');
                }

                try {
                    $key = $rows->key($raw, $around, $whole, $nth);
                } catch (Unread) {
                    $key = null;
                }

                // Without a number of its own the row is laid aside further on.
                if ($key === null) {
                    continue;
                }

                $slice[$nth][0]['@'.$name] = $this->toTheEnd($then, $key, $asked);
            }
        }

        return $slice;
    }

    /**
     * What a further question brings, with all its pages where the manifest says that it has some. A part of them would
     * pass for all: the items of a payout that has more than one page do not come to its amount.
     *
     * @param  array{ask: Asked, only_if: ?string, pages: ?array<string, mixed>, size: ?int}  $then
     * @param  int  $asked  how many further questions this slice has brought so far
     */
    private function toTheEnd(array $then, string $key, int &$asked): mixed
    {
        $size = $then['size'] ?? $this->reads->size;
        $place = Place::read((string) $then['ask']->rows);

        if ($then['pages'] === null) {
            [, $reply] = $this->ask($then['ask'], ['key' => $key, 'size' => $size]);

            return is_array($reply->body) && $reply->body !== [] ? $place->in($reply->body)[1] : [];
        }

        $pages = new Pages($then['pages'], $size);
        [$at, $all, $before] = [$pages->first(), [], null];

        while (true) {
            $put = $pages->put($at);
            [$call, $reply] = $this->ask($then['ask'], [...$put['words'], 'key' => $key, 'size' => $size], $put['turned'], $put['more']);
            $rows = $reply->body === [] ? [] : array_column(is_array($reply->body) ? $place->rowsIn($reply->body) ?? throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape') : [], 0);
            $these = $rows === [] ? null : hash('sha256', serialize($rows));

            if ($these !== null && $these === $before) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'page_repeats');
            }

            $all = [...$all, ...$rows];
            $next = $pages->next($call, $reply, $at, count($rows), count($all));

            if ($next === null) {
                return ($told = $pages->toldRows($reply)) !== null && count($all) < $told ? throw new Refused(Refused::NOT_AN_ANSWER, 'total_does_not_fit') : $all;
            }

            if (++$asked > Reader::MOST_THEN) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_questions');
            }

            [$at, $before] = [$next, $these];
        }
    }
}
