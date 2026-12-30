<script setup>
/*
 * The places that tax one profit: which part of it each of them taxes by an approved rule, and what
 * somebody recorded for that or has still to record.
 *
 * No figure here is read off the books. Which sales or wages a law counts in a place is the law's to
 * say, so a person records them, and nought is recorded too.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import MoneyText from '../../MoneyText.vue';
import RowList from '../RowList.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { taxAdjustments as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    entityId: { type: [String, Number], required: true },
    places: { type: Array, required: true },
    /** What can be recorded for one: `{ code, en, ar, has_a_whole, is_a_number }`. */
    measures: { type: Array, required: true },
    /** The books and the period a figure is recorded for, as the request names them. */
    of: { type: Object, required: true },
    currency: { type: String, default: '' },
    mayRecord: { type: Boolean, default: false },
    /** Why a place is open, where the page leads with it: it is not said a second time in its row. */
    led: { type: String, default: null },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const word = (key, values) => t(`legal.filing.adjustments.${key}`, values);
const measureOf = (code) => props.measures.find((one) => one.code === code);
const nameOf = (place) => inLocale(place, 'name', locale.value);
const written = (value, currency) => [formatDecimal(value, { decimals: decimalsOf(value, 0), locale: locale.value }), currency].filter(Boolean).join(' ');

const figureRow = (figure) => ({
    key: figure.measure,
    figure,
    name: said(measureOf(figure.measure), locale.value),
    about: figure.id === null ? [word('places.missing')] : [
        figure.everywhere !== null && word('places.ofAll', { all: written(figure.everywhere, figure.currency) }),
        word('by', { name: asWritten(figure.recorded_by), date: formatDate(figure.recorded_at, locale.value) }),
    ],
    quote: figure.basis,
    state: figure.id === null ? word('open') : undefined,
    tone: 'warning',
});

const rows = computed(() => props.places.map((place) => {
    const why = inLocale(place, 'why', locale.value);

    return {
        key: place.id,
        place,
        name: nameOf(place),
        about: [
            ...(place.rule === null ? [place.is_open ? why !== props.led && { text: why, tone: 'danger' } : why] : [
                word('under', { rule: inLocale(place.rule, 'title', locale.value) }),
                said(place.rule.says, locale.value),
                place.rule.counts && word('places.counted', { what: said(place.rule.counts, locale.value) }),
            ]),
            // What the law of the home country makes of a profit that is taxed here too.
            ...(place.also ?? []).map((one) => (one.is_open ? { text: said(one, locale.value), tone: 'danger' } : said(one, locale.value))),
        ],
        state: place.is_open ? word('places.open') : undefined,
        tone: 'warning',
        figures: place.figures.map(figureRow),
        // What nobody has said anything about yet. A figure that is asked for has a button of its own.
        others: props.measures.filter(({ code }) => !place.figures.some(({ measure }) => measure === code)),
    };
}));

/* ── Recording one, correcting it, taking it out ───────────────────────────────────────── */

const doing = ref(null);
const inCurrency = (label, measure) => (measure && !measure.is_a_number ? t('app.inCurrency', { label, currency: props.currency }) : label);

function fieldsFor({ place, others }, measure) {
    return [
        ...(measure ? [] : [{
            key: 'measure', type: 'choice', label: word('places.what'), hint: word('places.unit', { currency: props.currency }), required: true,
            options: others.map((one) => ({ value: one.code, label: said(one, locale.value) })),
        }]),
        { key: 'here', type: 'number', label: inCurrency(word('places.here', { place: nameOf(place) }), measure), required: true },
        {
            key: 'everywhere', type: 'number', label: inCurrency(word('places.everywhere'), measure), required: true,
            when: (values) => (measure ?? measureOf(values.measure))?.has_a_whole === true,
        },
        { key: 'basis', type: 'long', label: word('basis'), hint: word('basisHint'), required: true },
    ];
}

const form = computed(() => {
    const { act, row, figure } = doing.value ?? {};
    const measure = figure && measureOf(figure.measure);
    const about = measure ? { what: said(measure, locale.value), place: row.name } : { place: row?.name };
    const why = { key: 'reason', type: 'long', label: word('why'), hint: word('whyHint'), required: true };
    const record = (body) => api.recordPlace(props.entityId, { ...props.of, jurisdiction_id: row.place.id, ...(measure ? { measure: measure.code } : {}), ...body });

    return act && {
        record: () => ({
            title: word(measure ? 'places.recordOf' : 'places.recordFor', about), action: word('record'), said: word('places.recorded'),
            fields: fieldsFor(row, measure), send: record,
        }),
        correct: () => ({
            title: word('places.correctOf', about), action: t('app.save'), said: word('places.recorded'), body: word('places.correctBody'),
            fields: [...fieldsFor(row, measure), why], held: { here: figure.here, everywhere: figure.everywhere, basis: figure.basis },
            send: (body) => record({ ...body, instead_of: figure.id }),
        }),
        takeOut: () => ({
            title: word('places.takeOutOf', about), action: word('takeOut'), said: word('places.takenOut'), body: word('places.takeOutBody'), danger: true,
            fields: [why], send: ({ reason }) => api.removePlace(figure.id, reason),
        }),
    }[act]();
});
const calls = (key, row, figure) => word(`places.${key}`, { what: said(measureOf(figure.measure), locale.value), place: row.name });
</script>

<template>
  <Sheet :title="word('places.title')" :notes="[word('places.body')]">
    <SheetPart>
    <RowList bare :rows="rows">
      <template #within="{ row }">
        <RowList v-if="row.figures.length > 0" bare class="of-place" :rows="row.figures">
          <template #within="{ row: { figure } }">
            <div v-if="Number(figure.everywhere) > 0" class="of" aria-hidden="true"><Stretch look="rest" :round="5" /><Stretch :round="5" :style="{ inlineSize: `${Math.min(100, (Number(figure.here) / Number(figure.everywhere)) * 100)}%` }" /></div>
          </template>
          <template #aside="{ row: { figure } }">
            <template v-if="figure.id !== null">
              <MoneyText v-if="figure.currency" class="amount" :value="figure.here" :currency="figure.currency" />
              <bdi v-else class="amount">{{ written(figure.here) }}</bdi>
            </template>
          </template>
          <template v-if="mayRecord" #acts="{ row: { figure } }">
            <UiButton v-if="figure.id === null" size="sm" :aria-label="calls('recordOf', row, figure)" @click="doing = { act: 'record', row, figure }">{{ word('record') }}</UiButton>
            <template v-else>
              <UiButton size="sm" variant="ghost" :aria-label="calls('correctOf', row, figure)" @click="doing = { act: 'correct', row, figure }">{{ word('places.correct') }}</UiButton>
              <UiButton size="sm" variant="ghost" :aria-label="calls('takeOutOf', row, figure)" @click="doing = { act: 'takeOut', row, figure }">{{ word('takeOut') }}</UiButton>
            </template>
          </template>
        </RowList>
        <UiButton v-if="mayRecord && row.others.length > 0" class="other" size="sm" variant="ghost" :aria-label="word('places.recordFor', { place: row.name })" @click="doing = { act: 'record', row }">
          {{ word('places.record') }}
        </UiButton>
      </template>
    </RowList>
    </SheetPart>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </Sheet>
</template>

<style scoped>
.amount { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.of-place { margin-block-start: var(--space-2); }
.of { display: grid; inline-size: min(100%, 22rem); block-size: 10px; margin-block: var(--space-1); }
.of > * { grid-area: 1 / 1; inline-size: 100%; block-size: 100%; }
.other { justify-self: start; margin-block-start: var(--space-2); }
</style>
