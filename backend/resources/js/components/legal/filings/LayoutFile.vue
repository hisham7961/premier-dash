<script setup>
/*
 * What is true of the whole file and not of one place in it: the namespaces of an XML file, the
 * records of a file in which everything has its position, how the columns of a sheet are kept apart.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { filingLayouts as api } from '../../../api/endpoints.js';
import { CHARACTERS, freeKey, LINE_ENDS, recordName, SEPARATORS, SHEETS, TYPES } from '../../../lib/formLayout.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    mayChange: { type: Boolean, required: true },
    dialog: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values = {}) => t(`legal.filing.layouts.${key}`, values);
const settings = computed(() => props.one.settings);
const records = computed(() => settings.value.records ?? []);
const kindsOf = (each) => each.map((type) => t(`legal.filing.forms.types.${type}`)).join(locale.value === 'ar' ? '، ' : ', ');
const among = (family, values) => values.map((value) => ({ value, label: t(`legal.filing.layouts.${family}.${value}`) }));

const facts = computed(() => ({
    xml: () => (settings.value.namespaces.length > 0
        ? settings.value.namespaces.map(({ prefix, address }) => ({ key: prefix || 'none', label: prefix || word('noPrefix'), value: address, mono: true }))
        : [{ key: 'none', label: word('namespaces'), value: word('noNamespaces') }]),
    fixed: () => [
        { key: 'characters', label: word('characters'), value: t(`legal.filing.layouts.characterSets.${settings.value.characters}`) },
        { key: 'ends', label: word('lineEnd'), value: t(`legal.filing.layouts.lineEnds.${settings.value.line_end}`), sentence: true },
    ],
    sheet: () => [
        { key: 'file', label: word('sheetFile'), value: t(`legal.filing.layouts.sheetFiles.${settings.value.file}`) },
        ...(settings.value.file === 'xlsx' ? [{ key: 'name', label: word('sheetName'), value: settings.value.sheet }] : [
            { key: 'separator', label: word('separator'), value: t(`legal.filing.layouts.separators.${settings.value.separator}`) },
            { key: 'characters', label: word('characters'), value: t(`legal.filing.layouts.characterSets.${settings.value.characters}`) },
            { key: 'ends', label: word('lineEnd'), value: t(`legal.filing.layouts.lineEnds.${settings.value.line_end}`), sentence: true },
        ]),
        { key: 'headings', label: word('headings'), value: t(settings.value.headings ? 'app.yes' : 'app.no') },
        { key: 'rows', label: word('rows'), value: settings.value.each.length > 0 ? word('forEach', { kinds: kindsOf(settings.value.each) }) : word('once'), sentence: true },
    ],
}[props.one.kind]()));

const each = (label, hint) => ({ key: 'each', type: 'several', label, hint, options: TYPES.map((value) => ({ value, label: t(`legal.filing.forms.types.${value}`) })) });
const asText = () => [
    { key: 'characters', type: 'choice', label: word('characters'), required: true, options: among('characterSets', CHARACTERS), when: ({ file }) => file !== 'xlsx' },
    // The rows of a sheet need something that ends them.
    { key: 'line_end', type: 'choice', label: word('lineEnd'), required: true, options: among('lineEnds', props.one.kind === 'sheet' ? LINE_ENDS.filter((end) => end !== 'none') : LINE_ENDS), when: ({ file }) => file !== 'xlsx' },
];

const change = () => props.dialog.ask({
    title: word('file'),
    size: 'lg',
    fields: {
        xml: () => [{
            key: 'namespaces', type: 'rows', label: word('namespaces'), add: word('addNamespace'),
            of: [{ key: 'prefix', type: 'text', label: word('prefix'), hint: word('prefixHint') }, { key: 'address', type: 'text', label: word('address'), required: true }],
        }],
        fixed: asText,
        sheet: () => [
            { key: 'file', type: 'choice', label: word('sheetFile'), required: true, options: among('sheetFiles', SHEETS) },
            { key: 'sheet', type: 'text', label: word('sheetName'), required: true, start: 'Sheet1', when: ({ file }) => file === 'xlsx' },
            { key: 'separator', type: 'choice', label: word('separator'), required: true, options: among('separators', SEPARATORS), when: ({ file }) => file !== 'xlsx' },
            ...asText(),
            { key: 'headings', type: 'yes_no', label: word('headings'), required: true, wide: true },
            each(word('rowsFor'), word('rowsForHint')),
        ],
    }[props.one.kind](),
    held: { separator: 'comma', characters: 'utf_8', line_end: 'crlf', ...settings.value },
    // Whoever takes the last namespace away sends no rows at all.
    send: (body) => api.change(props.one.id, { settings: { ...settings.value, ...(props.one.kind === 'xml' ? { namespaces: [] } : {}), ...body } }),
});

/* ── The records of a file in which everything has its position ────────────────────────── */

const rows = computed(() => records.value.map((record, at) => ({
    key: record.key,
    at,
    name: recordName(record),
    about: [
        [record.type && word('recordTyped', { type: record.type }), record.length && tn('legal.filing.layouts.how.width', record.length)].filter(Boolean).join('. '),
        record.each.length > 0 ? word('writtenForEach', { kinds: kindsOf(record.each) }) : word('writtenOnce'),
    ],
})));

function askRecord(at = null) {
    const others = records.value.filter((_, index) => index !== at);

    return props.dialog.ask({
        title: word(at === null ? 'addRecord' : 'changeRecord'),
        size: 'lg',
        fields: [
            { key: 'name', type: 'text', label: word('recordName'), required: true, wide: true },
            { key: 'after', type: 'choice', label: t('legal.filing.forms.after'), placeholder: t('legal.filing.forms.first'), options: others.map((record) => ({ value: record.key, label: recordName(record) })) },
            { key: 'type', type: 'text', label: word('recordType'), hint: word('recordTypeHint') },
            { key: 'length', type: 'number', label: word('recordLength'), hint: word('recordLengthHint') },
            each(word('recordFor'), word('recordForHint')),
        ],
        held: at === null ? { after: others.at(-1)?.key } : { ...records.value[at], after: records.value[at - 1]?.key },
        send: ({ after, ...said }) => {
            const place = others.findIndex(({ key }) => key === after) + 1;
            const record = { key: records.value[at]?.key ?? freeKey(records.value, 'r'), each: [], ...said };

            return api.change(props.one.id, { settings: { ...settings.value, records: [...others.slice(0, place), record, ...others.slice(place)] } });
        },
    });
}

const dropRecord = ({ at, name }) => props.dialog.ask({
    title: word('removeRecord'),
    action: word('removeRecord'),
    body: word('removeRecordBody', { record: name }),
    danger: true,
    send: () => api.change(props.one.id, {
        settings: { ...settings.value, records: records.value.filter((_, index) => index !== at) },
        places: props.one.places.filter(({ record }) => record !== records.value[at].key),
    }),
});
</script>

<template>
  <PageSection :title="word('file')">
    <template v-if="mayChange" #actions><UiButton size="sm" @click="change">{{ t('app.edit') }}</UiButton></template>
    <div class="whole"><FactList :facts="facts" /></div>
  </PageSection>

  <PageSection v-if="one.kind === 'fixed'" :title="word('records')" :subtitle="word('recordsNote')">
    <template v-if="mayChange && rows.length > 0" #actions><UiButton size="sm" @click="askRecord()">{{ word('addRecord') }}</UiButton></template>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template v-if="mayChange" #acts="{ row }">
        <UiButton size="sm" variant="ghost" @click="askRecord(row.at)">{{ t('app.edit') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="dropRecord(row)">{{ t('legal.filing.forms.remove') }}</UiButton>
      </template>
    </RowList>
    <NothingYet v-else :text="word('noRecords')">
      <UiButton v-if="mayChange" size="sm" @click="askRecord()">{{ word('addRecord') }}</UiButton>
    </NothingYet>
  </PageSection>
</template>

<style scoped>
.whole { padding: 4px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
</style>
