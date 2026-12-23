<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Profile\Completeness;
use App\Domain\Legal\Profile\EntityOnADay;
use App\Domain\Legal\Profile\FiscalCalendar;
use App\Domain\Legal\Profile\FiscalPeriod;
use App\Domain\Legal\Profile\MinimumEvidence;
use App\Domain\Legal\Profile\Statement;
use App\Http\Support\EntityRecords;
use App\Http\Support\EntityTwin;
use App\Http\Support\ObservedFootprint;
use App\Http\Support\Words;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An entity as a whole on one day: where it stands, what its record lacks, when its year runs, and
 * where the ERP saw it trade.
 */
class EntityProfileController extends EntityRecordController
{
    public function __construct(
        AuditLogger $audit,
        private readonly EntityTwin $twin,
        private readonly ObservedFootprint $observed,
    ) {
        parent::__construct($audit);
    }

    /** One view of the entity's standing, with what is unknown shown as unknown. */
    public function twin(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, fn (EntityOnADay $day): array => $this->twin->of($day, $this->actor($request)));
    }

    /** What the record lacks, by name, and what each kind of fact needs behind it. */
    public function completeness(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, function (EntityOnADay $day) use ($request): array {
            $gaps = Completeness::of($day, $this->records($request)->mayReadParties());

            return [
                'as_of' => $day->date,
                'record' => Completeness::counted($gaps),
                'findings' => EntityTwin::findings($gaps),
                'needs' => array_map(static fn (string $key): array => [
                    'about' => $key,
                    ...Words::name('legal_entities.asked.'.$key),
                    'section' => MinimumEvidence::sectionOf($key),
                    'needs' => MinimumEvidence::behind($key),
                    ...Words::text('legal_entities.needs.'.MinimumEvidence::behind($key)),
                    'asked_for' => isset(MinimumEvidence::facts()[$key]),
                    'checked_by_a_person' => LegalFactKey::needsVerification($key),
                ], LegalFactKey::all()),
            ];
        });
    }

    /** What the owner says of its markets beside what the ERP saw. */
    public function footprint(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, fn (EntityOnADay $day): array => $this->observed->of($day, $this->actor($request)));
    }

    /**
     * The form it is on record as having, and what the approved rules of its place ask of that form.
     *
     * `asks` is empty where no approved rule describes the form recorded, which says nothing about
     * whether the law asks anything of it.
     */
    public function formOfCompany(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, static function (EntityOnADay $day): array {
            $place = $day->entity->jurisdiction_id ?? Jurisdiction::query()
                ->where('country_code', $day->entity->country_code)->where('level', 'country')->value('id');
            $found = $place === null ? ['forms' => [], 'unsettled' => []] : (new FormsOfCompany)->in((int) $place, $day->date);

            return [
                'as_of' => $day->date,
                'recorded' => $day->entity->entity_form,
                'place' => $place === null ? null : EntityRecords::where(Jurisdiction::query()->find($place)),
                'asks' => FormsOfCompany::meantBy($day->entity->entity_form, $found['forms']),
                'offered' => FormsOfCompany::offered($found['forms']),
                'unsettled' => $found['unsettled'],
            ];
        });
    }

    /**
     * The entity's own periods: the ones between two days, or the one of a given name.
     *
     * A period is never guessed. Where nobody has recorded when the year opens the list is empty and
     * says so.
     */
    public function calendar(Request $request, int $entity): JsonResponse
    {
        $row = $this->reach($entity);

        if ($row === null) {
            return $this->notFound();
        }

        $today = $this->today($request);
        $from = $request->string('from')->trim()->value() ?: $today;
        $to = $request->string('to')->trim()->value() ?: $from;
        $calendar = FiscalCalendar::of($row);
        $grain = $request->string('grain')->trim()->value() ?: ($calendar->reportingGrain($today) ?? FiscalCalendar::YEAR);
        $problems = array_values(array_filter([
            Statement::isDate($from) ? null : 'not_a_date:from',
            Statement::isDate($to) ? null : 'not_a_date:to',
            Statement::isDate($from) && Statement::isDate($to) && $to < $from ? 'out_of_order:to' : null,
            in_array($grain, FiscalCalendar::GRAINS, true) ? null : 'not_on_the_list:grain',
        ]));

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $name = $request->string('name')->trim()->value();
        $periods = $name === '' ? $calendar->between($from, $to, $grain) : array_filter([$calendar->named($name)]);

        return response()->json([
            'data' => array_map(static fn (FiscalPeriod $period): array => $period->toArray() + (
                $period->because === null ? ['text' => null, 'text_ar' => null] : Words::text('legal_entities.period.'.$period->because)
            ), array_values($periods)),
            'meta' => [
                'grain' => $grain,
                'reporting_grain' => $calendar->reportingGrain($today),
                'is_recorded' => $calendar->isKnown($today),
                'today' => $calendar->periodOf($today, $grain)?->toArray(),
                'years_of_places' => EntityTwin::yearsOfPlaces($row, $today),
                ...($periods === [] ? Words::text('legal_entities.period.not_recorded') : []),
            ],
        ]);
    }

    /** @param  Closure(EntityOnADay): array<string, mixed>  $answer */
    private function onADay(Request $request, int $entity, Closure $answer): JsonResponse
    {
        $row = $this->reach($entity);
        $asOf = $this->asOf($request);

        return match (true) {
            ! $row instanceof LegalEntity => $this->notFound(),
            $asOf === null => $this->refused(['not_a_date:as_of']),
            default => response()->json(['data' => $answer(EntityOnADay::read($row, $asOf))]),
        };
    }
}
