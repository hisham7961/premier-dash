<script setup>
/* One account at a bank: what it holds in each currency on which day, what is restricted there and why, and its journal of the books. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import ViewFigure from '../ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ account: { type: Object, required: true }, may: { type: Boolean, default: false }, hasJournals: { type: Boolean, default: false } });
defineEmits(['restrict', 'connect', 'release']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.treasury.${key}`, values);
const day = (on) => formatDate(on, locale.value);

const columns = computed(() => ['currency', 'day', 'booked', 'restricted', 'free', ...(props.account.holds.some(({ missing }) => isAvailable(missing) && Number(missing.value) > 0) ? ['missing'] : [])]
    .map((key) => ({ key, label: word(key), primary: key === 'currency', numeric: !['currency', 'day'].includes(key) })));
const asRow = (one) => ({
    key: one.id, one, name: sentenceOf(one.reason.title, locale.value),
    about: [
        one.about,
        [word('since', { day: day(one.from_day) }), one.until_day ? word('until', { day: day(one.until_day) }) : word('noEnd')].join(' · '),
        one.paper && word('paper', { paper: one.paper }), one.is_left_out && word('leftOut'), word('recordedBy', { name: one.by ?? word('somebody') }),
        one.state === 'ended' && word('ended', { day: day(one.ended_at), name: one.ended_by ?? word('somebody'), why: one.ended_why }),
    ],
});
const of = (state) => props.account.restrictions.filter((one) => one.state === state).map(asRow);
const stand = computed(() => of('stands'));
const ended = computed(() => of('ended'));
</script>

<template>
  <PageSection :title="account.name" framed>
    <template v-if="may" #actions>
      <UiButton size="sm" variant="secondary" @click="$emit('restrict')">{{ word('restrict.act') }}</UiButton>
      <UiButton v-if="hasJournals" size="sm" variant="ghost" @click="$emit('connect')">{{ word(account.journal ? 'journal.change' : 'journal.act') }}</UiButton>
    </template>
    <p v-if="account.left_out" class="note">{{ sentenceOf(account.left_out.title, locale) }}</p>
    <p v-if="account.holds.length === 0" class="note">{{ word('neverTold') }}</p>
    <DataTable v-else :columns="columns" :rows="account.holds" row-key="currency">
      <template #cell-day="{ row }">{{ row.day ? day(row.day) : word('neverTold') }}</template>
      <template v-for="key in ['booked', 'restricted', 'free', 'missing']" :key="key" #[`cell-${key}`]="{ row }"><ViewFigure :metric="row[key]" /></template>
    </DataTable>
    <p v-if="account.journal" class="note">{{ isolateFigures(word('isJournal', { name: account.journal.name ?? account.journal.key })) }} <span v-if="account.journal.in_the_books" class="books">{{ word('inTheBooks') }}: <ViewFigure :metric="account.journal.in_the_books" /></span></p>
    <p v-else-if="hasJournals" class="note">{{ word('noJournal') }}</p>
    <template v-if="stand.length > 0">
      <h3 class="t-label">{{ word('restrictions') }}</h3>
      <RowList bare :rows="stand">
        <template #aside="{ row }"><ViewFigure :metric="row.one.amount" /></template>
        <template v-if="may" #acts="{ row }"><UiButton size="sm" variant="secondary" @click="$emit('release', row.one)">{{ word('release.act') }}</UiButton></template>
      </RowList>
    </template>
    <FoldedPart v-if="ended.length > 0" :label="tn('enterprise.treasury.earlier', ended.length)">
      <RowList bare :rows="ended"><template #aside="{ row }"><ViewFigure :metric="row.one.amount" /></template></RowList>
    </FoldedPart>
  </PageSection>
</template>

<style scoped>
.note { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.books { white-space: nowrap; }
</style>
