<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Tax\PositionAbroad;
use App\Domain\Legal\Tax\SalesUnderAnotherTax;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Money\Money;
use App\Domain\Support\CanonicalJson;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;

/**
 * Puts a filing's lines together: the authority's form where one is described here, and otherwise
 * the tax position of the period.
 *
 * The entries of a company's own books do not say everything a return asks for. What they leave out is
 * typed by a person from the company's papers, and the line says that it was. What they do say is never
 * typed over.
 *
 * The same whoever asks. Who may read the figures is asked by whoever shows them.
 */
final class FilingContents
{
    /** The figures of the tax statement, by the name a form or a taxonomy would use for them. */
    public const POSITION = 'tax_position.';

    /** The lines of the statement a person types where the books are a company's own. The net follows from the first two. */
    private const FROM_PAPERS = ['output_tax_recorded', 'input_tax_recorded', 'taxable_base_recorded'];

    public function __construct(
        private readonly FilingFigures $figures,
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

        return array_filter([...$facts, ...self::factsBeside($writtenIn)], FilingFacts::isATaxNumber(...)) !== [];
    }

    /**
     * A digest of what is on record about the entity and stands in a document beside the lines: its name,
     * and whatever number or name a taxonomy or the authority's own layout asks for.
     */
    public static function besideTheLines(LegalFiling $filing, LegalTaxonomy|LegalFormLayout|null $writtenIn): string
    {
        $facts = array_values(array_unique([
            ...self::factsBeside($writtenIn),
            // A table and an instance say whose they are. A layout says what it asks for and nothing else.
            ...($writtenIn instanceof LegalFormLayout ? [] : ['entity.name', 'entity.name_ar']),
        ]));
        sort($facts);

        return CanonicalJson::digest(array_map(static fn (string $fact): array => [$fact, FilingFacts::value($fact, $filing)], $facts));
    }

    /** Whether any of that changed since the document was made. */
    public static function movedBeside(LegalFiling $filing, LegalFilingArtifact $document): bool
    {
        $writtenIn = $document->taxonomy ?? $document->layout;
        $kept = $document->made_from['beside'] ?? null;

        // One from before this was kept cannot say so, and is made again where it asked for any of it.
        return $kept === null ? self::factsBeside($writtenIn) !== [] : $kept !== self::besideTheLines($filing, $writtenIn);
    }

    /** @return list<string> what is on record about the entity that a taxonomy or a layout asks for beside the form */
    private static function factsBeside(LegalTaxonomy|LegalFormLayout|null $writtenIn): array
    {
        return array_values(match (true) {
            $writtenIn instanceof LegalTaxonomy => $writtenIn->mappings()->pluck('entity_identifier')->map(static fn ($one): string => TaxonomyLibrary::factNamed((string) $one))->all(),
            $writtenIn instanceof LegalFormLayout => array_column(array_filter($writtenIn->places, static fn (array $place): bool => $place['source'] === LayoutPlace::FACT), 'from'),
            default => [],
        });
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
            ? ['figures' => [], 'currency' => self::currencyOf($filing), 'rule_version_ids' => [], 'days' => []]
            : $this->figures->of($asked, $filing->whose(), $filing->period_from->toDateString(), $filing->period_to->toDateString(), $filing->jurisdiction);

        return new FilingContent(
            kind: LegalFilingArtifact::FORM,
            lines: array_map(fn (FormField $field): FilingLine => match (true) {
                $field->source === FormField::FIGURE && ! isset($worked['figures'][$field->from]) => $this->line($field, FilingLine::UNMAPPED,
                    why: ['This figure is no longer worked out here.', 'لم يعد هذا الرقم يُحتسب هنا.']),
                $field->source === FormField::FIGURE => $this->figure($field, $filing, $worked['figures'][$field->from], $worked['currency'], $worked['days'][$field->from] ?? null),
                $field->source === FormField::FACT => $this->fact($field, $filing),
                $field->source === FormField::ANSWER => $this->answer($field, $filing),
                default => $this->line($field, FilingLine::UNMAPPED,
                    why: ['Nothing here says where this field comes from.', 'لا شيء هنا يبيّن مصدر هذه الخانة.']),
            }, $fields),
            currency: $worked['currency'],
            ruleVersionIds: $worked['rule_version_ids'],
            definitionDigest: $form->definitionDigest(),
            asks: self::asks($filing, $worked['unsettled'] ?? []),
        );
    }

    private function statement(LegalFiling $filing): FilingContent
    {
        $position = app(PositionAbroad::class)->statedTo(
            $filing->jurisdiction,
            $filing->legalEntity,
            $filing->period_from->toDateString(),
            $filing->period_to->toDateString(),
            new TaxDisclosure(recorded: true, modelled: true),
            $filing->company,
        );
        $ownBooks = self::isOfOwnBooks($filing);
        [$position, $instead] = $ownBooks ? self::withWhatWasTyped($filing, $position) : [$position, []];
        $draft = $this->drafts->from($position, ownBooks: $ownBooks);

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
                basis: $instead[$line['key']]['en'] ?? null,
                basisAr: $instead[$line['key']]['ar'] ?? null,
                mayBeTyped: $ownBooks && in_array($line['key'], self::FROM_PAPERS, true) && ($line['amount'] === null || isset($instead[$line['key']])),
            ), $draft['lines']),
            currency: $draft['provenance']['currency'],
            ruleVersionIds: array_values(array_unique([...array_map(
                static fn (array $rule): int => (int) $rule['rule_version_id'],
                $draft['provenance']['rules_in_force'],
            ), ...array_merge(...array_map(
                static fn (array $row): array => array_column($row['rules'], 'rule_version_id'), $position['sales_under_another_tax']['rows'],
            ))])),
            draft: $draft,
            asks: self::asks($filing, SalesUnderAnotherTax::questions(array_map(
                static fn (array $row): array => [$row['place']['id'], $row['documents_digest']],
                array_filter($position['sales_under_another_tax']['rows'], static fn (array $row): bool => $row['treatment'] === SalesUnderAnotherTax::UNSETTLED),
            ))),
        );
    }

    /**
     * Sales the figures hold that no rule settles, which somebody has to answer for before the return goes.
     *
     * The question carries the documents it is about, so an answer does not stand for others that come later.
     *
     * @param  list<array{key: string, place: string, place_ar: string}>  $unsettled  as {@see SalesUnderAnotherTax::questions()} gives them
     * @return list<FilingLine>
     */
    private static function asks(LegalFiling $filing, array $unsettled): array
    {
        return array_map(static function (array $one) use ($filing): FilingLine {
            $said = trim((string) ($filing->answers[$one['key']] ?? ''));
            $say = static fn (string $key, string $locale): string => (string) __('legal.sales_abroad.filing.'.$key, [
                'place' => $locale === 'ar' ? $one['place_ar'] : $one['place'],
            ], $locale);

            return new FilingLine(
                key: $one['key'], label: $say('label', 'en'), labelAr: $say('label', 'ar'), type: FormField::TEXT,
                state: $said === '' ? FilingLine::UNANSWERED : FilingLine::FILLED, source: FormField::ANSWER, from: null, required: true,
                value: $said === '' ? null : $said, why: $say('why', 'en'), whyAr: $say('why', 'ar'),
            );
        }, $unsettled);
    }

    /** Whether it is filled in from the own books of a company that is not on Odoo. */
    public static function isOfOwnBooks(LegalFiling $filing): bool
    {
        return $filing->whose() instanceof LegalEntity;
    }

    /** What its amounts are in where nothing worked out here says so, or null where the company never said. */
    public static function currencyOf(LegalFiling $filing): ?string
    {
        $whose = $filing->whose();

        return $whose instanceof LegalEntity ? OwnBooks::currencyOf($whose) : strtoupper((string) $whose->currency_code);
    }

    /**
     * The position of own books with what a person typed where their entries say nothing. The net is the
     * tax charged less the tax paid, so nobody types it.
     *
     * @param  array<string, mixed>  $position
     * @return array{0: array<string, mixed>, 1: array<string, array{en: string, ar: string}>} and by line, how it came to be there
     */
    private static function withWhatWasTyped(LegalFiling $filing, array $position): array
    {
        $names = FilingDraft::lines();
        $instead = [];

        foreach (self::FROM_PAPERS as $line) {
            $figure = $position['figures'][$names[$line]['figure']];
            $typed = $figure->isAvailable() ? null : self::typed($filing, $line, $position['currency'] ?? self::currencyOf($filing));

            if ($typed !== null) {
                $position['figures'][$names[$line]['figure']] = Metric::ok($typed);
                $instead[$line] = self::becauseItWasTyped($figure);
            }
        }

        [$charged, $paid] = [$position['figures']['tax_collected']->money(), $position['figures']['tax_paid']->money()];

        if ($instead !== [] && $charged !== null && $paid !== null && ! $position['figures']['tax_net']->isAvailable()) {
            $position['figures']['tax_net'] = Metric::ok($charged->minus($paid));
            $instead['net_tax_recorded'] = ['en' => (string) __('legal_books.returns.net', [], 'en'), 'ar' => (string) __('legal_books.returns.net', [], 'ar')];
        }

        return [$position, $instead];
    }

    private static function typed(LegalFiling $filing, string $key, ?string $currency): ?Money
    {
        $said = trim((string) ($filing->answers[$key] ?? ''));

        return $said === '' || $currency === null ? null : Money::of($said, $currency);
    }

    /** @return array{en: string, ar: string} */
    private static function becauseItWasTyped(Metric $missing): array
    {
        $why = FilingDraft::whyNoAmount($missing);

        return [
            'en' => (string) __('legal_books.returns.typed', ['why' => $why['en']], 'en'),
            'ar' => (string) __('legal_books.returns.typed', ['why' => $why['ar']], 'ar'),
        ];
    }

    /** @param  array{from: string, to: string}|null  $days  what it is of, where that is not the filing's own period */
    private function figure(FormField $field, LegalFiling $filing, Metric $figure, ?string $currency, ?array $days): FilingLine
    {
        $money = $figure->money()?->rounded();
        $basis = [$figure->basis, $figure->basisAr];
        $byHand = $money === null && self::isOfOwnBooks($filing);

        if ($byHand && ($money = self::typed($filing, $field->key, $currency)?->rounded()) !== null) {
            $basis = array_values(self::becauseItWasTyped($figure));
        }

        if ($money === null) {
            $because = FilingDraft::whyNoAmount($figure);

            return $this->line($field, FilingLine::UNAVAILABLE, why: [$because['en'], $because['ar']], days: $days, mayBeTyped: $byHand);
        }

        return $this->line($field, FilingLine::FILLED, $money->toDecimalString(), $money->currency, basis: $basis, days: $days, mayBeTyped: $byHand);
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
            ? $this->line($field, FilingLine::FILLED, $value, $field->type === FormField::MONEY ? self::currencyOf($filing) : null)
            : $this->line($field, FilingLine::UNANSWERED, why: ['Somebody has to fill this in.', 'على أحدهم تعبئة هذه الخانة.']);
    }

    /**
     * @param  array{0: string, 1: string}|null  $why
     * @param  array{0: ?string, 1: ?string}  $basis
     * @param  array{from: string, to: string}|null  $days
     */
    private function line(
        FormField $field, string $state, ?string $value = null, ?string $currency = null, ?array $why = null, array $basis = [null, null], ?array $days = null, bool $mayBeTyped = false,
    ): FilingLine {
        return new FilingLine(
            key: $field->key, label: $field->label, labelAr: $field->labelAr, type: $field->type,
            state: $state, source: $field->source, from: $field->from, required: $field->required,
            value: $value, currency: $currency, why: $why[0] ?? null, whyAr: $why[1] ?? null,
            section: $field->section, sectionAr: $field->sectionAr, basis: $basis[0], basisAr: $basis[1],
            firstDay: $days['from'] ?? null, lastDay: $days['to'] ?? null, mayBeTyped: $mayBeTyped,
        );
    }
}
