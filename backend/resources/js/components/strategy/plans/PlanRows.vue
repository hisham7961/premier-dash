<script setup>
/* Plans, each as its version in force tells it: what it is for, how its goals stand, what is late and what waits for somebody. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { lastsFrom, sumsOf, VERSION_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plans: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.list.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const rows = computed(() => props.plans.map((one) => {
    const { shown } = one;
    const results = (one.results ?? []).filter(({ count }) => count > 0);

    return {
        key: one.id, one, name: one.name, to: `/strategy/plans/${one.id}`, state: sentenceOf(one.state.label, locale.value), tone: VERSION_TONES[one.state.value], done: ['replaced', 'ended'].includes(one.state.value),
        about: [
            shown?.summary ? { text: asWritten(shown.summary) } : null,
            formatFacts([shown ? lastsFrom(shown.starts_on, shown.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) : null, shown?.owner ? asWritten(shown.owner.name) : word('noOwner'), shown?.countries.length > 0 ? formatList(shown.countries.map((code) => countryName(code, locale.value)), locale.value) : null], locale.value),
            formatFacts([shown ? tn('strategy.plans.list.objectives', shown.objectives) : null, shown ? tn('strategy.plans.list.initiatives', shown.initiatives) : null, shown?.budget === null ? word('budgetWithheld') : shown?.budget.length > 0 ? word('budget', { sums: formatList(sumsOf(shown.budget, locale.value), locale.value) }) : null], locale.value),
            one.version_in_force !== null && results.length > 0 ? word('results', { of: formatList(results.map(({ state, count }) => `${sentenceOf(state.label, locale.value)} ${number(count)}`), locale.value) }) : null,
            one.late > 0 ? { text: tn('strategy.plans.list.late', one.late), tone: 'danger' } : null,
            one.instead_of ? word('insteadOf', { name: asWritten(one.instead_of.name) }) : null,
        ].filter((line) => line?.text ?? line),
    };
}));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <span class="chips">
        <StatusChip v-if="row.one.waiting_version" tone="warning" :label="word('waits', { n: row.one.waiting_version })" />
        <StatusChip v-if="row.one.has_open_review" tone="warning" :label="word('review')" />
        <StatusChip v-if="row.one.drafts > 0 && row.one.version_in_force !== null" tone="info" :label="word('draft')" />
      </span>
    </template>
  </RowList>
</template>

<style scoped>
.chips { display: flex; flex-wrap: wrap; gap: 6px; margin-block-start: 6px; }
.chips:empty { display: none; }
</style>
