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
use Carbon\CarbonImmutable;
use Generator;

/** One reading of one dataset of one source: what is the same for all its questions. */
final class ReadingOfOne
{
    private int $asked = 0;

    public function __construct(private readonly AsksAProvider $gate, private readonly ConnectAccount $account, private readonly Asking $asking, private readonly Reads $reads, private readonly string $source, private readonly ?string $currency, public readonly CarbonImmutable $readAt) {}

    /**
     * @param  array<string, scalar|null>  $words
     * @param  array<string, scalar>|null  $turned
     * @param  array<string, scalar|null>  $more
     * @return array{0: Call, 1: Reply}
     */
    public function ask(Asked $asked, array $words, ?array $turned = null, array $more = []): array
    {
        $call = $this->asking->call($asked, ['source' => $this->source, 'currency' => $this->currency, ...$words], $turned, $more);

        $this->asked++;

        return [$call, $this->gate->ask($this->account, $call)];
    }

    /** @var array<string, array<string, list<mixed>>>|null what stands beside the rows of this span, by question and by what they have in common */
    private ?array $beside = null;

    /** Another span has other things beside it. */
    public function anotherSpan(): void
    {
        $this->beside = null;
    }

    /**
     * What another question tells of the same rows, put into each at `@name`: a list, and an empty one where nothing was
     * told of it. Each question is asked once for a span and to its end.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @param  array<string, scalar|null>  $words  those of the span
     * @return list<array{0: mixed, 1: list<mixed>}>
     */
    public function beside(array $slice, mixed $whole, array $words): array
    {
        if ($this->beside === null) {
            $this->beside = [];

            foreach ($this->reads->beside as $name => $one) {
                $this->beside[$name] = [];

                foreach ($this->toTheEnd($one, $words) as $told) {
                    $this->beside[$name][self::common(array_values($one['on']), $told, [], null) ?? throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape')][] = $told;
                }
            }
        }

        foreach ($slice as $nth => [$raw, $around]) {
            foreach (is_array($raw) ? $this->reads->beside : [] as $name => $one) {
                $slice[$nth][0]['@'.$name] = $this->beside[$name][self::common(array_keys($one['on']), $raw, $around, $whole) ?? ''] ?? [];
            }
        }

        return $slice;
    }

    /**
     * @param  list<string>  $places
     * @param  list<mixed>  $around
     */
    private static function common(array $places, mixed $row, array $around, mixed $whole): ?string
    {
        $values = array_map(static fn (string $place): mixed => Place::read($place)->in($row, $around, $whole)[1], $places);

        return array_all($values, static fn (mixed $one): bool => is_scalar($one)) ? (string) json_encode(array_map(strval(...), $values)) : null;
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
     * The further questions of each row, where the row says that there is more. What comes back stands in the row at
     * `@name`. The rows come back in parts, so that what is finished can be kept before the next questions are asked.
     * One that has more to it than can be read is laid aside, and those behind it are read on.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @return Generator<int, array{0: list<array{0: mixed, 1: list<mixed>}>, 1: list<array{key: ?string, why: string, field: ?string, given: ?string}>, 2: ?string}>
     *                                                                                                                                                                the last is the number of the row this part ends with, null where nothing comes after
     */
    public function further(Rows $rows, array $slice, mixed $whole): Generator
    {
        [$ready, $aside, $from, $last] = [[], [], $this->asked, array_key_last($slice)];

        foreach ($slice as $nth => [$raw, $around]) {
            // Without a number of its own the row is laid aside further on.
            $key = $rows->keyOrNone($raw, $around, $whole, $nth);

            try {
                $ready[] = [is_array($raw) && $key !== null ? $this->answered($raw, $around, $whole, $key) : $raw, $around];
            } catch (Refused $refused) {
                $refused->detail === 'too_many_questions' || throw $refused;
                $aside[] = ['key' => $key, 'why' => 'too_long', 'field' => null, 'given' => null];
            }

            if ($nth !== $last && $key !== null && $this->asked - $from >= Reader::THEN_A_PART) {
                yield [$ready, $aside, $key];
                [$ready, $aside, $from] = [[], [], $this->asked];
            }
        }

        yield [$ready, $aside, null];
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @param  list<mixed>  $around
     * @return array<array-key, mixed>
     */
    private function answered(array $raw, array $around, mixed $whole, string $key): array
    {
        $told = $raw;

        foreach ($this->reads->then as $name => $then) {
            if ($then['only_if'] === null || ! in_array(Place::read($then['only_if'])->in($raw, $around, $whole)[1], [null, false, 0, '0', '', []], true)) {
                $told['@'.$name] = $this->toTheEnd($then, ['key' => $key]);
            }
        }

        return $told;
    }

    /**
     * What a further question brings, with all its pages where the manifest says that it has some. A part of them would
     * pass for all: the items of a payout that has more than one page do not come to its amount.
     *
     * @param  array{ask: Asked, only_if: ?string, pages: ?array<string, mixed>, size: ?int}  $then
     * @param  array<string, scalar|null>  $words  what it is asked with: the key of the row, or the span
     */
    private function toTheEnd(array $then, array $words): mixed
    {
        $size = $then['size'] ?? $this->reads->size;
        $place = Place::read((string) $then['ask']->rows);

        if ($then['pages'] === null) {
            [, $reply] = $this->ask($then['ask'], [...$words, 'size' => $size]);

            return is_array($reply->body) && $reply->body !== [] ? $place->in($reply->body)[1] : [];
        }

        $pages = new Pages($then['pages'], $size);
        [$at, $all, $before] = [$pages->first(), [], []];

        for ($number = 1; $number <= Reader::MOST_THEN_PAGES; $number++) {
            $put = $pages->put($at);
            [$call, $reply] = $this->ask($then['ask'], [...$words, ...$put['words'], 'size' => $size], $put['turned'], $put['more']);
            $rows = is_array($reply->body) && $reply->body !== [] ? array_column($place->rowsIn($reply->body) ?? throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape'), 0) : [];

            if ($rows !== [] && $rows === $before) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'page_repeats');
            }

            $all = [...$all, ...$rows];
            $at = $pages->next($call, $reply, $at, count($rows), count($all));

            if ($at === null) {
                // Fewer than were told: half of the parts would look like a smaller fee.
                return count($all) < ($pages->toldRows($reply) ?? 0) ? throw new Refused(Refused::NOT_AN_ANSWER, 'total_does_not_fit') : $all;
            }

            $before = $rows;
        }

        throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_questions');
    }
}
