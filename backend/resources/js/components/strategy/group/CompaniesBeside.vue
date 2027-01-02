<script setup>
/*
 * Several companies beside one another by what each part of the center says of them, under the matter it belongs to. In a line every company has a
 * bar on the scale of that line: of a hundred where it is reckoned of a hundred, else of the most any of them has. One company's answer never
 * stands in for another's. What is nought with all of them, or known of none, leaves the grid and is named under it.
 */
import { computed } from 'vue';
import FactCell from './FactCell.vue';
import LinesBeside from './LinesBeside.vue';
import Untold from '../../ui/Untold.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { pageOf } from '../../../lib/strategy/group.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ matters, nought, unknown }` of `laidByMatter`. */
    laid: { type: Object, required: true },
    /** `[{ id, name, isPlanned }]` */
    companies: { type: Array, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.stand.${key}`, values);
const columns = computed(() => props.companies.map((one) => ({ key: one.id, name: one.name, to: pageOf('/strategy/knowledge', one.id) })));
const groups = computed(() => props.laid.matters.map((matter) => ({
    ...matter, name: word(`matters.${matter.key}`),
    lines: matter.lines.map((line) => ({ ...line, label: sentenceOf(line.title, locale.value), note: line.asOf ? t('strategy.group.lines.asOf', { day: formatDate(line.asOf, locale.value) }) : null })),
})));
const nought = computed(() => (props.laid.nought.length > 0 ? word('noughtOfAll', { what: formatList(props.laid.nought.map((title) => sentenceOf(title, locale.value)), locale.value) }) : null));
const nameOf = (id) => props.companies.find((one) => one.id === id)?.name ?? '';
/** Why a line is known of nobody, and the lines it holds for. */
const unknown = computed(() => {
    const by = new Map();
    for (const line of props.laid.unknown) {
        const whys = Map.groupBy(line.of, (of) => sentenceOf(of.fact?.why_none ?? of.why_none, locale.value) ?? t('strategy.parts.notKnown'));
        // Two companies may have nothing for two reasons: each reason then names whose it is.
        const why = whys.size < 2 ? [...whys.keys()][0] ?? t('strategy.parts.notKnown') : [...whys].map(([said, of]) => `${formatList(of.map(({ company_id: id }) => asWritten(nameOf(id))), locale.value)}: ${said}`).join(' ');
        by.set(why, [...(by.get(why) ?? []), sentenceOf(line.title, locale.value)]);
    }

    return [...by].map(([why, names]) => ({ why, names }));
});
</script>

<template>
  <div class="beside">
    <LinesBeside v-if="groups.length > 0" :columns="columns" :groups="groups" :caption="t('strategy.group.lines.caption')" :share="(line, one) => line.of[one.key]?.share ?? null">
      <template #cell="{ line, column }"><FactCell v-if="line.of[column.key]" :of="line.of[column.key].of" :day="line.asOf === null" /></template>
    </LinesBeside>
    <p v-if="nought">{{ nought }}</p>
    <section v-if="unknown.length > 0"><h3>{{ t('strategy.group.lines.unknown') }}</h3><Untold :groups="unknown" /></section>
  </div>
</template>

<style scoped>
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.beside p { margin: 0; color: var(--text-2); }
.beside h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
