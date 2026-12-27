<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Agreements\Bargain;
use App\Domain\Intelligence\Agreements\Credited;
use App\Domain\Intelligence\Agreements\Dealt;
use App\Domain\Intelligence\Agreements\Period;
use App\Domain\Intelligence\Agreements\Reckon;
use App\Domain\Intelligence\Agreements\Stretch;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseTerm;
use App\Models\EnterpriseTermCredit;
use App\Models\FabricEntity;
use App\Models\User;

/**
 * What a verified term comes to in some days. It brings together what was bought and what was credited and hands both to
 * {@see Reckon}, which alone works anything out. A draft comes to nothing here, whatever it says.
 */
final readonly class Reckoning
{
    public function __construct(private EntityClock $clock, private HowFarItIsTold $told) {}

    /** @param  ?User  $reader  null only for unattended work */
    public function of(EnterpriseTerm $term, Span $days, ?User $reader): Worked
    {
        $why = match (true) {
            ! in_array($term->state, EnterpriseTerm::SPEAK, true) => 'a_draft',
            ! in_array($term->kind, EnterpriseTerm::COUNTED, true) => 'not_counted',
            $reader !== null && ! Terms::mayRead($term, $reader) => 'a_draft',
            // What we owe somebody follows from what they bought, and who bought from us is not told by an order to a supplier.
            $term->kind !== EnterpriseTerm::LEAST && $term->owes === EnterpriseTerm::WE => 'owed_by_us',
            default => Bought::whyNot($term, $reader),
        };

        // What somebody sent back stands on bills, and not everybody who sees orders sees those.
        $withNotes = $reader === null || $reader->hasPermission(Permissions::FINANCE_VIEW_PAYABLES);

        return $why !== null ? new Worked($term, null, $why) : ReadOnce::of("term {$term->id} worked out {$days->from->toDateString()} {$days->to->toDateString()}".($withNotes ? '' : ' without notes'), function () use ($term, $days, $withNotes): Worked {
            $today = $this->clock->today($term->legalEntity)->toDateString();
            $its = Body::bargain($term, Terms::lastDay($term), self::joined($term));
            [$from, $to] = [$days->from->toDateString(), $days->to->toDateString()];
            $stretches = Stretch::of($its, $from, $to, $today);

            if ($stretches === []) {
                return new Worked($term, null, 'not_of_these_days');
            }

            // Where each order counts alone, what goes back later is still of its order, and its order may be older than these days.
            $lines = Bought::of($term, ...[...($its->by === Bargain::BY_ORDER ? [$its->from, $today] : [$stretches[0]->from, min($today, array_last($stretches)->to)]), $withNotes]);

            return new Worked($term, Reckon::of($its, $lines, self::credits($term), $from, $to, $today, $this->because($term, $its, $stretches, $lines, $withNotes, $today)));
        });
    }

    /**
     * What keeps a result from being sure that no single line shows.
     *
     * @param  list<Stretch>  $stretches
     * @param  list<Dealt>  $lines
     * @return array<string, list<string>> codes of `Period` by the first day of a stretch
     */
    private function because(EnterpriseTerm $term, Bargain $its, array $stretches, array $lines, bool $withNotes, string $today): array
    {
        $counts = $term->body['counts'] ?? 'ordered';
        // Bills have what went back among them, and where returns are not taken off there is nothing to miss.
        $areBeside = $counts !== 'invoiced' && $its->lessReturns !== false && Bought::isInTheBooks($term);
        $goesOff = static fn (array $of): bool => array_any($of, static fn (Dealt $one): bool => Reckon::whyNot($its, $one) === null);
        $because = [];

        foreach ($stretches as $one) {
            $because[$one->from] = array_keys(array_filter([
                Period::NOT_TOLD => ! $this->told->isTold($term, $one, $today),
                Period::NOTES_NOT_SHOWN => $areBeside && ! $withNotes,
                Period::NOTES_BESIDE => $areBeside && $withNotes && $counts === 'received' && $goesOff(Bought::notes($term, $one->from, min($one->to, $today))),
                Period::NOTE_WITHOUT_ORDER => $areBeside && $withNotes && $counts === 'ordered' && $its->by !== Bargain::BY_ORDER && $goesOff(array_filter($lines, static fn (Dealt $line): bool => $line->isBack && $line->takesBack === null && $line->on >= $one->from && $line->on <= $one->to)),
            ]));
        }

        return $because;
    }

    /** @return list<Credited> */
    private static function credits(EnterpriseTerm $term): array
    {
        return $term->credits->map(static fn (EnterpriseTermCredit $one): Credited => new Credited((int) $one->id, $one->on_day->toDateString(), $one->for_day->toDateString(), (string) $one->amount, trim($one->currency), $one->number))->values()->all();
    }

    /** @return array<int, int> */
    private static function joined(EnterpriseTerm $term): array
    {
        $articles = [...$term->body['articles'] ?? [], ...$term->body['not_articles'] ?? []];

        return $articles === [] ? [] : FabricEntity::query()->withoutGlobalScopes()->where('legal_entity_id', $term->legal_entity_id)->whereKey($articles)->whereNotNull('joined_into_id')->pluck('joined_into_id', 'id')->map(intval(...))->all();
    }
}
