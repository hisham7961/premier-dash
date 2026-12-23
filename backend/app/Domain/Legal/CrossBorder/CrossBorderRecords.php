<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderFact;
use App\Models\CrossBorderPresence;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalSourceVersion;
use App\Models\Product;
use App\Models\SupplyClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What people record about supplies, presences and products, and the only place it is written.
 *
 * Nothing is edited. A correction is a new row that replaces the old one and is replaced in turn,
 * and a change of circumstances ends one row and starts another, because an answer given last year
 * has to be readable with the facts it was given on.
 */
final readonly class CrossBorderRecords
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Say what a product is in law when it is supplied. The mirrored product is not touched.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: SupplyClassification|null, 1: list<string>}
     */
    public function classify(LegalEntity $entity, Product $product, array $values, User $by): array
    {
        $source = $values['legal_source_version_id'] ?? null;

        $problems = array_keys(array_filter([
            'the_kind_of_supply_is_not_one_of_ours' => ! in_array($values['kind'] ?? null, CrossBorderVocabulary::SUPPLY_KINDS, true),
            'say_what_the_classification_rests_on' => trim((string) ($values['basis'] ?? '')) === '',
            'the_source_is_not_one_to_rely_on' => $source !== null && ! LegalSourceVersion::query()
                ->whereKey((int) $source)->whereIn('status', LegalSourceVersion::CITABLE)->exists(),
        ]));

        $problems = [...$problems, ...self::problemsWithDocument($entity, $values), ...self::problemsWithDates($values)];

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var SupplyClassification $row */
        $row = $this->keep(new SupplyClassification([
            'legal_entity_id' => (int) $entity->id,
            'product_id' => (int) $product->id,
            'kind' => $values['kind'],
            'basis' => trim((string) $values['basis']),
            'legal_source_version_id' => $source,
            'legal_document_id' => $values['legal_document_id'] ?? null,
        ]), $values, $by, null, 'legal.supply_classification.recorded', ['product_id' => (int) $product->id]);

        return [$row, []];
    }

    /**
     * Describe a document in the books, a class of supplies, or a transfer of data.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: CrossBorderFact|null, 1: list<string>}
     */
    public function describe(LegalEntity $entity, ?Invoice $invoice, array $values, User $by, ?CrossBorderFact $replaces = null): array
    {
        $kind = (string) ($values['record_kind'] ?? CrossBorderVocabulary::SUPPLY);
        $class = trim((string) ($values['transaction_class'] ?? ''));
        $isData = $kind === CrossBorderVocabulary::DATA_TRANSFER;

        // A document happened on its own date, so what is said about it is always about that day.
        if ($invoice !== null) {
            $day = CarbonImmutable::parse($invoice->invoice_date ?? $invoice->date)->toDateString();
            $values = [...$values, 'effective_from' => $day, 'effective_to' => null];
        }

        $said = array_intersect_key($values, array_flip([...CrossBorderFact::RECORDED, 'place_of_supply_country']));

        $problems = array_keys(array_filter([
            'the_record_is_not_one_of_ours' => ! in_array($kind, CrossBorderVocabulary::RECORD_KINDS, true),
            'name_the_document_or_the_class' => ($invoice === null) === ($class === ''),
            'a_transfer_of_data_is_described_as_a_class' => $isData && $invoice !== null,
            'a_transfer_of_data_has_no_kind_of_supply' => $isData && ($values[RecordAttribute::SUPPLY_KIND] ?? null) !== null,
            'only_a_transfer_of_data_has_a_data_category' => ! $isData && ($values[RecordAttribute::DATA_CATEGORY] ?? null) !== null,
            'say_something_about_it' => array_filter($said, static fn (mixed $value): bool => $value !== null) === [],
        ]));

        $problems = [...$problems, ...self::problemsWithDates($values)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $moves = $isData ? CrossBorderVocabulary::DATA_TRANSFER : ($values[RecordAttribute::SUPPLY_KIND] ?? null);

        /** @var CrossBorderFact $row */
        $row = $this->keep(new CrossBorderFact([
            ...$said,
            'legal_entity_id' => (int) $entity->id,
            'record_kind' => $kind,
            'invoice_id' => $invoice?->id,
            'transaction_class' => $class === '' ? null : $class,
            'direction' => CrossingDirection::of($moves, $said, $entity->country_code),
        ]), $values, $by, $replaces, 'legal.crossing.recorded', ['invoice_id' => $invoice?->id]);

        return [$row, []];
    }

    /**
     * Record what the entity has on the ground in a country.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: CrossBorderPresence|null, 1: list<string>}
     */
    public function presence(LegalEntity $entity, array $values, User $by, ?CrossBorderPresence $replaces = null): array
    {
        $jurisdiction = Jurisdiction::query()->find((int) ($values['jurisdiction_id'] ?? 0));
        $establishment = $values['legal_entity_establishment_id'] ?? null;

        $problems = array_keys(array_filter([
            'the_country_is_not_on_the_register' => ! $jurisdiction instanceof Jurisdiction,
            'the_kind_of_presence_is_not_one_of_ours' => ! in_array($values['kind'] ?? null, CrossBorderVocabulary::PRESENCE_KINDS, true),
            'the_premises_are_not_this_entity_s' => $establishment !== null && ! LegalEntityEstablishment::query()
                ->whereKey((int) $establishment)->where('legal_entity_id', $entity->id)->exists(),
        ]));

        $problems = [...$problems, ...self::problemsWithDates($values)];

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var CrossBorderPresence $row */
        $row = $this->keep(new CrossBorderPresence([
            'legal_entity_id' => (int) $entity->id,
            'jurisdiction_id' => (int) $jurisdiction->id,
            'legal_entity_establishment_id' => $establishment,
            'kind' => $values['kind'],
            'description' => $values['description'] ?? null,
            'has_premises' => $values['has_premises'] ?? null,
            'personnel_count' => $values['personnel_count'] ?? null,
            'days_present' => $values['days_present'] ?? null,
            'agent_concludes_contracts' => $values['agent_concludes_contracts'] ?? null,
        ]), $values, $by, $replaces, 'legal.presence.recorded', ['jurisdiction_id' => (int) $jurisdiction->id]);

        return [$row, []];
    }

    /**
     * Say that somebody checked a record, and against what.
     *
     * The same row where a person recorded it. What a model proposed is accepted by recording it
     * again in the name of the person who did, so that nobody reads a machine's row as theirs.
     *
     * @template TRow of Model
     *
     * @param  TRow  $row  a model of the `DatedStatement` shape
     * @return array{0: TRow|null, 1: list<string>}
     */
    public function confirm(Model $row, ?string $checkedAgainst, User $by): array
    {
        $against = trim((string) $checkedAgainst);

        $problems = array_keys(array_filter([
            'it_is_already_confirmed' => $row->provenance === LegalFactKey::VERIFIED,
            'it_has_been_replaced' => $row->superseded_by_id !== null,
            'say_what_it_was_checked_against' => $against === '',
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $context = ['was' => $row->provenance];

        if ($row->provenance === LegalFactKey::AI_PROPOSED) {
            return [DB::transaction(function () use ($row, $against, $by, $context): Model {
                $accepted = $this->keep($row->replicate(), [
                    'effective_from' => $row->effective_from->toDateString(),
                    'effective_to' => $row->effective_to?->toDateString(),
                    'checked_against' => trim($against."\n".$row->source_note),
                ], $by, null, 'legal.cross_border.confirmed', $context);

                $row->forceFill(['superseded_by_id' => $accepted->getKey()])->save();

                return $accepted;
            }), []];
        }

        $row->forceFill([
            'provenance' => LegalFactKey::VERIFIED,
            'source_note' => trim($against."\n".$row->source_note),
            'verified_by' => (int) $by->id,
            'verified_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->log('legal.cross_border.confirmed', $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id, ...$context,
        ], $by);

        return [$row, []];
    }

    /**
     * Say when it stopped being true, or that a proposal is not accepted. The row stays either way.
     *
     * @template TRow of Model
     *
     * @param  TRow  $row  a model of the `DatedStatement` shape
     * @return array{0: TRow|null, 1: list<string>}
     */
    public function end(Model $row, CarbonImmutable $lastDay, User $by): array
    {
        $on = $lastDay->toDateString();

        $problems = array_keys(array_filter([
            'a_document_is_corrected_and_not_ended' => $row instanceof CrossBorderFact && $row->invoice_id !== null && ! $row->isProposal(),
            'it_has_already_ended' => $row->effective_to !== null,
            'it_has_been_replaced' => $row->superseded_by_id !== null,
            'the_end_is_before_the_start' => $row->effective_from->toDateString() > $on,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $row->forceFill(['effective_to' => $on])->save();
        $this->audit->log('legal.cross_border.ended', $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id, 'effective_to' => $on,
        ], $by);

        return [$row, []];
    }

    /**
     * Write a statement with who says so, in place of the one it corrects.
     *
     * Where only one may stand, the one it replaces is found and not asked for, and a statement
     * about an earlier time stops where the next one begins.
     *
     * @param  Model  $row  a model of the `DatedStatement` shape
     * @param  array<string, mixed>  $values
     * @param  Model|null  $replaces  the one it corrects, where several may stand
     * @param  array<string, mixed>  $context
     */
    public function keep(Model $row, array $values, User $by, ?Model $replaces, string $action, array $context = []): Model
    {
        $against = trim((string) ($values['checked_against'] ?? ''));
        $proposed = ($values['provenance'] ?? null) === LegalFactKey::AI_PROPOSED;

        return DB::transaction(function () use ($row, $values, $by, $replaces, $action, $context, $against, $proposed): Model {
            $verified = ! $proposed && $against !== '';
            $from = CarbonImmutable::parse($values['effective_from']);
            $to = $values['effective_to'] ?? null;

            // A model's reading never displaces what a person recorded.
            [$before, $next] = match (true) {
                $proposed => [null, null],
                $row->oneStandsFor() !== [] => self::around($row, $from),
                default => [$replaces, null],
            };

            if ($next !== null && ($to === null || $to >= $next->effective_from->toDateString())) {
                $to = $next->effective_from->subDay()->toDateString();
            }

            $isACorrection = $before !== null && ! $from->greaterThan($before->effective_from);

            // Circumstances changed, so the earlier one ends the day before; or it was wrong, and
            // steps aside. Either way it has moved before the new one is written, because the
            // database lets only one stand.
            $before?->forceFill($isACorrection
                ? ['superseded_by_id' => $before->getKey()]
                : ['effective_to' => $from->subDay()->toDateString()])->save();

            $row->forceFill([
                'provenance' => match (true) {
                    $proposed => LegalFactKey::AI_PROPOSED,
                    $verified => LegalFactKey::VERIFIED,
                    default => LegalFactKey::ASSERTED,
                },
                'confidence' => $proposed ? ($values['confidence'] ?? null) : null,
                'source_note' => $against !== '' ? $against : ($values['source_note'] ?? null),
                'effective_from' => $from->toDateString(),
                'effective_to' => $to,
                'recorded_at' => CarbonImmutable::now(),
                'recorded_by' => (int) $by->id,
                'verified_by' => $verified ? (int) $by->id : null,
                'verified_at' => $verified ? CarbonImmutable::now() : null,
            ])->save();

            if ($isACorrection) {
                $before->forceFill(['superseded_by_id' => $row->getKey()])->save();
            }

            $this->audit->log($action, $row, [], [
                ...$context, 'legal_entity_id' => (int) $row->legal_entity_id, 'provenance' => $row->provenance,
            ], $by);

            return $row->refresh();
        });
    }

    /**
     * The statement that stands on a day about the same thing, and the next one after it.
     *
     * @return array{0: Model|null, 1: Model|null}
     */
    private static function around(Model $row, CarbonImmutable $from): array
    {
        $same = static fn (): Builder => $row->newQuery()
            ->where('legal_entity_id', $row->legal_entity_id)
            ->where($row->only($row->oneStandsFor()))
            ->authoritative()->whereNull('superseded_by_id')
            ->lockForUpdate();

        return [
            $same()->standingOn($from)->orderByDesc('effective_from')->first(),
            $same()->whereDate('effective_from', '>', $from->toDateString())->orderBy('effective_from')->first(),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public static function problemsWithDates(array $values): array
    {
        return array_keys(array_filter([
            'say_from_when' => ($values['effective_from'] ?? null) === null,
            'the_end_is_before_the_start' => ($values['effective_to'] ?? null) !== null
                && $values['effective_to'] < ($values['effective_from'] ?? ''),
        ]));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  ?int  $before  the paper the row it changes or follows names already
     * @return list<string>
     */
    public static function problemsWithDocument(LegalEntity $entity, array $values, ?int $before = null): array
    {
        $document = $values['legal_document_id'] ?? null;

        return $document === null || LegalDocument::query()->openToWhoeverAsks([$before])
            ->whereKey((int) $document)->where('legal_entity_id', $entity->id)->exists()
            ? [] : ['the_document_is_not_in_this_entity_s_file'];
    }
}
