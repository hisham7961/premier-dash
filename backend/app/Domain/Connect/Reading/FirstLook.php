<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Way\Destinations;
use App\Domain\Connect\Way\Rights;
use App\Models\ConnectAccount;
use Carbon\CarbonImmutable;
use DateTimeZone;

/** What is asked of an account before anything is read from it: whether the right works, how far it reaches, and what stands in the account. */
final readonly class FirstLook
{
    /** How many sources one account may hold, and how many questions may be asked to find them. */
    private const MOST = 1_000;

    private const MOST_PAGES = 50;

    public function __construct(private AsksAProvider $gate, private Manifests $manifests) {}

    /** The name the account has at the provider, where it gives one. That it answered at all is the proof that the right works. */
    public function name(ConnectAccount $account): ?string
    {
        $manifest = $this->manifests->of($account);
        $told = $this->gate->ask($account, Asking::for($account, $manifest)->call($manifest->ask('probe'), self::lately()))->body;
        $name = isset($manifest->told['probe']['name']) ? Place::read($manifest->told['probe']['name'])->in($told, [], $told)[1] : null;

        return is_scalar($name) && trim((string) $name) !== '' ? mb_substr(trim((string) $name), 0, 160) : null;
    }

    /**
     * Some answer the first question only for a day that is over, and not for one long gone.
     *
     * @return array{lately: string}
     */
    public static function lately(): array
    {
        return ['lately' => CarbonImmutable::now('UTC')->subDays(7)->toDateString()];
    }

    /** @return list<string>|null what the right reaches, or null where the provider does not tell */
    public function rights(ConnectAccount $account): ?array
    {
        $manifest = $this->manifests->of($account);

        if (! isset($manifest->auth['granted'])) {
            return null;
        }

        $asked = $manifest->ask('granted');
        $reply = $this->gate->ask($account, Asking::for($account, $manifest)->call($asked));
        $field = Place::read($manifest->auth['granted']['field']);

        // Some hand out a list of names, some a list of things with a name each, some one text.
        return Rights::told($asked->rows === null
            ? $field->in($reply->body, [], $reply->body)[1]
            : array_map(static fn (array $raw): mixed => is_array($raw[0]) ? $field->in($raw[0])[1] : $raw[0], Reader::raws($asked, $reply)));
    }

    /** @return list<FoundSource> */
    public function sources(ConnectAccount $account): array
    {
        $manifest = $this->manifests->of($account);
        $told = $manifest->told['sources'];
        $asking = Asking::for($account, $manifest);

        if (isset($told['one'])) {
            $body = $this->gate->ask($account, $asking->call($manifest->ask('probe'), self::lately()))->body;

            return array_values(array_filter([$this->found($account, $manifest, $told['one'], $body, [], $body)]));
        }

        [$asked, $size, $found, $before] = [$manifest->ask('sources'), (int) ($told['list']['ask']['size'] ?? 100), [], null];
        $pages = new Pages((array) ($told['list']['pages'] ?? ['kind' => 'none']), $size);
        [$at, $soFar, $asks] = [$pages->first(), 0, 0];

        do {
            // Somebody sits in front of it. A list that goes on and on is told as such and not followed.
            if (++$asks > self::MOST_PAGES) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_pages');
            }

            $put = $pages->put($at);
            $call = $asking->call($asked, [...$put['words'], 'size' => $size], $put['turned'], $put['more']);
            $reply = $this->gate->ask($account, $call);
            $raws = Reader::raws($asked, $reply);

            if ($raws !== [] && ($these = hash('sha256', serialize($raws))) === $before) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'page_repeats');
            }

            foreach ($raws as [$raw, $around]) {
                $one = $this->found($account, $manifest, $told['list'], $raw, $around, $reply->body);

                if ($one !== null) {
                    $found[$one->key] = $one;
                }
            }

            $soFar += count($raws);
            $before = $these ?? null;
            $at = $pages->next($call, $reply, $at, count($raws), $soFar);
            $all = $pages->toldRows($reply);

            // A part of them is none: what is not in the list counts as not there.
            if (count($found) > self::MOST) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_sources');
            }

            if ($at === null && $all !== null && $soFar < $all) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'total_does_not_fit');
            }
        } while ($at !== null);

        return array_values($found);
    }

    /**
     * @param  array<string, mixed>  $told
     * @param  list<mixed>  $around
     */
    private function found(ConnectAccount $account, Manifest $manifest, array $told, mixed $raw, array $around, mixed $whole): ?FoundSource
    {
        $settings = Destinations::settings($account, $manifest);
        $at = static function (string $field) use ($told, $raw, $around, $whole, $settings): mixed {
            $place = $told[$field] ?? null;

            return match (true) {
                $place === null => null,
                is_array($place) => $place['is'] ?? $settings[$place['setting'] ?? ''] ?? null,
                default => Place::read($place)->in($raw, $around, $whole)[1],
            };
        };
        $key = $at('key');

        if (! is_scalar($key) || is_bool($key) || trim((string) $key) === '' || mb_strlen((string) $key) > 191) {
            return null;
        }

        [$name, $currency, $zone, $tax] = [$at('name'), $at('currency'), $at('zone'), $at('is_tax_inside')];

        return new FoundSource(
            (string) $manifest->told['sources']['kind'], trim((string) $key),
            is_scalar($name) && trim((string) $name) !== '' ? mb_substr(trim((string) $name), 0, 160) : trim((string) $key),
            is_string($currency) && preg_match('/^[a-z]{3}$/iD', $currency) === 1 ? strtoupper($currency) : null,
            is_string($zone) && in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $zone : null,
            match (is_string($tax) ? strtolower($tax) : $tax) {
                true, 1, '1', 'true', 'yes' => true, false, 0, '0', 'false', 'no' => false, default => null
            },
        );
    }
}
