<script setup>
/*
 * The company label: one of the owner's companies, named, in the colour he chose for it.
 *
 * Note 6, in his words: "a label with the company's name, for instance on an invoice or a
 * customer, so that when I am showing all the companies I know which company each record is
 * under — and I already picked a colour for the company, so make the label that colour."
 *
 * The colour has been stored and served the whole time and drawn nowhere; this is the only
 * thing in the web client that draws it, and every surface that wants one uses this component
 * rather than its own span, so one derivation governs them all.
 *
 * ## The name is never dropped
 *
 * Colour is reinforcement here and never the signal. The company's name is in the chip in
 * every state, including the one where the derivation has had to move the owner's colour a
 * long way to make it legible — a reader who cannot distinguish two of the owner's accents
 * reads two different names, and a monochrome print of a page is still correct. That is also
 * why there is no two-letter-abbreviation mode: the owner asked about one in note 6's open
 * questions and it has not been answered, and an abbreviation with the colour as the only
 * other channel would be exactly the chip that stops working without colour.
 *
 * ## Why the colours arrive as custom properties
 *
 * Two inks are computed per chip, one per theme, and handed to the element; the stylesheet
 * picks between them on `data-theme`. Reading the theme in JavaScript instead would mean every
 * chip on a page of fifty rows recomputing when the owner flips the theme, and the first paint
 * after a reload guessing. See `composables/companyChips.js` for how the inks are derived and
 * what they are measured against.
 */
import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { companyChipStyle } from '../composables/companyChips.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /*
     * A company id, or the company itself. Both, because the two kinds of caller genuinely
     * hold different things and neither should have to convert: a list row carries the bare
     * `company_id` its endpoint sends, while a record's `source.companies` is already a full
     * `CompanySummaryResource` with the name and the accent on it. Given an id, the grant in
     * the auth store is what resolves it — the one list on the client that holds both.
     */
    companyId: { type: [Number, String], default: null },
    company: { type: Object, default: null },
    /** `sm` for a row of a dense table, `md` for a page header or a pill. */
    size: { type: String, default: 'md' },
    /*
     * Whether the chip names itself to a screen reader.
     *
     * True by default, so a chip standing on its own in a page header is announced as "Company:
     * …" rather than as a bare name. A table cell passes false: `DataTable` already gives the
     * column a `<th scope="col">` and a `data-label` for its phone layout, so the prefix would
     * be the word "Company" twice.
     */
    labelled: { type: Boolean, default: true },
});

const auth = useAuthStore();
const { t } = useI18n();

/**
 * The company this chip is about, or null when it cannot be named.
 *
 * A record can carry a company id this reader's grant does not hold — a list narrowed after
 * the page was fetched, or a payload from a company that has since been revoked. There is
 * nothing honest to draw for that: a coloured chip with no name, or one reading "Company 7",
 * asserts a fact the client does not have. So the chip renders nothing at all, and the row
 * reads as it did before this component existed.
 */
const resolved = computed(() => {
    if (props.company) return props.company;
    if (props.companyId === null || props.companyId === '') return null;

    const wanted = Number(props.companyId);

    return auth.companies.find((company) => company.id === wanted) ?? null;
});

/* The owner's own rename wins, exactly as it does in the switcher's company list. */
const name = computed(() => {
    const company = resolved.value;
    const label = company?.display_name ?? company?.name ?? null;

    return typeof label === 'string' && label.trim() !== '' ? label : null;
});

const style = computed(() => companyChipStyle(resolved.value));
</script>

<template>
    <span v-if="name" class="company" :class="`company--${size}`" :style="style" :title="name">
        <span v-if="labelled" class="sr-only">{{ t('recordSource.company') }}: </span>
        <!-- The dot is the colour said twice, for the glance that does not read the name. It
             is decorative: everything it conveys is in the name beside it. -->
        <span aria-hidden="true" class="company__dot" />
        <bdi class="company__name">{{ name }}</bdi>
    </span>
</template>

<style scoped>
/*
 * The ink is the one derived colour: it is the text, it is mixed into the background, and the
 * border and the dot are taken from it too. One colour rather than four means the chip cannot
 * end up with a border from one company and a fill from another, and it means the tint is
 * always visible — a tint mixed from the raw accent left a dark accent indistinguishable from
 * the dark theme's own navy card.
 *
 * The 14% share is `CHIP_TINT` in `composables/companyChips.js`, which is where the ink is
 * measured against exactly this mix. The two must move together; `companyChips.test.mjs`
 * reads the share out of this file and fails if they drift.
 */
.company {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    font-weight: 600;
    white-space: nowrap;
    max-inline-size: 100%;
    color: var(--company-ink-light);
    background: color-mix(in srgb, var(--company-ink-light) 14%, var(--surface));
    border: 1px solid color-mix(in srgb, var(--company-ink-light) 38%, transparent);
}
:root[data-theme='dark'] .company {
    color: var(--company-ink-dark);
    background: color-mix(in srgb, var(--company-ink-dark) 14%, var(--surface));
    border-color: color-mix(in srgb, var(--company-ink-dark) 38%, transparent);
}
.company--sm {
    padding: 1px 7px;
    font-size: 11.5px;
    line-height: 16px;
}
.company--md {
    padding: 3px 9px;
    font-size: 12.5px;
    line-height: 16px;
}
.company__dot {
    inline-size: 6px;
    block-size: 6px;
    border-radius: 999px;
    background: currentColor;
    flex: none;
}
.company__name {
    /* A company's name is its own: whichever script it is written in, it keeps its direction
       inside a page set in the other one — the `DateRangePill` precedent, and the reason an
       Arabic name inside an English table was reading with its punctuation at the wrong end. */
    unicode-bidi: isolate;
    overflow: hidden;
    text-overflow: ellipsis;
}
/* A table cell is the one place the name may be cut: eight columns and a long company name
   otherwise push the figures off the card. The full name is on the element's `title`, and the
   chip is never the only place the record names its company — the record view spells it out
   in the facts block. */
.company--sm .company__name { max-inline-size: 14ch; }
</style>
