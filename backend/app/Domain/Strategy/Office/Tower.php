<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Support\KeptAnswer;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The control tower of one company for one reader: what every part has to show, sorted by the four questions of
 * the owner and by what presses.
 *
 * It is kept for a few minutes under everything it rests on: the reader and all they may do, the version of the
 * profile, the day of the company, and what has happened in the company since. Whichever of them moves, another
 * answer is worked out. How old an answer is stands on it.
 */
final readonly class Tower
{
    /** Raised when what is kept changes its shape. */
    private const SHAPE = 1;

    public const DAYS = [7, 30, 90];

    /** An answer in which a part failed is asked for again after this long, and not kept as long as a whole one. */
    private const FAILED_FOR_SECONDS = 60;

    private const PRESSES = [TowerCard::ACT => 0, TowerCard::WATCH => 1, TowerCard::UNKNOWN => 2, TowerCard::PLAIN => 3, TowerCard::GOOD => 4];

    /** @param  iterable<TellsTheTower>  $parts */
    public function __construct(private iterable $parts, private EntityClock $clock) {}

    /**
     * @param  Knowledge  $who  already without what the reader may not see
     * @return array{made_at: string, days: array{from: string, to: string}, cards: list<array<string, mixed>>, failed: int}
     */
    public function of(Knowledge $who, User $reader, int $days = 30, bool $again = false): array
    {
        $today = $this->clock->today($who->company);
        $over = DateRange::of($today->subDays($days - 1)->toDateString(), $today->toDateString());
        $mine = self::placeOf($who->company).':'.$reader->id;

        if ($again) {
            Cache::put($mine, now()->format('Uu'), KeptAnswer::SECONDS);
        }

        $ask = fn (): array => KeptAnswer::of('strategy-tower', $this->restsOn($who, $reader, $over).'|'.Cache::get($mine), fn (): array => $this->workOut($who, $reader, $over));
        [$answer, $at] = $ask();

        if ($answer['failed'] > 0 && now()->diffInSeconds($at, true) > self::FAILED_FOR_SECONDS) {
            Cache::put($mine, now()->format('Uu'), KeptAnswer::SECONDS);
            [$answer, $at] = $ask();
        }

        return ['made_at' => $at, 'days' => ['from' => $over->startDate(), 'to' => $over->endDate()], ...$answer];
    }

    /** Something changed that a card may rest on, so nothing that was kept for this company holds any more. */
    public static function forget(LegalEntity $company): void
    {
        Cache::put(self::placeOf($company), now()->format('Uu'), KeptAnswer::SECONDS * 2);
    }

    /** What presses first within a question. */
    public static function presses(string $state): int
    {
        return self::PRESSES[$state] ?? count(self::PRESSES);
    }

    /** @return array{cards: list<array<string, mixed>>, failed: int} */
    private function workOut(Knowledge $who, User $reader, DateRange $days): array
    {
        $cards = [];
        $failed = 0;

        foreach ($this->parts as $part) {
            try {
                foreach (DB::transaction(static fn (): array => $part->cards(new TowerAsk($who, $reader, $days))) as $card) {
                    $cards[$card->key] = [...json_decode(json_encode($card, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR), 'question' => WhereItBelongs::question($card->link)];
                }
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        $cards = array_values($cards);
        usort($cards, static fn (array $a, array $b): int => self::presses($a['state']) <=> self::presses($b['state']));

        return ['cards' => $cards, 'failed' => $failed];
    }

    private function restsOn(Knowledge $who, User $reader, DateRange $days): string
    {
        $company = (int) $who->company->id;

        return json_encode([
            self::SHAPE, $company, $days->key(), $who->versionId, $who->digest,
            (int) $reader->id, (bool) $reader->is_owner, $reader->grantedPermissionKeys(), $reader->companyPermissions(), CompanyAuthority::standingAtEntities($reader),
            Cache::get(self::placeOf($who->company)),
            // Whatever a person did in this company stands on the trail, and what was read or found is told as a change.
            DB::table('audit_logs')->where('legal_entity_id', $company)->max('id'),
            DB::table('strategy_briefs')->where('legal_entity_id', $company)->max('id'),
        ], JSON_THROW_ON_ERROR);
    }

    private static function placeOf(LegalEntity $company): string
    {
        return 'strategy-tower-moved:'.$company->id;
    }
}
