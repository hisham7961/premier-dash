<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Intelligence\Agreements\Credited;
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
    public function __construct(private EntityClock $clock) {}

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

        return $why !== null ? new Worked($term, null, $why) : ReadOnce::of("term {$term->id} worked out {$days->from->toDateString()} {$days->to->toDateString()}", function () use ($term, $days): Worked {
            $today = $this->clock->today($term->legalEntity)->toDateString();
            $its = Body::bargain($term, Terms::lastDay($term), self::joined($term));
            [$from, $to] = [$days->from->toDateString(), $days->to->toDateString()];
            $stretches = Stretch::of($its, $from, $to, $today);

            if ($stretches === []) {
                return new Worked($term, null, 'not_of_these_days');
            }

            return new Worked($term, Reckon::of($its, Bought::of($term, $stretches[0]->from, min($today, array_last($stretches)->to)), self::credits($term), $from, $to, $today));
        });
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
