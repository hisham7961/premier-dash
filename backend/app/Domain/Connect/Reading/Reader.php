<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Support\TemporaryFolder;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use LogicException;
use Throwable;

/**
 * Reads any dataset of any source by its manifest. It knows no provider: what differs between them stands in the
 * manifest, and what no manifest can say in one of the four small classes it may name.
 *
 * It ends well only where the provider said that there is nothing more and what it told fits what came. Every other
 * end is a `Refused` after the pages that came, so whoever runs it knows that a part is missing.
 */
final class Reader implements ReadsASource
{
    public const MOST_PAGES = 10_000;

    /** After so many further questions the rows that are finished are handed over, and the reading may go on from there. */
    public const THEN_A_PART = 50;

    /** How many pages one further question may have. */
    public const MOST_THEN_PAGES = 200;

    /** Rows of one page where a provider hands out everything at once. */
    private const SLICE = 1_000;

    /** How long a report that is not ready is left alone. */
    private const REPORT_WAIT = 60;

    public function __construct(
        private readonly AsksAProvider $gate,
        private readonly Manifests $manifests,
        private readonly SaysWhetherToRead $switch,
        private readonly LegalEntityContext $entities,
        private readonly Persons $persons,
    ) {}

    public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
    {
        [$source, $account] = $this->standing($source);
        $manifest = $this->manifests->of($account);
        $reads = $manifest->dataset($dataset);
        $asking = Asking::for($account, $manifest);
        $zone = $reads->zone === 'source' ? $source->zone : $reads->zone;
        $one = new ReadingOfOne($this->gate, $account, $asking, $reads, $source->key, $source->currency);

        if ($wanted->key !== null) {
            $page = $this->oneThing($one, $source, $reads, $wanted->key);
            $this->standing($source);
            yield $page;

            return;
        }

        $taken = 0;

        // A list told by several questions is whole only with the last of them.
        foreach ([$reads, ...$reads->parts] as $part => $reads) {
            if ($part < (int) ($wanted->cursor['part'] ?? 0)) {
                continue;
            }

            $isLastPart = $part === count($manifest->dataset($dataset)->parts);
            $here = $part === (int) ($wanted->cursor['part'] ?? 0) ? $wanted : new Wanted($wanted->mode, $wanted->since, $wanted->days, mostRows: $wanted->mostRows);
            $one = $part === 0 ? $one : new ReadingOfOne($this->gate, $account, $asking, $reads, $source->key, $source->currency);
            $spans = new Spans($reads, $here, $zone);

            foreach ($spans->all() as $nth => $span) {
                $one->anotherSpan();
                $isLastSpan = $nth === array_key_last($spans->all());
                $pages = $reads->report === null ? $this->span($one, $source, $reads, $span, $wanted, $spans->mark) : $this->report($one, $source, $reads, $span);

                foreach ($pages as [$page, $mark]) {
                    // While it was on its way the account may have been pointed elsewhere. Then nobody knows whose page this is.
                    $this->standing($source);
                    $isLast = $page->isLast && $isLastSpan && $isLastPart;
                    $after = match (true) {
                        ! $page->isLast => $page->cursor,
                        ! $isLastSpan => $spans->all()[$nth + 1]->cursor(),
                        default => $isLastPart ? null : ['part' => $part + 1],
                    };
                    $after = $after === null || $part === 0 ? $after : $after + ['part' => $part];
                    $page = new Page($page->rows, $page->refused, $isLast ? ($mark === null ? null : ['mark' => $mark]) : $after, $isLast, $page->toldTotal, $page->unknownWords, $page->missing, $page->isWaiting);
                    $taken += count($page->rows);

                    if ($wanted->mostRows !== null && $taken >= $wanted->mostRows) {
                        yield new Page(array_slice($page->rows, 0, count($page->rows) - ($taken - $wanted->mostRows)), $page->refused, $page->cursor, false, $page->toldTotal, $page->unknownWords, $page->missing);

                        return;
                    }

                    yield $page;
                    $this->standing($source);
                }
            }
        }
    }

    /**
     * The source and its account as they stand now, each looked up in its own company. Between two pages a right can
     * be taken back or replaced, a source given to another company and the center turned off.
     *
     * @return array{0: ConnectSource, 1: ConnectAccount}
     */
    private function standing(ConnectSource $source): array
    {
        $now = $this->entities->runOnly((int) $source->legal_entity_id, static fn (): ?ConnectSource => ConnectSource::query()->find($source->id));

        if ($now === null || $now->state !== ConnectSource::GIVEN) {
            throw new Refused(Refused::NOT_ASKED, 'source_of_no_company');
        }

        if ($now->held_back_at !== null) {
            throw new Refused(Refused::NOT_ASKED, 'source_held_back');
        }

        $off = $this->switch->whyNot((int) $now->legal_entity_id);

        if ($off !== null) {
            throw new Refused(Refused::NOT_ASKED, $off);
        }

        $account = $this->entities->runOnly((int) $now->held_by, static fn (): ?ConnectAccount => ConnectAccount::query()->find($now->connect_account_id));

        return [$now, $account ?? throw new Refused(Refused::NOT_ASKED, 'account_gone')];
    }

    /** @return Generator<int, array{0: Page, 1: mixed}> each page, and the mark to begin at next time where the provider gives one */
    private function span(ReadingOfOne $one, ConnectSource $source, Reads $reads, OneSpan $span, Wanted $wanted, string|int|null $mark): Generator
    {
        $pages = new Pages($reads->pages, $reads->size);
        [$at, $number, $soFar, $before, $left] = [$span->at ?? $pages->first(), $span->pages, $span->rows, $span->before, $span->after];

        while (true) {
            if (++$number > self::MOST_PAGES) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'too_many_pages');
            }

            $put = $pages->put($at);

            if (($reads->by['kind'] ?? null) === 'cursor' && ($put['words']['cursor'] ?? null) === null) {
                $put['words']['cursor'] = $mark;
            }

            [$call, $reply] = $one->ask($reads->ask, [...$span->words, ...$put['words'], 'size' => $reads->size], $put['turned'], $put['more']);
            $raws = self::raws($reads->ask, $reply);
            $these = $raws === [] ? null : hash('sha256', serialize($raws));

            if ($these !== null && $these === $before) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'page_repeats');
            }

            $soFar += count($raws);
            $next = $pages->next($call, $reply, $at, count($raws), $soFar);
            $told = $pages->toldRows($reply);
            $isShort = $next === null && $told !== null && $soFar < $told;
            $goesOn = $next === null ? null : $span->withNext($next, $number, $soFar, $these)->cursor();
            $newMark = ($reads->by['kind'] ?? null) === 'cursor' && is_array($reply->body) ? Place::read($reads->by['next'])->in($reply->body, [], $reply->body)[1] : null;

            // A page that was left in the middle goes on behind the last row that was handed over.
            $within = static fn (string $after): array => $span->within($at, $number - 1, $soFar - count($raws), $before, $after)->cursor();

            foreach ($this->sliced($one, $source, $reads, $raws, $reply->body, $next === null && ! $isShort, $goesOn ?? $span->cursor(), $told, $within, $left, $span->words) as $page) {
                yield [$page, is_scalar($newMark) ? $newMark : null];
            }

            $left = null;

            if ($isShort) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'total_does_not_fit');
            }

            if ($next === null) {
                return;
            }

            [$at, $before] = [$next, $these];
        }
    }

    /**
     * A provider that writes a report first. Where it stands is kept with the cursor, so a report that was ordered is
     * asked for again and not ordered twice.
     *
     * @return Generator<int, array{0: Page, 1: null}>
     */
    private function report(ReadingOfOne $one, ConnectSource $source, Reads $reads, OneSpan $span): Generator
    {
        $adapter = Known::report((string) $reads->report);
        $ordered = is_array($span->at) && isset($span->at['report']) ? new Reply(200, [], $span->at['report'], 0, 0) : $one->say($adapter->order($reads->dataset, $span->wanted(), $one->settings()));
        $waits = $span->withNext(['report' => $ordered->body], $span->pages, 0, null);
        $look = $adapter->look($reads->dataset, $ordered);
        $looked = $look === null ? $ordered : $one->say($look);
        $take = $adapter->take($reads->dataset, $looked);

        // Some tell first where the finished report lies, and that is one question more.
        if ($take !== null && $take->of === "{$reads->dataset}.address") {
            $take = $adapter->take($reads->dataset, $one->say($take));
        }

        if ($take === null) {
            yield [new Page([], [], $waits->cursor(), false, isWaiting: true), null];

            throw new Refused(Refused::TOO_FAST, 'report_not_ready', againAfter: self::REPORT_WAIT);
        }

        $taken = $one->say($take);
        $raws = [];

        foreach ($adapter->rows($reads->dataset, $taken) as $row) {
            $raws[] = [$row, []];
        }

        foreach ($this->sliced($one, $source, $reads, $raws, null, true, $waits->cursor(), null) as $page) {
            yield [$page, null];
        }
    }

    private function oneThing(ReadingOfOne $one, ConnectSource $source, Reads $reads, string $key): Page
    {
        $asked = $reads->one ?? throw new Refused(Refused::NOT_ASKED, 'question_not_named');
        [, $reply] = $one->ask($asked, ['key' => $key]);
        $place = Place::read((string) $asked->rows);
        $at = is_array($reply->body) ? $place->in($reply->body)[1] : null;
        $raws = is_array($at) && ! array_is_list($at) ? [[$at, []]] : self::raws($asked, $reply);

        foreach ($this->sliced($one, $source, $reads, $raws, $reply->body, true, [], null) as $page) {
            return $page;
        }

        return new Page([], [], null, true);
    }

    /**
     * @param  list<array{0: mixed, 1: list<mixed>}>  $raws
     * @param  array<string, mixed>  $cursor  where to go on after this page
     * @param  ?Closure(string): array<string, mixed>  $within  where to go on behind one row of it. Where that is not known, the page is taken again
     * @param  ?string  $after  the row up to which it is done already
     * @param  ?array<string, scalar|null>  $span  what a further question of the same span is asked with
     * @return Generator<int, Page>
     */
    private function sliced(ReadingOfOne $one, ConnectSource $source, Reads $reads, array $raws, mixed $whole, bool $isLast, array $cursor, ?int $told, ?Closure $within = null, ?string $after = null, ?array $span = null): Generator
    {
        $slices = $raws === [] ? [[]] : array_chunk($raws, max(self::SLICE, $reads->size));

        foreach ($slices as $nth => $slice) {
            $rows = new Rows($reads, $this->persons, (int) $source->legal_entity_id, $source->currency, $source->zone);
            $slice = self::withTheMoment($slice, $source->zone);
            $slice = array_values(array_filter($slice, static fn (array $raw): bool => $rows->isWanted($raw[0], $raw[1], $whole)));

            foreach ($reads->then === [] ? [[$slice, [], null]] : $one->further($rows, self::behind($after, $rows, $slice, $whole), $whole) as [$part, $aside, $upTo]) {
                $part = $reads->beside === [] || $span === null || $part === [] ? $part : $one->beside($part, $whole, $span);
                $part = $reads->shape === null ? [$part, []] : self::shaped($reads, $part);
                $read = $rows->of($part[0], $whole);
                $refused = [...$aside, ...$part[1], ...$read['refused']];

                // What no row of the page had is known when all of them were seen.
                if ($upTo !== null) {
                    yield new Page($read['rows'], $refused, $within === null ? null : $within($upTo), false, $told);

                    continue;
                }

                $isEnd = $nth === array_key_last($slices);

                yield new Page($read['rows'], $refused, $isEnd && $isLast ? null : ($isEnd ? $cursor : null), $isEnd && $isLast, $told, $rows->unknownWords(), $rows->missing());
            }
        }
    }

    /**
     * The rows that are still to be done. Where the one it was left at is gone meanwhile, all of them are.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @return list<array{0: mixed, 1: list<mixed>}>
     */
    private static function behind(?string $after, Rows $rows, array $slice, mixed $whole): array
    {
        $left = $after === null ? null : array_find_key($slice, static fn (array $raw, int $nth): bool => $rows->keyOrNone($raw[0], $raw[1], $whole, $nth) === $after);

        return $left === null ? $slice : array_slice($slice, $left + 1);
    }

    /**
     * Some tell what stands now and not when that is: a balance, a stock. For these the moment it was read stands in
     * the row, `@read_at` and `@read_on`, the day of the source.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @return list<array{0: mixed, 1: list<mixed>}>
     */
    private static function withTheMoment(array $slice, string $zone): array
    {
        $now = CarbonImmutable::now();
        $read = ['@read_at' => self::moment($now, 'iso', $zone), '@read_on' => self::moment($now, 'day', $zone)];

        return array_map(static fn (array $raw): array => [is_array($raw[0]) && ! array_is_list($raw[0]) ? $raw[0] + $read : $raw[0], $raw[1]], $slice);
    }

    /**
     * A row a shape can make nothing of is laid aside by itself: the others beside it are what they are.
     *
     * @param  list<array{0: mixed, 1: list<mixed>}>  $slice
     * @return array{0: list<array{0: mixed, 1: list<mixed>}>, 1: list<array{key: ?string, why: string, field: ?string, given: ?string}>}
     */
    private static function shaped(Reads $reads, array $slice): array
    {
        $shape = Known::shape((string) $reads->shape);
        [$all, $aside] = [[], []];

        foreach ($slice as [$raw, $around]) {
            try {
                $made = is_array($raw) ? $shape->shape($reads->dataset, $raw) : [$raw];
            } catch (Refused $refused) {
                throw $refused;
            } catch (Throwable $broke) {
                // Its own words can hold what the row said, so only where it was goes on, and once for all of them.
                $aside !== [] || report(new LogicException('The shape '.$reads->shape.' of '.$reads->dataset.' met a row it was not made for, at '.basename($broke->getFile()).':'.$broke->getLine()));
                $aside[] = ['key' => null, 'why' => 'not_a_row', 'field' => null, 'given' => get_debug_type($raw)];

                continue;
            }

            foreach ($made as $row) {
                $all[] = [$row, $around];
            }
        }

        return [$all, $aside];
    }

    /** @return list<array{0: mixed, 1: list<mixed>}> */
    public static function raws(Asked $asked, Reply $reply): array
    {
        if (is_string($reply->body)) {
            $rows = $asked->answer === 'csv' ? Table::rows($reply->body, $asked->table) : self::ofAFormat($asked, $reply->body);

            return array_map(static fn (array $row): array => [$row, []], $rows);
        }

        if ($reply->body === []) {
            return [];
        }

        $place = Place::read((string) $asked->rows);

        return $asked->isOneRow ? [[$place->in($reply->body)[1], []]] : $place->rowsIn($reply->body) ?? [];
    }

    /** @return list<array<string, mixed>> */
    private static function ofAFormat(Asked $asked, string $text): array
    {
        // A statement lies unsealed only where a killed process leaves nothing for long.
        return TemporaryFolder::during(static function (string $folder) use ($asked, $text): array {
            file_put_contents("{$folder}/answer", $text);

            return iterator_to_array(Known::format((string) $asked->format)->rows("{$folder}/answer"), false);
        });
    }

    public static function moment(CarbonImmutable $at, string $as, string $zone): string|int
    {
        return match ($as) {
            'iso' => $at->utc()->format('Y-m-d\TH:i:s\Z'),
            'unix' => $at->getTimestamp(),
            'ms' => $at->getTimestampMs(),
            'day' => $at->setTimezone($zone)->format('Y-m-d'),
            default => $at->setTimezone($zone)->format($as),
        };
    }
}
