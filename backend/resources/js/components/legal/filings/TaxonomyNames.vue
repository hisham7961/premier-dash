<script setup>
/* What each figure here is called in this version of the taxonomy. A figure with no name is not reported. */
import { computed, shallowRef } from 'vue';
import ConceptForm from './ConceptForm.vue';
import FormSheet from './FormSheet.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import { taxonomies as api } from '../../../api/endpoints.js';
import { groupOf, nameOf, namesOf } from '../../../lib/formDefinition.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** `filingForms.vocabulary()` of the authority. */
    vocabulary: { type: Object, required: true },
    mayChange: { type: Boolean, required: true },
    dialog: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const names = computed(() => namesOf(props.vocabulary, { t, locale: locale.value }));

/** The part of a breakdown a name is for, as the taxonomy calls it. */
const partOf = ({ members }) => members.map((one) => one.member_name).join(locale.value === 'ar' ? '، ' : ', ');
const lines = computed(() => props.one.mappings
    .map((mapping) => ({ key: mapping.id, mapping, label: nameOf(names.value, mapping.figure), section: groupOf(names.value, mapping.figure) }))
    .sort((a, b) => String(a.section).localeCompare(String(b.section), locale.value) || String(a.label).localeCompare(String(b.label), locale.value)));

/** To the penny, to the whole unit, or rounded further than that, which a negative number says. */
function exactness(decimals) {
    const places = Number(decimals);
    if (decimals === 'INF') return t('legal.filing.taxonomies.exact');
    if (places === 0) return t('legal.filing.taxonomies.whole');

    return places > 0 ? tn('legal.filing.taxonomies.to', places) : t('legal.filing.taxonomies.rounded', { n: formatNumber(10 ** -places, { locale: locale.value }) });
}
const how = ({ period_type: period, unit, decimals, sign }) => [
    t(`legal.filing.taxonomies.when.${period}`),
    unit !== 'none' && exactness(decimals),
    sign === -1 && t('legal.filing.taxonomies.reversed'),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

/** Said once where it is the same for every name, which it nearly always is. */
const identified = ({ entity_identifier: number, entity_scheme: scheme }) => t('legal.filing.taxonomies.identified', {
    number: nameOf(names.value, ['registration_number', 'tax_identification_number'].includes(number) ? `entity.${number}` : `registration.${number}`),
    scheme: `\u2068${scheme}\u2069`,
});
const ways = computed(() => [...new Set(props.one.mappings.map(identified))]);

const asked = shallowRef(null);
function saved() {
    asked.value = null;
    emit('changed');
}
const drop = (line) => props.dialog.ask({
    title: t('legal.filing.taxonomies.removeName'),
    action: t('legal.filing.taxonomies.removeName'),
    body: t('legal.filing.taxonomies.removeNameBody', { figure: [line.label, partOf(line.mapping)].filter(Boolean).join(': ') }),
    danger: true,
    send: () => api.unmap(props.one.id, line.mapping.id),
});
</script>

<template>
  <Sheet :title="t('legal.filing.taxonomies.names')" :notes="[t('legal.filing.taxonomies.namesNote')]">
    <template v-if="mayChange && lines.length > 0" #acts><UiButton size="sm" @click="asked = { mapping: null }">{{ t('legal.filing.taxonomies.add') }}</UiButton></template>
    <template v-if="lines.length > 0">
      <FormSheet :lines="lines" :numbered="false" :caption="t('legal.filing.taxonomies.names')" :heads="[t('legal.filing.taxonomies.figure'), t('legal.filing.taxonomies.name')]">
        <template #value="{ line }">
          <bdi class="name">{{ line.mapping.concept_name }}</bdi>
          <bdi v-if="line.mapping.members.length > 0" class="members">{{ partOf(line.mapping) }}</bdi>
          <span class="how">{{ how(line.mapping) }}</span>
          <span v-if="ways.length > 1" class="how">{{ identified(line.mapping) }}</span>
        </template>
        <template v-if="mayChange" #acts="{ line }">
          <UiButton size="sm" variant="ghost" @click="asked = { mapping: line.mapping }">{{ t('app.edit') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="drop(line)">{{ t('legal.filing.forms.remove') }}</UiButton>
        </template>
      </FormSheet>
      <SheetPart v-if="ways.length === 1"><ListNotes :notes="ways" /></SheetPart>
    </template>
    <SheetPart v-else><NothingYet :text="t(one.files.length === 0 ? 'legal.filing.taxonomies.filesFirst' : 'legal.filing.taxonomies.noNames')">
      <UiButton v-if="mayChange && one.files.length > 0" size="sm" @click="asked = { mapping: null }">{{ t('legal.filing.taxonomies.add') }}</UiButton>
    </NothingYet></SheetPart>
    <ConceptForm :one="one" :names="names" :asked="asked" @close="asked = null" @done="saved" />
  </Sheet>
</template>

<style scoped>
.name { font-weight: var(--weight-name); }
.members { display: block; }
.how { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
</style>
