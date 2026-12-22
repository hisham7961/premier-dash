<script setup>
/*
 * What is on one version of an authority's form, and where each field is filled from. While it is a
 * draft the fields are added, moved and taken off one at a time.
 */
import { computed } from 'vue';
import FormSheet from './FormSheet.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { filingForms as api } from '../../../api/endpoints.js';
import { inLocale } from '../../../lib/bilingual.js';
import { boxesOf, nameOf, namesOf, withField, withoutField } from '../../../lib/formDefinition.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** `filingForms.vocabulary()`. */
    vocabulary: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const said = (row, key) => inLocale(row, key, locale.value);

const mayChange = computed(() => props.one.may_change && useAuthStore().can('legal.manage_jurisdictions'));
const names = computed(() => namesOf(props.vocabulary, { t, locale: locale.value }));
const lines = computed(() => props.one.fields.map((field, at) => ({
    ...field,
    at,
    label: said(field, 'label'),
    section: said(field, 'section'),
    note: field.required ? null : t('legal.filing.forms.mayBeEmpty'),
})));

/** Where a field comes from. One a figure or a fact fills is called by that; the rest say who fills them. */
const filledFrom = (line) => ({
    figure: () => nameOf(names.value, line.from),
    fact: () => nameOf(names.value, line.from),
    answer: () => t('legal.filing.forms.byAnswer'),
    none: () => t('legal.filing.forms.fromNowhere'),
}[line.source]());
const whence = (line) => (line.source === 'figure' ? names.value.figures.find(({ value }) => value === line.from)?.group : line.source === 'fact' ? t('legal.filing.forms.onRecord') : null);

/* ── One field ─────────────────────────────────────────────────────────────────────────── */

function ask(at = null) {
    const { fields } = props.one;
    const others = fields.filter((_, index) => index !== at);
    const only = (...sources) => ({ source }) => sources.includes(source);

    return props.dialog.ask({
        title: t(at === null ? 'legal.filing.forms.add' : 'legal.filing.forms.changeField'),
        size: 'lg',
        fields: [
            { key: 'key', type: 'text', label: t('legal.filing.forms.key'), hint: t('legal.filing.forms.keyHint'), required: true },
            { key: 'after', type: 'choice', label: t('legal.filing.forms.after'), placeholder: t('legal.filing.forms.first'), options: others.map((field) => ({ value: field.key, label: `${field.key}: ${said(field, 'label')}` })) },
            { key: 'label', type: 'both', label: t('legal.filing.forms.label'), required: true },
            { key: 'section', type: 'both', label: t('legal.filing.forms.section') },
            { key: 'source', type: 'choice', label: t('legal.filing.forms.source'), required: true, options: props.vocabulary.sources.map((value) => ({ value, label: t(`legal.filing.forms.sources.${value}`) })) },
            { key: 'type', type: 'choice', label: t('legal.filing.forms.type'), required: true, options: props.vocabulary.types.map((value) => ({ value, label: t(`legal.filing.forms.types.${value}`) })), when: only('answer', 'none') },
            { key: 'figure', type: 'choice', label: t('legal.filing.forms.figure'), required: true, wide: true, options: names.value.figures.map(({ value, label, group }) => ({ value, label: `${group}: ${label}` })), when: only('figure') },
            { key: 'fact', type: 'choice', label: t('legal.filing.forms.fact'), required: true, wide: true, options: names.value.facts, when: only('fact') },
            { key: 'required', type: 'yes_no', label: t('legal.filing.forms.required') },
        ],
        held: boxesOf(fields, at),
        send: (field) => api.change(props.one.id, { fields: withField(fields, at, field) }),
    });
}

const drop = (line) => props.dialog.ask({
    title: t('legal.filing.forms.removeField'),
    action: t('legal.filing.forms.removeField'),
    body: t('legal.filing.forms.removeFieldBody', { field: `${line.key}: ${line.label}` }),
    danger: true,
    send: () => api.change(props.one.id, { fields: withoutField(props.one.fields, line.at) }),
});
</script>

<template>
  <PageSection :title="t('legal.filing.forms.fields')" :subtitle="t('legal.filing.forms.fieldsNote')">
    <template v-if="mayChange && lines.length > 0" #actions><UiButton size="sm" @click="ask()">{{ t('legal.filing.forms.add') }}</UiButton></template>
    <FormSheet v-if="lines.length > 0" :lines="lines" :caption="t('legal.filing.forms.fields')" :heads="[t('legal.filing.lines.field'), t('legal.filing.forms.source')]">
      <template #value="{ line }">
        <span class="from" :class="{ 'from--none': line.source === 'none' }"><bdi>{{ filledFrom(line) }}</bdi></span>
        <span v-if="whence(line)" class="whence"><bdi>{{ whence(line) }}</bdi></span>
      </template>
      <template v-if="mayChange" #acts="{ line }">
        <UiButton size="sm" variant="ghost" @click="ask(line.at)">{{ t('app.edit') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="drop(line)">{{ t('legal.filing.forms.remove') }}</UiButton>
      </template>
    </FormSheet>
    <NothingYet v-else :text="t('legal.filing.forms.noFields')">
      <UiButton v-if="mayChange" size="sm" @click="ask()">{{ t('legal.filing.forms.add') }}</UiButton>
    </NothingYet>
  </PageSection>
</template>

<style scoped>
.from { display: block; }
.from--none { font-weight: 600; color: var(--warning-text); }
.whence { display: block; font-size: 12.5px; line-height: 1.65; color: var(--text-muted); }
</style>
