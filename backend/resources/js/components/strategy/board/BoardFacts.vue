<script setup>
/* What lay before the board, frozen as it was that day: each fact with how far it can be relied on and the days it is about. The first of a kind names the kind. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import FactValue from '../FactValue.vue';
import NothingYet from '../../legal/NothingYet.vue';
import SaidLines from '../SaidLines.vue';
import StandingChip from '../StandingChip.vue';
import { amountOf } from '../../../lib/strategy/board.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ session: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.facts.${key}`, values);
const SECTIONS = ['goal', 'profile', 'figures', 'forecast', 'money', 'whatif', 'law', 'evidence', 'assumptions', 'lessons'];
const placeOf = ({ section }) => (SECTIONS.includes(section) ? SECTIONS.indexOf(section) : SECTIONS.length);

const columns = computed(() => ['what', 'says', 'standing', 'days'].map((key) => ({ key, label: word(key), primary: key === 'what', prose: key === 'what' })));
const valueOf = (one) => {
    if (one.figure) return { figure: { metric: one.figure, kind: one.figure.currency ? 'money' : 'count' } };
    if (one.section === 'money' && one.more?.base) return { said: { text: word('likely', { amount: amountOf(one.more.base, one.more, locale.value) }) } };

    return null;
};
const rows = computed(() => props.session.facts.map((one) => ({
    id: one.key, one, what: sentenceOf(one.said, locale.value), section: word(`sections.${SECTIONS.includes(one.section) ? one.section : 'other'}`), value: valueOf(one),
    days: daysOf(one.on ?? (one.from || one.to ? { start: one.from ?? one.to, end: one.to ?? one.from } : null), locale.value) ?? word('noDays'),
})).sort((a, b) => placeOf(a.one) - placeOf(b.one)).map((row, at, all) => ({ ...row, begins: all[at - 1]?.section !== row.section })));
const missing = computed(() => props.session.missing.map(({ said }) => said));
</script>

<template>
  <CenterRegion framed :title="word('title')" :subtitle="word('subtitle')" :withheld="session.facts_withheld">
    <NothingYet v-if="rows.length === 0" :text="session.facts_withheld ? t('strategy.parts.region.withheld') : word('none')" />
    <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => row.one.link" :most="20">
      <template #cell-what="{ row }"><span class="what"><strong>{{ isolateFigures(row.what) }}</strong><span :class="{ 'sr-only': !row.begins }">{{ row.section }}</span></span></template>
      <template #cell-says="{ row }"><FactValue v-if="row.value" :fact="row.value" /><span v-else class="dim" :class="{ 'sr-only': row.one.is_known }">{{ word(row.one.is_known ? 'asSaid' : 'unknown') }}</span></template>
      <template #cell-standing="{ row }"><StandingChip :standing="row.one.standing" /></template>
      <template #cell-days="{ row }">{{ isolateFigures(row.days) }}</template>
    </DataTable>
  </CenterRegion>
  <CenterRegion v-if="missing.length > 0" :title="word('missing')" :subtitle="word('missingNote')"><SaidLines tone="danger" :said="missing" /></CenterRegion>
</template>

<style scoped>
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what strong { font-weight: 500; }
.what span, .dim { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
