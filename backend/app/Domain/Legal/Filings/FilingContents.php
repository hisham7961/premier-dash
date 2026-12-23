<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;

/**
 * Puts a filing's lines together: the authority's form where one is described here, and otherwise
 * the tax position of the period.
 *
 * The same whoever asks. Who may read the figures is asked by whoever shows them.
 */
final class FilingContents
{
    /** The figures of the tax statement, by the name a form or a taxonomy would use for them. */
    public const POSITION = 'tax_position.';

    public function __construct(
        private readonly FilingFigures $figures,
        private readonly TaxPosition $position = new TaxPosition,
        private readonly FilingDraft $drafts = new FilingDraft,
    ) {}

    public function of(LegalFiling $filing): FilingContent
    {
        return $filing->form === null ? $this->statement($filing) : $this->form($filing, $filing->form);
    }

    /**
     * The figures it would name, without working any of them out.
     *
     * @return list<string>
     */
    public static function figuresNamed(LegalFiling $filing): array
    {
        if ($filing->form === null) {
            return array_map(static fn (string $line): string => self::POSITION.$line, array_keys(FilingDraft::lines()));
        }

        $fields = array_map(FormField::read(...), $filing->form->fields);

        return array_values(array_unique(array_filter(array_map(
            static fn (FormField $field): ?string => $field->source === FormField::FIGURE ? $field->from : null,
            $fields,
        ))));
    }

    /**
     * Whether a document of it would name a number a tax authority gave the entity: in a field, as whose
     * instance it is, or in a place of the authority's own layout.
     */
    public static function namesATaxNumber(LegalFiling $filing, LegalTaxonomy|LegalFormLayout|null $writtenIn = null): bool
    {
        $facts = array_map(
            static fn (FormField $field): ?string => $field->source === FormField::FACT ? $field->from : null,
            array_map(FormField::read(...), $filing->form?->fields ?? []),
        );
        $beside = match (true) {
            $writtenIn instanceof LegalTaxonomy => $writtenIn->mappings()->pluck('entity_identifier')->map(static fn ($one): string => TaxonomyLibrary::factNamed((string) $one))->all(),
            $writtenIn instanceof LegalFormLayout => array_column(array_filter($writtenIn->places, static fn (array $place): bool => $place['source'] === LayoutPlace::FACT), 'from'),
            default => [],
        };

        return array_filter([...$facts, ...$beside], FilingFacts::isATaxNumber(...)) !== [];
    }

    private function form(LegalFiling $filing, LegalFormDefinition $form): FilingContent
    {
        $fields = array_map(FormField::read(...), $form->fields);
        $known = array_keys($this->figures->catalogue());
        $asked = array_values(array_unique(array_filter(array_map(
            static fn (FormField $field): ?string => $field->source === FormField::FIGURE && in_array($field->from, $known, true) ? $field->from : null,
            $fields,
        ))));

        $worked = $asked === []
            ? ['figures' => [], 'currency' => strtoupper((string) $filing->company->currency_code), 'rule_version_ids' => [], 'days' => []]
            : $this->figures->of($asked, $filing->company, $filing->period_from->toDateString(), $filing->period_to->toDateString(), $filing->jurisdiction);

        return new FilingContent(
            kind: LegalFilingArtifact::FORM,
            lines: array_map(fn (FormField $field): FilingLine => match (true) {
                $field->source === FormField::FIGURE && ! isset($worked['figures'][$field->from]) => $this->line($field, FilingLine::UNMAPPED,
                    why: ['This figure is no longer worked out here.', 'لم يعد هذا الرقم يُحتسب هنا.']),
                $field->source === FormField::FIGURE => $this->figure($field, $worked['figures'][$field->from], $worked['days'][$field->from] ?? null),
                $field->source === FormField::FACT => $this->fact($field, $filing),
                $field->source === FormField::ANSWER => $this->answer($field, $filing),
                default => $this->line($field, FilingLine::UNMAPPED,
                    why: ['Nothing here says where this field comes from.', 'لا شيء هنا يبيّن مصدر هذه الخانة.']),
            }, $fields),
            currency: $worked['currency'],
            ruleVersionIds: $worked['rule_version_ids'],
            definitionDigest: $form->definitionDigest(),
        );
    }

    private function statement(LegalFiling $filing): FilingContent
    {
        $draft = $this->drafts->from($this->position->for(
            $filing->legalEntity,
            $filing->period_from->toDateString(),
            $filing->period_to->toDateString(),
            new TaxDisclosure(recorded: true, modelled: true),
            $filing->company,
        ));

        return new FilingContent(
            kind: LegalFilingArtifact::STATEMENT,
            lines: array_map(static fn (array $line): FilingLine => new FilingLine(
                key: (string) $line['key'],
                label: (string) $line['label'],
                labelAr: (string) $line['label_ar'],
                type: FormField::MONEY,
                state: $line['amount'] === null ? FilingLine::UNAVAILABLE : FilingLine::FILLED,
                source: FormField::FIGURE,
                from: self::POSITION.$line['key'],
                required: (bool) $line['required_to_file'],
                value: $line['amount'],
                currency: $line['currency'],
                why: $line['reason'],
                whyAr: $line['reason_ar'],
            ), $draft['lines']),
            currency: $draft['provenance']['currency'],
            ruleVersionIds: array_values(array_unique(array_map(
                static fn (array $rule): int => (int) $rule['rule_version_id'],
                $draft['provenance']['rules_in_force'],
            ))),
            draft: $draft,
        );
    }

    /** @param  array{from: string, to: string}|null  $days  what it is of, where that is not the filing's own period */
    private function figure(FormField $field, Metric $figure, ?array $days): FilingLine
    {
        $money = $figure->money()?->rounded();

        if ($money === null) {
            $because = FilingDraft::whyNoAmount($figure);

            return $this->line($field, FilingLine::UNAVAILABLE, why: [$because['en'], $because['ar']], days: $days);
        }

        return $this->line($field, FilingLine::FILLED, $money->toDecimalString(), $money->currency, basis: [$figure->basis, $figure->basisAr], days: $days);
    }

    private function fact(FormField $field, LegalFiling $filing): FilingLine
    {
        $value = FilingFacts::value((string) $field->from, $filing);

        return $value !== null
            ? $this->line($field, FilingLine::FILLED, $value)
            : $this->line($field, FilingLine::UNAVAILABLE, why: ['It is not on the entity\'s record.', 'غير مسجَّل في ملف الكيان.']);
    }

    private function answer(FormField $field, LegalFiling $filing): FilingLine
    {
        $value = trim((string) ($filing->answers[$field->key] ?? ''));

        return $value !== ''
            ? $this->line($field, FilingLine::FILLED, $value, $field->type === FormField::MONEY ? strtoupper((string) $filing->company->currency_code) : null)
            : $this->line($field, FilingLine::UNANSWERED, why: ['Somebody has to fill this in.', 'على أحدهم تعبئة هذه الخانة.']);
    }

    /**
     * @param  array{0: string, 1: string}|null  $why
     * @param  array{0: ?string, 1: ?string}  $basis
     * @param  array{from: string, to: string}|null  $days
     */
    private function line(FormField $field, string $state, ?string $value = null, ?string $currency = null, ?array $why = null, array $basis = [null, null], ?array $days = null): FilingLine
    {
        return new FilingLine(
            key: $field->key, label: $field->label, labelAr: $field->labelAr, type: $field->type,
            state: $state, source: $field->source, from: $field->from, required: $field->required,
            value: $value, currency: $currency, why: $why[0] ?? null, whyAr: $why[1] ?? null,
            section: $field->section, sectionAr: $field->sectionAr, basis: $basis[0], basisAr: $basis[1],
            firstDay: $days['from'] ?? null, lastDay: $days['to'] ?? null,
        );
    }
}
