<script setup>
/*
 * What stands where in the file: each element, position or column, what of the filing goes into it
 * and how that is written. While it is a draft they are added, moved and taken out one at a time.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import FormSheet from './FormSheet.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { filingLayouts as api } from '../../../api/endpoints.js';
import { inLocale } from '../../../lib/bilingual.js';
import { nameOf, namesOf } from '../../../lib/formDefinition.js';
import {
    ALIGNS, besides, boxesOfPlace, canBeMissing, DAYS, elementsFor, exampleOf, fieldsFor, heldBy, inOrder, isOfAField, MARKS, pathOf, recordName, recordOf, repeatedIn,
    ROUNDINGS, SIGNS, sourcesFor, TYPES, withoutPlace, withPlace,
} from '../../../lib/formLayout.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** `filingForms.vocabulary()`. */
    vocabulary: { type: Object, required: true },
    mayChange: { type: Boolean, required: true },
    dialog: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values = {}) => t(`legal.filing.layouts.${key}`, values);
const said = (row, key) => inLocale(row, key, locale.value);
const names = computed(() => namesOf(props.vocabulary, { t, locale: locale.value }));

const isXml = computed(() => props.one.kind === 'xml');
const isFixed = computed(() => props.one.kind === 'fixed');
const kindsOf = (each) => each.map((type) => t(`legal.filing.forms.types.${type}`)).join(locale.value === 'ar' ? '، ' : ', ');
const fieldOf = (key) => {
    const field = props.one.fields.find((one) => one.key === key);

    return field ? `${key}: ${said(field, 'label')}` : key;
};
/** What is repeated and can be counted: an element, a record, or the rows of a sheet. */
const repeatedName = ({ key, name }) => (props.one.kind === 'sheet' ? word('theRows') : recordName(recordOf(props.one, key)) || name || key);

/* ── What is described ─────────────────────────────────────────────────────────────────── */

const filledWith = (place) => ({
    field: () => fieldOf(place.from),
    sign: () => word('says.sign', { of: fieldOf(place.from) }),
    currency: () => (place.from ? word('says.currency', { of: fieldOf(place.from) }) : word('ofTheFiling')),
    fact: () => nameOf(names.value, place.from),
    text: () => word('says.text', { of: place.text }),
    count: () => (place.from ? word('says.count', { of: repeatedName(repeatedIn(props.one).find(({ key }) => key === place.from) ?? { key: place.from }) }) : word('says.records')),
    number: () => word(isFixed.value && !place.from ? 'says.number' : 'says.time'),
    record_type: () => word('says.type', { of: recordOf(props.one, place.record)?.type || t('legal.filing.layouts.how.nothing') }),
    nothing: () => word(isXml.value && !place.attribute ? 'holdsOthers' : 'alwaysBlank'),
}[place.source]?.() ?? t(`legal.filing.layouts.sources.${place.source}`));

/** Only what is not the way anybody would expect it. */
function writtenHow(place) {
    const holds = heldBy(props.one, { ...place, field: place.from, fact: place.from });
    const how = (key, values = {}) => t(`legal.filing.layouts.how.${key}`, values);
    const nothing = how('nothing');

    return [
        isFixed.value && tn('legal.filing.layouts.how.width', place.width),
        isFixed.value && place.align === 'right' && how('atTheEnd'),
        isFixed.value && place.filling !== ' ' && how('filled', { character: place.filling }),
        ...(holds.amount ? [
            place.decimals !== null && tn('legal.filing.layouts.how.decimals', place.decimals),
            place.mark === 'comma' && how('comma'),
            place.mark === 'none' && how('noMark'),
            place.rounding !== 'none' && how(place.rounding),
            place.sign === 'after' && how('after'),
            place.sign === 'apart' && how('apart'),
            place.sign === 'none' && how('noSign'),
        ] : []),
        (place.minus || place.plus) && how('signs', { minus: place.minus || (holds.amount ? '-' : nothing), plus: place.plus || nothing }),
        holds.day && how('day', { day: place.day === 'Q' ? word('quarter') : exampleOf(place.day) }),
        place.longest && tn('legal.filing.layouts.how.longest', place.longest),
        place.cut && how('cut'),
        canBeMissing(place) && place.source !== 'nothing' && place.without === 'blank' && how('blank'),
        canBeMissing(place) && place.without === 'out' && how('out'),
        place.each?.length > 0 && how('again', { kinds: kindsOf(place.each) }),
    ].filter(Boolean).join(' ') || null;
}

const lines = computed(() => inOrder(props.one).map((place, at) => ({
    place,
    // Where it stands, as the authority's own description counts it.
    key: isFixed.value ? `${place.position}–${place.position + place.width - 1}` : isXml.value ? place.key : String(at + 1),
    label: isXml.value ? pathOf(props.one, place) : place.name,
    section: isFixed.value && props.one.settings.records.length > 1 ? recordName(recordOf(props.one, place.record)) : null,
    note: writtenHow(place),
    filled: filledWith(place),
})));
const without = computed(() => props.one.without_a_place.map((field) => `${field.key}: ${said(field, 'label')}`));

/* ── One place ─────────────────────────────────────────────────────────────────────────── */

const among = (family, values) => values.map((value) => ({ value, label: t(`legal.filing.layouts.${family}.${value}`) }));
const from = (...sources) => ({ source }) => sources.includes(source);
const itself = (place) => (place === null ? [] : [place]);

/** Where it stands. What an XML file begins with stands in nothing, and nothing moves it. */
function whereabouts(place) {
    const { one } = props;
    const beside = (above) => besides(one, place, above).map((other) => ({ value: other.key, label: other.name }));
    const after = (options, when) => ({ key: 'after', type: 'choice', label: t('legal.filing.forms.after'), placeholder: t('legal.filing.forms.first'), options, when });

    if (isFixed.value) {
        return [
            { key: 'record', type: 'choice', label: word('record'), required: true, options: one.settings.records.map((record) => ({ value: record.key, label: recordName(record) })) },
            { key: 'position', type: 'number', label: word('position'), hint: word('positionHint'), required: true },
            { key: 'width', type: 'number', label: word('width'), required: true },
        ];
    }
    if (!isXml.value) return [after(beside(null))];

    const isTheFirst = place === null ? one.places.length === 0 : place.inside === null;
    const prefixes = one.settings.namespaces.map(({ prefix }) => prefix).filter(Boolean);
    const isOne = ({ attribute }) => attribute === 'yes';

    return [
        ...(isTheFirst ? [] : [
            { key: 'attribute', type: 'yes_no', label: word('attribute'), start: 'no', required: true },
            { key: 'inside', type: 'choice', label: word('inside'), required: true, options: (values) => elementsFor(one, isOne(values), place).map((element) => ({ value: element.key, label: pathOf(one, element) })) },
            after(({ inside }) => beside(inside), (values) => !isOne(values)),
        ]),
        ...(prefixes.length > 0 ? [{ key: 'prefix', type: 'choice', label: word('prefix'), placeholder: word('noPrefix'), options: prefixes.map((value) => ({ value, label: value })) }] : []),
    ];
}

function ask(place = null) {
    const { one } = props;
    const repeated = repeatedIn(one).filter((other) => !itself(place).includes(other)).map((other) => ({ value: other.key, label: repeatedName(other) }));
    const holds = (kind) => (values) => heldBy(one, values)[kind];
    const isRepeatedRecord = ({ record }) => isFixed.value && recordOf(one, record)?.each.length > 0;
    const standsAlone = place !== null && place.inside === null;

    return props.dialog.ask({
        title: word(place === null ? 'add' : 'changePlace'),
        size: 'lg',
        fields: [
            { key: 'name', type: 'text', label: t(`legal.filing.layouts.named.${one.kind}`), required: true, wide: true },
            ...whereabouts(place),
            { key: 'source', type: 'choice', label: word('source'), required: true, options: (values) => among('sources', sourcesFor(one, values)) },

            { key: 'field', type: 'choice', label: word('field'), required: true, options: (values) => fieldsFor(one, values).map(({ key }) => ({ value: key, label: fieldOf(key) })), when: from('field', 'sign') },
            { key: 'field', type: 'choice', label: word('field'), placeholder: word('ofTheFiling'), options: (values) => fieldsFor(one, values).map(({ key }) => ({ value: key, label: fieldOf(key) })), when: from('currency') },
            { key: 'fact', type: 'choice', label: t('legal.filing.forms.fact'), required: true, options: names.value.facts, when: from('fact') },
            { key: 'text', type: 'text', label: word('words'), required: true, when: from('text') },
            { key: 'counted', type: 'choice', label: word('counted'), ...(isFixed.value ? { placeholder: word('allRecords') } : { required: true }), options: repeated, when: from('count') },
            { key: 'counted', type: 'choice', label: word('numbered'), placeholder: word('inTheFile'), options: ({ record }) => [{ value: record, label: word('timeOf') }], when: (values) => values.source === 'number' && isRepeatedRecord(values) },

            { key: 'decimals', type: 'number', label: word('decimals'), hint: word('decimalsHint'), when: holds('amount') },
            { key: 'mark', type: 'choice', label: word('mark'), required: true, start: 'point', options: among('marks', MARKS), when: holds('amount') },
            { key: 'rounding', type: 'choice', label: word('rounding'), required: true, start: 'none', options: among('roundings', ROUNDINGS), when: holds('amount') },
            { key: 'sign', type: 'choice', label: word('sign'), required: true, start: 'before', options: among('signs', SIGNS), when: holds('amount') },
            { key: 'minus', type: 'text', label: word('minus'), hint: word('minusHint'), when: (values) => holds('amount')(values) && ['before', 'after'].includes(values.sign) },
            { key: 'minus', type: 'text', label: word('minus'), when: from('sign', 'each_sign') },
            { key: 'plus', type: 'text', label: word('plus'), when: (values) => from('sign', 'each_sign')(values) || (holds('amount')(values) && ['before', 'after'].includes(values.sign)) },
            { key: 'day', type: 'choice', label: word('day'), required: true, start: DAYS[0], options: DAYS.map((value) => ({ value, label: value === 'Q' ? word('quarter') : exampleOf(value) })), when: holds('day') },

            ...(isFixed.value ? [
                { key: 'align', type: 'choice', label: word('align'), required: true, start: 'left', options: among('aligns', ALIGNS) },
                { key: 'filling', type: 'text', label: word('filling'), hint: word('fillingHint') },
            ] : [{ key: 'longest', type: 'number', label: word('longest'), when: ({ source }) => source !== 'nothing' }]),
            { key: 'cut', type: 'yes_no', label: word('cut'), start: 'no', when: holds('words') },
            { key: 'without', type: 'choice', label: word('without'), required: true, start: 'stop', options: among('withouts', isXml.value ? ['stop', 'out', 'blank'] : ['stop', 'blank']), when: (values) => canBeMissing(values) && values.source !== 'nothing' },
            { key: 'dropped', type: 'yes_no', label: word('dropped'), start: 'no', required: true, wide: true, when: ({ source, attribute }) => isXml.value && source === 'nothing' && attribute !== 'yes' },
            ...(isXml.value && !standsAlone && one.places.length > 0
                ? [{ key: 'each', type: 'several', label: word('each'), hint: word('eachHint'), options: TYPES.map((value) => ({ value, label: t(`legal.filing.forms.types.${value}`) })), when: ({ attribute }) => attribute !== 'yes' }]
                : []),
        ],
        held: boxesOfPlace(one, place),
        send: (filled) => api.change(one.id, { places: withPlace(one, place, filled) }),
    });
}

const drop = ({ place, label }) => props.dialog.ask({
    title: word('removePlace'),
    action: word('removePlace'),
    body: word('removePlaceBody', { place: label }),
    danger: true,
    send: () => api.change(props.one.id, { places: withoutPlace(props.one, place) }),
});
const mayAdd = computed(() => props.mayChange && (!isFixed.value || props.one.settings.records.length > 0));
</script>

<template>
  <Sheet :title="word('places')" :notes="[word('placesNote')]">
    <template v-if="mayAdd && lines.length > 0" #acts><UiButton size="sm" @click="ask()">{{ word('add') }}</UiButton></template>
    <FormSheet v-if="lines.length > 0" :lines="lines" :numbered="!isXml" :caption="word('places')" :heads="[word('place'), word('source')]">
      <template #value="{ line }"><bdi :dir="locale === 'ar' ? 'rtl' : 'ltr'">{{ line.filled }}</bdi></template>
      <template v-if="mayChange" #acts="{ line }">
        <UiButton size="sm" variant="ghost" @click="ask(line.place)">{{ t('app.edit') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="drop(line)">{{ t('legal.filing.forms.remove') }}</UiButton>
      </template>
    </FormSheet>
    <SheetPart v-else><NothingYet :text="word('noPlaces')">
      <UiButton v-if="mayAdd" size="sm" @click="ask()">{{ word('add') }}</UiButton>
    </NothingYet></SheetPart>
    <SheetPart v-if="lines.length > 0 && without.length > 0"><FoldedPart :label="tn('legal.filing.layouts.withoutAPlace', without.length)"><ListNotes :notes="without" /></FoldedPart></SheetPart>
  </Sheet>
</template>
