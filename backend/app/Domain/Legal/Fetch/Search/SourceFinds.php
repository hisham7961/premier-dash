<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Domain\Access\AuditLogger;
use App\Models\LegalAuthority;
use App\Models\LegalSource;
use App\Models\LegalSourceFind;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What a person does with an address a search brought up: makes a source or an authority of it, or puts
 * it aside.
 *
 * A find is made into something by the form everything of that kind is entered with, and what comes of it
 * has been checked no more than any other new entry. All that is kept here is that it came from a search,
 * and that nobody makes it twice.
 */
final readonly class SourceFinds
{
    public const SET_ASIDE = 'legal.source_find.set_aside';

    public const PUT_BACK = 'legal.source_find.put_back';

    /** No find has that number. */
    public const UNKNOWN = 'unknown:found';

    /** It was found for another place, or is a page where a body was meant. */
    public const NOT_THIS_ONE = 'found_for_something_else';

    public const TAKEN_UP_ALREADY = 'taken_up_already';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Enter something, and where it is made of a find, tie the two together.
     *
     * @template T of LegalSource|LegalAuthority
     *
     * @param  int|null  $number  the find it is made of, or null where somebody typed it in
     * @param  string  $what  what is being entered, as one of the kinds of a find
     * @param  callable(): array{0: ?T, 1: list<string>}  $enter
     * @return array{0: ?T, 1: list<string>}
     */
    public function takeUp(?int $number, string $what, ?int $placeId, User $by, callable $enter): array
    {
        if ($number === null) {
            return $enter();
        }

        return DB::transaction(static function () use ($number, $what, $placeId, $by, $enter): array {
            $find = LegalSourceFind::query()->with('search:id,jurisdiction_id')->lockForUpdate()->find($number);
            $why = match (true) {
                $find === null => self::UNKNOWN,
                $find->what !== $what, (int) $find->search->jurisdiction_id !== $placeId => self::NOT_THIS_ONE,
                $find->isEntered() => self::TAKEN_UP_ALREADY,
                default => null,
            };

            if ($find === null || $why !== null) {
                return [null, [(string) $why]];
            }

            [$made, $problems] = $enter();

            if ($made !== null) {
                $made->forceFill(['legal_source_find_id' => $find->id])->save();
                $find->forceFill(['state' => LegalSourceFind::TAKEN_UP, 'decided_by' => $by->id, 'decided_at' => now(), 'note' => null])->save();
            }

            return [$made, $problems];
        });
    }

    /**
     * Put one aside, or put it back.
     *
     * @return list<string> why not
     */
    public function decide(LegalSourceFind $find, bool $aside, ?string $note, User $by): array
    {
        return DB::transaction(function () use ($find, $aside, $note, $by): array {
            $held = LegalSourceFind::query()->lockForUpdate()->findOrFail($find->id);

            if ($held->isEntered()) {
                return [self::TAKEN_UP_ALREADY];
            }

            $held->forceFill($aside
                ? ['state' => LegalSourceFind::SET_ASIDE, 'decided_by' => $by->id, 'decided_at' => now(), 'note' => $note]
                : ['state' => LegalSourceFind::PROPOSED, 'decided_by' => null, 'decided_at' => null, 'note' => null])->save();
            $this->audit->log($aside ? self::SET_ASIDE : self::PUT_BACK, $held->search, [], ['find' => (int) $held->id, 'host' => $held->host], $by);

            return [];
        });
    }
}
