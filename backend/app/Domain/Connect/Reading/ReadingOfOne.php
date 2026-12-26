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
    public function __construct(private readonly AsksAProvider $gate, private readonly ConnectAccount $account, private readonly Asking $asking, private readonly Reads $reads, private readonly string $source) {}

    /**
     * @param  array<string, scalar|null>  $words
     * @param  array<string, scalar>|null  $turned
     * @param  array<string, scalar|null>  $more
     * @return array{0: Call, 1: Reply}
     */
    public function ask(Asked $asked, array $words, ?array $turned = null, array $more = []): array
    {
        $call = $this->asking->call($asked, ['source' => $this->source, ...$words], $turned, $more);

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

                [, $reply] = $this->ask($then['ask'], ['key' => $key, 'size' => $this->reads->size]);
                $slice[$nth][0]['@'.$name] = is_array($reply->body) && $reply->body !== [] ? Place::read((string) $then['ask']->rows)->in($reply->body)[1] : [];
            }
        }

        return $slice;
    }
}
