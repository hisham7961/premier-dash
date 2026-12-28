<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Made;
use App\Domain\Connect\Manifest\Place;
use Carbon\CarbonImmutable;

/**
 * How far a report is that a provider makes. Its number is kept with the place of the reading before anything else
 * happens, so whoever takes the reading up asks after that one and orders no second for the same days. One that came to
 * nothing is ordered once more, and not a third time.
 */
final class Making
{
    /** Where it lies, once it is ready. Null where it is ready and there was nothing to tell. It opens the report, so it is kept nowhere. */
    public ?string $address = null;

    /** So many of its rows were told already. */
    public int $done = 0;

    /** @var array{number: string, since: int, again: bool, done: int} */
    private array $stands;

    public function __construct(private readonly Made $made, private readonly ReadingOfOne $one, private readonly OneSpan $span) {}

    /** One step on. What comes back is the place to wait at, and null where it is ready. */
    public function waits(): ?OneSpan
    {
        $stands = is_array($this->span->at) ? ($this->span->at[Made::PLACE] ?? null) : null;

        if ($stands === null) {
            return $this->order(again: false);
        }

        $this->stands = $stands;
        $this->done = $stands['done'];
        $told = $this->looked();
        $state = $told === null ? null : Place::read($this->made->state)->in($told)[1];
        $state = is_scalar($state) ? (string) $state : null;

        if ($told === null || in_array($state, $this->made->failed, true)) {
            return $stands['again'] ? throw new Refused(Refused::GONE, 'report_failed_twice') : $this->order(again: true);
        }

        if (in_array($state, $this->made->works, true)) {
            return CarbonImmutable::now()->getTimestamp() - $stands['since'] > 60 * $this->made->mostMinutes
                ? throw new Refused(Refused::GONE, 'report_never_ready') : $this->after($this->done);
        }

        // A state nobody described says neither that it is ready nor that it ever will be.
        in_array($state, $this->made->ready, true) || throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
        $this->address = $this->addressIn($told);

        return null;
    }

    /** The place behind so many of its rows. */
    public function after(int $done): OneSpan
    {
        return $this->span->withNext([Made::PLACE => ['done' => $done] + $this->stands], $this->span->pages, 0, null);
    }

    /**
     * Where a reading that broke off goes on: with the report it had, looked after from now on, or with a new one where that
     * was the second already.
     *
     * @param  array<string, mixed>  $place
     * @return array<string, mixed>
     */
    public static function goneOnFrom(array $place): array
    {
        $stands = $place['at'][Made::PLACE] ?? null;

        if ($stands === null) {
            return $place;
        }

        return $stands['again'] ? array_diff_key($place, ['at' => 0, 'pages' => 0, 'rows' => 0, 'before' => 0])
            : ['at' => [Made::PLACE => ['since' => CarbonImmutable::now()->getTimestamp()] + $stands]] + $place;
    }

    private function order(bool $again): OneSpan
    {
        [, $ordered] = $this->one->ask($this->made->asks, $this->span->words);
        $number = is_array($ordered->body) ? Place::read($this->made->number)->in($ordered->body)[1] : null;

        // It is put into the next question, so it is a number or a name and nothing longer.
        if (! is_scalar($number) || preg_match('/^[A-Za-z0-9_.:+=-]{1,200}$/D', (string) $number) !== 1) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
        }

        $this->stands = ['number' => (string) $number, 'since' => CarbonImmutable::now()->getTimestamp(), 'again' => $again, 'done' => 0];

        return $this->after(0);
    }

    /** @return array<array-key, mixed>|null what was said of it, null where the provider does not know it any more */
    private function looked(): ?array
    {
        try {
            [, $looked] = $this->one->ask($this->made->waits, ['report' => $this->stands['number']] + $this->span->words);
        } catch (Refused $refused) {
            return in_array($refused->why, [Refused::GONE, Refused::BAD_QUESTION], true) ? null : throw $refused;
        }

        return is_array($looked->body) ? $looked->body : throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
    }

    /** @param  array<array-key, mixed>  $told */
    private function addressIn(array $told): ?string
    {
        $all = $this->made->aloneIn === null ? null : Place::read($this->made->aloneIn)->in($told)[1];

        // Told in several parts, the first of them would be taken for the whole.
        if (is_array($all) && count($all) > 1) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
        }

        $address = Place::read($this->made->address)->in($told)[1];

        return match (true) {
            is_string($address) && $address !== '' => $address,
            $this->made->mayBeNone && ($address === null || $address === '') => null,
            default => throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape'),
        };
    }
}
