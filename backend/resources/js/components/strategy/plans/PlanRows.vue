<script setup>
/*
 * Plans, each as its version in force tells it: what it is for, and beside it how its key results stand, a piece of the bar
 * for each of them. What is late and what waits for somebody stands with it, the days, sums and names in a quiet line.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatFacts, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lastsFrom, sumsOf, VERSION_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ plans: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.list.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });

const LOOKS = { reached: 'is-good', on_track: 'is-done', behind: 'is-behind', missed: 'is-missed', not_known: 'is-unknown' };
const rows = computed(() => props.plans.map((one) => {
    const { shown } = one;
    const results = (one.results ?? []).filter(({ count }) => count > 0);
    const isTold = one.version_in_force !== null && results.length > 0;

    return {
        key: one.id, one, to: `/strategy/plans/${one.id}`, state: sentenceOf(one.state.label, locale.value), tone: VERSION_TONES[one.state.value],
        summary: shown?.summary && shown.summary !== one.name ? asWritten(shown.summary) : null,
        about: [
            formatFacts([shown ? lastsFrom(shown.starts_on, shown.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) : null, shown?.owner ? asWritten(shown.owner.name) : word('noOwner'), shown?.countries.length > 0 ? formatList(shown.countries.map((code) => countryName(code, locale.value)), locale.value) : null], locale.value),
            formatFacts([shown ? tn('strategy.plans.list.objectives', shown.objectives) : null, shown ? tn('strategy.plans.list.initiatives', shown.initiatives) : null, shown?.budget === null ? word('budgetWithheld') : shown?.budget.length > 0 ? word('budget', { sums: formatList(sumsOf(shown.budget, locale.value), locale.value) }) : null], locale.value),
            one.instead_of ? word('insteadOf', { name: asWritten(one.instead_of.name) }) : null,
        ].filter(Boolean),
        pieces: isTold ? results.flatMap(({ state, count }) => Array.from({ length: count }, (_, index) => ({ key: `${state.value}${index}`, look: LOOKS[state.value] }))) : [],
        results: isTold ? word('results', { of: formatList(results.map(({ state, count }) => `${sentenceOf(state.label, locale.value)} ${number(count)}`), locale.value) }) : null,
        late: one.late > 0 ? tn('strategy.plans.list.late', one.late) : null,
        waits: [
            one.waiting_version ? { key: 'waits', tone: 'warning', label: word('waits', { n: one.waiting_version }) } : null,
            one.has_open_review ? { key: 'review', tone: 'warning', label: word('review') } : null,
            one.drafts > 0 && one.version_in_force !== null ? { key: 'draft', tone: 'info', label: word('draft') } : null,
        ].filter(Boolean),
    };
}));
</script>

<template>
  <ul class="plans">
    <li v-for="row in rows" :key="row.key">
      <div class="plans__is">
        <h3><OpenableName :to="row.to"><bdi>{{ row.one.name }}</bdi></OpenableName></h3>
        <StatusChip :tone="row.tone" :label="row.state" />
        <p v-if="row.summary" class="plans__for"><bdi>{{ row.summary }}</bdi></p>
        <p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p>
      </div>
      <div class="plans__stands">
        <div v-if="row.pieces.length > 0" class="plans__bar" aria-hidden="true"><i v-for="piece in row.pieces" :key="piece.key" :class="piece.look" /></div>
        <p v-if="row.results">{{ isolateFigures(row.results) }}</p>
        <p v-if="row.late" class="is-late">{{ isolateFigures(row.late) }}</p>
        <StatusChip v-for="one in row.waits" :key="one.key" :tone="one.tone" :label="one.label" />
      </div>
    </li>
  </ul>
</template>

<style scoped>
.plans { container-type: inline-size; display: grid; gap: var(--space-6); margin: 0; padding: var(--space-5) var(--table-inset); list-style: none; }
.plans li { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) var(--space-7); }
.plans__is, .plans__stands { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.plans h3 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; overflow-wrap: anywhere; }
.plans p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.plans .plans__for { max-width: 60ch; font-size: var(--type-2); color: var(--text); }
.plans .is-late { color: var(--critical); }
.plans__bar { display: flex; gap: 3px; inline-size: 100%; block-size: 14px; margin-block-end: var(--space-1); }
.plans__bar i { flex: 1 1 0; border-radius: var(--corner-mark); }
.plans__bar i:first-child { border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.plans__bar i:last-child { border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); }
.is-good, .is-done { background: var(--good); }
.is-done { background: var(--body); }
.is-behind { background: var(--watch); }
.is-missed { background: var(--critical); }
.is-unknown { background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px); }
@container (min-width: 52rem) { .plans li { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); } }
</style>
