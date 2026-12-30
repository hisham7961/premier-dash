<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\PeriodName;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\LegalTaxonomy;

/**
 * A filing as a table for a person to read: one line for each field, with what stands in it.
 *
 * A field with no source says so in the place of its value, and an amount that could not be worked
 * out is never printed as nothing.
 */
final class FilingSheet
{
    /**
     * @param  ?LegalTaxonomy  $taxonomy  the one this copy is written in, if it is
     * @return array{title: string, headers: list<string>, columns: list<string>, types: list<string>, value_column: int, rows: list<list<string>>, notes: list<string>}
     */
    public static function of(LegalFiling $filing, FilingContent $content, string $locale, ?LegalTaxonomy $taxonomy = null): array
    {
        $arabic = $locale === 'ar';
        $sheet = $content->draft !== null
            ? self::statement($content->draft, $locale, $taxonomy !== null)
            : self::form($filing->form, $content, $arabic);

        $versions = $filing->version === 1 ? [] : [$arabic
            ? 'الإصدار '.$filing->version.' من هذا الإقرار، ويحل محلّ الإصدار الذي قبله. السبب: '.$filing->amendment_reason
            : 'Version '.$filing->version.' of this filing. It replaces the version before it, because: '.$filing->amendment_reason];

        // A form has a column to say it in. A statement has none, so it is said above its lines.
        $typed = $content->draft === null ? [] : array_filter($content->lines, static fn (FilingLine $line): bool => $line->mayBeTyped && $line->isFilled());
        $byHand = $typed === [] ? [] : [(string) __('legal_books.returns.typed_lines', [
            'lines' => implode($arabic ? '، ' : ', ', array_map(static fn (FilingLine $line): string => $arabic ? $line->labelAr : $line->label, $typed)),
        ], $locale)];

        return [...$sheet, 'notes' => [FilingReadiness::disclaimer()[$arabic ? 'ar' : 'en'], ...$versions, ...$byHand, ...$sheet['notes']]];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{title: string, headers: list<string>, columns: list<string>, types: list<string>, value_column: int, rows: list<list<string>>, notes: list<string>}
     */
    private static function statement(array $draft, string $locale, bool $mapped): array
    {
        // Asked for only once every figure it needs is there. See `refusals()`.
        $payload = (new FilingDraft)->writerPayload($draft, $locale) ?? ['title' => '', 'headers' => [], 'rows' => [], 'meta' => ['notes' => []]];
        $already = [
            // Every file opens with what class of document it is, and every filing with the disclaimer.
            ...array_values((array) ArtifactClass::describe(ArtifactClass::DRAFT)),
            ...array_values(FilingReadiness::disclaimer()),
            ...array_values((array) $draft['disclaimer']),
            ...($mapped ? [$draft['provenance']['taxonomy_note'], $draft['provenance']['taxonomy_note_ar']] : []),
        ];

        return [
            'title' => $payload['title'],
            'headers' => $payload['headers'],
            'columns' => ['field', 'state', 'amount', 'currency'],
            'types' => ['text', 'text', 'money', 'text'],
            'value_column' => 2,
            'rows' => $payload['rows'],
            'notes' => array_values(array_diff($payload['meta']['notes'], $already)),
        ];
    }

    /** @return array{title: string, headers: list<string>, columns: list<string>, types: list<string>, value_column: int, rows: list<list<string>>, notes: list<string>} */
    private static function form(LegalFormDefinition $form, FilingContent $content, bool $arabic): array
    {
        $sections = array_filter($content->lines, static fn (FilingLine $line): bool => $line->section !== '') !== [];

        return [
            'title' => (string) ($arabic ? $form->title_ar : $form->title),
            'headers' => [
                ...($sections ? [$arabic ? 'القسم' : 'Section'] : []),
                ...($arabic ? ['الخانة', 'البيان', 'القيمة', 'العملة', 'ملاحظة'] : ['Field', 'Name', 'Value', 'Currency', 'Note']),
            ],
            'columns' => [...($sections ? ['section'] : []), 'field', 'label', 'value', 'currency', 'note'],
            // A column of answers: amounts, dates, names. Each amount is still a figure, on its own.
            'types' => [...($sections ? ['text'] : []), 'text', 'text', 'text', 'text', 'text'],
            'value_column' => $sections ? 3 : 2,
            'rows' => array_map(static fn (FilingLine $line): array => [
                ...($sections ? [$arabic ? $line->sectionAr : $line->section] : []),
                $line->key,
                $arabic ? $line->labelAr : $line->label,
                $line->value ?? (string) (FilingLine::describe($line->state)[$arabic ? 'ar' : 'en'] ?? ''),
                (string) $line->currency,
                (string) ($line->isFilled() ? ($arabic ? $line->basisAr : $line->basis) : ($arabic ? $line->whyAr : $line->why)),
            ], $content->lines),
            'notes' => [
                // Where it is published: an address as a rule, and at times a day.
                $arabic
                    ? 'النموذج: '.$form->named()['ar'].'، كما وُصف هنا من '.PeriodName::dayOrWords((string) $form->published_at, 'ar')
                    : 'Form: '.$form->named()['en'].', as described here from '.PeriodName::dayOrWords((string) $form->published_at, 'en'),
                ...($content->in(FilingLine::UNMAPPED) === [] ? [] : [$arabic
                    ? 'خانات لا مصدر لها هنا: '.count($content->in(FilingLine::UNMAPPED)).'. وكل منها مبيَّن في مكانه.'
                    : 'Fields with no source here: '.count($content->in(FilingLine::UNMAPPED)).'. Each one says so in its place.']),
            ],
        ];
    }

    /**
     * The same lines for a program: the state in a column of its own, and no value where there is none.
     *
     * @return array{columns: array<string, string>, rows: list<list<?string>>}
     */
    public static function records(FilingContent $content, bool $arabic): array
    {
        return [
            'columns' => array_fill_keys(['field', 'section', 'label', 'type', 'state', 'value', 'currency', 'note'], 'text'),
            'rows' => array_map(static fn (FilingLine $line): array => [
                $line->key,
                ($arabic ? $line->sectionAr : $line->section) ?: null,
                $arabic ? $line->labelAr : $line->label,
                $line->type,
                $line->state,
                $line->value,
                $line->currency,
                $line->isFilled() ? ($arabic ? $line->basisAr : $line->basis) : ($arabic ? $line->whyAr : $line->why),
            ], $content->lines),
        ];
    }

    /**
     * Why no file may be made: a figure the filing needs that could not be worked out.
     *
     * A field nobody has filled in or mapped is another matter. That file can be made, and shows it.
     *
     * @return list<array{code: string, message: string, message_ar: string}>
     */
    public static function refusals(FilingContent $content): array
    {
        $missing = array_filter(
            $content->in(FilingLine::UNAVAILABLE),
            static fn (FilingLine $line): bool => $line->required && $line->source === FormField::FIGURE,
        );

        return array_values(array_map(static fn (FilingLine $line): array => [
            'code' => FilingLine::UNAVAILABLE.':'.$line->key,
            'message' => $line->label.': '.$line->why,
            'message_ar' => $line->labelAr.': '.$line->whyAr,
        ], $missing));
    }
}
