<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyPartner;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Two possible partners turned out to be one. What was written about the one that stays holds, and what is not known
 * of it is taken from the other. Where both have an answer the other one stays readable beside it, with who gave it and when.
 */
final readonly class PartnersGoOver implements KeepsRowsOfAParty
{
    public function __construct(private PartnerDesk $partners) {}

    public static function answersFor(): array
    {
        return ['strategy_partners.strategy_party_id', 'strategy_partner_checks.strategy_party_id'];
    }

    public function goesOver(Knowledge $who, int $went, int $stayed): int
    {
        $rows = self::of(StrategyPartner::class, $went)->count() + self::of(StrategyPartnerCheck::class, $went)->count();

        if ($rows === 0) {
            return 0;
        }

        self::sheet($went, $stayed);

        foreach (self::of(StrategyPartnerCheck::class, $went)->orderBy('id')->get() as $check) {
            self::check($check, $stayed);
        }

        // How far they would do is worked out of both by what works it out for anybody.
        $this->partners->keepTheFit($who, StrategyParty::query()->whateverItNeeds()->findOrFail($stayed));

        return $rows;
    }

    private static function sheet(int $went, int $stayed): void
    {
        $theirs = self::of(StrategyPartner::class, $went)->first();
        $own = self::of(StrategyPartner::class, $stayed)->first();

        if ($theirs === null || $own === null) {
            $theirs?->update(['strategy_party_id' => $stayed]);

            return;
        }

        foreach (['handles', 'channels', 'risks'] as $list) {
            $own->{$list} = array_values(array_unique([...$own->{$list}, ...$theirs->{$list}], SORT_REGULAR));
        }

        $own->fill(['capacity' => $own->capacity ?? $theirs->capacity, 'note' => $own->note ?? $theirs->note, 'needs' => self::both($own, $theirs)]);
        // A contact, its page and its day are one thing and come together.
        $own->contact_kind !== null || $own->fill($theirs->only(['contact_kind', 'contact', 'contact_page', 'contact_seen_on']));
        $own->save();
        $theirs->goInto($own);
    }

    private static function check(StrategyPartnerCheck $check, int $stayed): void
    {
        $own = self::of(StrategyPartnerCheck::class, $stayed)->where('point', $check->point)->first();

        if ($own === null) {
            // The day it was answered on is the day it was last written, and moving it answers nothing.
            $check->timestamps = false;
            $check->update(['strategy_party_id' => $stayed]);

            return;
        }

        // That somebody did not know and wrote nothing beside it gives way to an answer. The two change places, so that both keep who gave them and when.
        if ($own->answer === 'unknown' && trim((string) $own->note) === '' && $check->answer !== 'unknown') {
            $said = ['answer', 'note', 'strategy_evidence_id', 'valid_until', 'answered_by', 'updated_at'];
            [$ofOwn, $ofCheck, $needs] = [$own->only($said), $check->only($said), self::both($own, $check)];
            $own->timestamps = $check->timestamps = false;
            $own->fill([...$ofCheck, 'needs' => $needs])->save();
            $check->fill([...$ofOwn, 'needs' => $needs])->save();
        }

        $check->goInto($own);
    }

    /** @return list<string> */
    private static function both(Model $one, Model $other): array
    {
        return array_values(array_unique([...$one->needs, ...$other->needs]));
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $kept
     * @return Builder<T>
     */
    private static function of(string $kept, int $party): Builder
    {
        return $kept::query()->whateverItNeeds()->where('strategy_party_id', $party);
    }
}
