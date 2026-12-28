<script setup>
/* What companies think of doing together: what each gives and gets, the dealings between them, and what the law says between each two. */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import FactList from '../../legal/FactList.vue';
import LawCard from '../LawCard.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { callsBy } from '../../../lib/strategy/group.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.together.${key}`, values);
const called = computed(() => callsBy({ companies: [...props.record.companies, ...props.scope.companies] }, locale.value));
const content = computed(() => props.record.content);
const facts = computed(() => [
    { key: 'about', label: word('about'), value: t(`strategy.group.about.${content.value.about}`), sentence: true }, { key: 'purpose', label: word('purpose'), value: content.value.purpose },
    { key: 'risks', label: word('risks'), value: content.value.risks ?? word('noRisks') },
    ...['starts_on', 'ends_on', 'review_on'].map((key) => ({ key, label: word(key), value: formatDate(content.value[key], locale.value) || null })),
]);
const things = computed(() => content.value.sides.map((one) => ({ key: String(one.company_id), name: called.value(one.company_id) })));
const lines = computed(() => ['gives', 'gets'].map((key) => ({ key, label: word(key) })));
const sideOf = ({ key }) => content.value.sides.find((one) => String(one.company_id) === key);
const dealings = computed(() => content.value.dealings.map((one, index) => ({
    key: index, name: one.what,
    about: [
        word('fromTo', { from: asWritten(called.value(one.from)), to: asWritten(called.value(one.to)) }),
        one.amount ? word(`each.${one.every}`, { amount: `${formatDecimal(one.amount, { decimals: decimalsOf(one.amount), locale: locale.value })} ${one.currency}`, basis: t(`strategy.parts.project.bases.${one.basis}`) }) : word('noAmount'),
    ],
})));
</script>

<template>
  <PageSection :title="word('title')"><SaidLines :said="record.said" /><FactList :facts="facts" /></PageSection>
  <PageSection :title="word('sides')">
    <CompareTable :things="things" :lines="lines" :caption="word('sides')">
      <template v-for="key in ['gives', 'gets']" :key="key" #[`cell-${key}`]="{ thing }"><bdi v-if="sideOf(thing)[key]" class="says">{{ sideOf(thing)[key] }}</bdi><span v-else class="none">{{ word('notWritten') }}</span></template>
    </CompareTable>
  </PageSection>
  <PageSection :title="word('dealings')" :subtitle="dealings.length > 0 ? word('dealingsNote') : null"><RowList v-if="dealings.length > 0" :rows="dealings" /><p v-else class="none">{{ word('noDealings') }}</p></PageSection>
  <PageSection :title="word('law')" :subtitle="word('lawNote')">
    <div class="law"><LawCard v-for="one in record.between" :key="`${one.one}-${one.other}`" :standing="one.standing" :title="word('betweenTwo', { one: asWritten(called(one.one)), other: asWritten(called(one.other)) })" /></div>
  </PageSection>
</template>

<style scoped>
.law { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-3); align-items: start; }
.says { font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
