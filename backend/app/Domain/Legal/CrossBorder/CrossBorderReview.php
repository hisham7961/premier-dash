<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\LegalEntityContext;
use App\Models\CrossBorderDetermination;
use App\Models\IntercompanyArrangement;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Puts the questions there are to ask, and keeps the answers.
 *
 * Called by a person about one thing, and by the nightly run about everything somebody has already
 * described. Asking twice with nothing changed writes nothing.
 */
final readonly class CrossBorderReview
{
    public function __construct(
        private Crossings $crossings,
        private SupplyQuestion $supplies,
        private EstablishmentExposure $establishments,
        private Withholding $withholding,
        private Determinations $determinations,
        private LegalEntityContext $context,
    ) {}

    /** @return list<CrossBorderDetermination> one answer to each question there is about it */
    public function ofSupply(LegalEntity $entity, Supply $supply, ?User $by): array
    {
        return array_map(
            fn (string $question): CrossBorderDetermination => $this->determinations->keep(
                $entity, [$supply->about, $supply->id], $this->supplies->put($question, $supply, $entity), $supply->on, $by,
            ),
            SupplyQuestion::about($supply),
        );
    }

    /** @return list<CrossBorderDetermination> one for each country there is something in */
    public function ofEstablishments(LegalEntity $entity, CarbonImmutable $on, ?User $by): array
    {
        $recorded = $this->establishments->recordedAbroad($entity, $on);

        // A country everything has left is asked about once more, so that an old warning does not
        // stand over premises that were closed.
        $left = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('question', CrossBorderVocabulary::PERMANENT_ESTABLISHMENT)
            ->standing()->pluck('jurisdiction_id')->map(intval(...))->all();

        $countries = array_values(array_unique([...array_keys($recorded), ...$left]));
        sort($countries);

        return array_map(fn (int $country): CrossBorderDetermination => $this->determinations->keep(
            $entity,
            [CrossBorderVocabulary::ABOUT_A_COUNTRY, $country],
            $this->establishments->put($entity, $country, $recorded[$country] ?? [], $on),
            $on,
            $by,
        ), array_values(array_filter($countries, static fn (int $id): bool => Jurisdiction::query()->whereKey($id)->exists())));
    }

    /**
     * What is withheld from one payment under an agreement. One answer stands for each agreement,
     * about the payment that was asked about last.
     */
    public function ofPayment(LegalEntity $entity, IntercompanyArrangement $arrangement, string $gross, CarbonImmutable $on, ?User $by): CrossBorderDetermination
    {
        $payment = Payment::under($arrangement, $entity, $gross, $on);

        return $this->determinations->keep(
            $entity, [CrossBorderVocabulary::ABOUT_A_PAYMENT, $payment->arrangementId], $this->withholding->put($payment, $entity), $on, $by,
        );
    }

    /**
     * Everything already described, asked again as the rules and the records stand today.
     *
     * The nightly run asks as nobody, so the scope is lifted for the one entity it was handed. Every
     * answer it writes belongs to that entity and is read back through the scope as any other.
     *
     * @return int how many answers changed
     */
    public function again(LegalEntity $entity, CarbonImmutable $on): int
    {
        return $this->context->runUnscoped(function () use ($entity, $on): int {
            $answers = static fn () => CrossBorderDetermination::query()->where('legal_entity_id', $entity->id);
            $before = (int) $answers()->max('id');

            foreach ($this->crossings->described($entity, $on) as $supply) {
                $this->ofSupply($entity, $supply, null);
            }

            $this->ofEstablishments($entity, $on, null);

            // The payment that was asked about, on its own day: a paper that has since been checked
            // or withdrawn changes the answer, and tomorrow's date does not.
            foreach ($answers()->where('subject_type', CrossBorderVocabulary::ABOUT_A_PAYMENT)->standing()->get() as $row) {
                $arrangement = IntercompanyArrangement::query()->find($row->subject_id);

                if ($arrangement instanceof IntercompanyArrangement) {
                    $this->ofPayment($entity, $arrangement, (string) $row->case_put['gross'], CarbonImmutable::parse($row->as_of), null);
                }
            }

            return $answers()->where('id', '>', $before)->count();
        });
    }
}
