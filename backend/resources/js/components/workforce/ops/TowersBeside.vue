<script setup>
/*
 * The towers of all offices of the reader beside each other: what is wrong and what waits first and large, the rest
 * small. Each number is the one the tower of its office tells and leads to its list there. Nothing is added up over
 * two offices, and an office whose counts are not known says so in their place.
 */
import { computed } from 'vue';
import CountLinks from './CountLinks.vue';
import DataTable from '../../DataTable.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import TablePager from '../../TablePager.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { besideIn, clockOf, clockStands, listOf, waitsForSomebody, waitsForYou, wrongIn } from '../../../lib/workforce/ops.js';
import { digitsFor } from '../../../lib/workforce/cost.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.beside.${key}`, words);
const list = useWorkforceList((ask, params) => ask('/tower', params), [], { of: 'mine' });
const now = computed(() => list.resource.data.value?.data ?? null);
const meta = computed(() => list.resource.data.value?.meta ?? null);
/** The clock of the server is one for all of them: while it stands no number of what is wrong can be trusted. */
const stands = computed(() => clockStands(now.value.clock, t, locale.value));
const columns = computed(() => ['office', 'wrong', 'yours', 'now', 'cost'].map((key) => ({ key, label: word(key), width: { wrong: '26%', yours: '22%' }[key] })));
const rows = computed(() => now.value.offices.map((office) => ({
    ...office, called: asWritten(inLocale(office, 'name', locale.value)), to: `/workforce/tower?office=${office.id}`,
    ...(office.counts === null ? {} : { wrong: wrongIn(office.counts), yours: waitsForYou(office.counts), others: waitsForSomebody(office.counts), beside: besideIn(office.counts) }),
})));
const digits = ({ total, actual, estimated, held }) => digitsFor(total, actual, estimated, held);

useWhileUnderWay(() => now.value !== null, () => list.resource.again(), 60000);
</script>

<template>
  <ResourceState :resource="list.resource" :rows="8">
    <div v-if="now" class="towers">
      <p v-if="stands" class="towers__stands" role="alert"><UiIcon name="alert" :size="20" />{{ isolateFigures(stands) }}</p>
      <DataTable :columns="columns" :rows="rows" :empty-text="word('none')" framed>
        <template #cell-office="{ row }">
          <div class="office">
            <OpenableLink :to="row.to" class="office__name">{{ row.called }}</OpenableLink>
            <span v-if="row.held" class="office__held">{{ word(`held.${row.held.scope}.${row.held.kind}`) }} <SinceWhen :since="row.held.since" :zone="row.zone" /></span>
            <span class="office__small">{{ row.kind === 'group' ? `${word('group')}${locale === 'ar' ? '،' : ','} ` : '' }}{{ clockOf(row.zone, locale) }}</span>
          </div>
        </template>
        <template #cell-wrong="{ row }">
          <span v-if="row.why" class="unknown">{{ saidIn(row.why, locale) }}</span>
          <CountLinks v-else-if="row.wrong.length > 0" :counts="row.wrong" :office="row.id" inline />
          <span v-else-if="stands" class="quiet">{{ word('notKnown') }}</span>
          <span v-else class="well"><UiIcon name="check" :size="18" />{{ word('nothingWrong') }}</span>
        </template>
        <template #cell-yours="{ row }">
          <span v-if="row.why" class="quiet">{{ word('notKnown') }}</span>
          <div v-else>
            <CountLinks v-if="row.yours.length > 0" :counts="row.yours" :office="row.id" inline />
            <CountLinks v-if="row.others.length > 0" :counts="row.others" :office="row.id" inline small />
            <span v-if="row.yours.length + row.others.length === 0" class="quiet">{{ word('nothingYours') }}</span>
          </div>
        </template>
        <template #cell-now="{ row }">
          <span v-if="row.why" class="quiet">{{ word('notKnown') }}</span>
          <div v-else class="beside">
            <router-link v-for="one in row.beside" :key="one.key" :to="listOf(one.key, row.id)" :class="{ 'beside--nought': one.count === 0 }"><strong class="num">{{ formatNumber(one.count, { locale }) }}</strong> <span>{{ t(`workforce.ops.counts.${one.key}`) }}</span></router-link>
          </div>
        </template>
        <template #cell-cost="{ row }">
          <span v-if="row.why" class="quiet">{{ word('notKnown') }}</span>
          <span v-else-if="row.cost_today === null" class="quiet">{{ saidIn(row.cost_why, locale) }}</span>
          <div v-else class="cost">
            <OpenableLink :to="`/workforce/costs?office=${row.id}`" :class="{ 'beside--nought': Number(row.cost_today.total) === 0 }"><MoneyText :value="row.cost_today.total" :currency="row.cost_today.currency" :decimals="digits(row.cost_today)" /></OpenableLink>
            <span v-if="row.cost_today.unmeasured > 0" class="quiet">{{ isolateFigures(tn('workforce.ops.tower.unmeasured', row.cost_today.unmeasured)) }}</span>
          </div>
        </template>
      </DataTable>
      <TablePager v-if="meta.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="list.set({ page: $event })" />
      <p class="towers__counted" role="status">{{ isolateFigures(word('counted', { when: formatDateTime(meta.as_of, locale) })) }}</p>
    </div>
  </ResourceState>
</template>

<style scoped>
.towers { display: grid; gap: var(--space-3); }
.towers > * { min-width: 0; }
.towers__stands { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--danger-text); }
.towers__counted { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.office { display: grid; gap: var(--space-1); }
.office__name { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-2); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.office__held { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--warning-text); }
.office__small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet, .unknown { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.unknown { font-weight: 500; color: var(--text); }
.well { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--positive-text); }
.beside { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); font-size: var(--type-1); }
.beside a { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 36px; color: var(--text-muted); text-decoration: none; }
.beside a:hover, .beside a:focus-visible { text-decoration: underline; text-underline-offset: 3px; }
.beside strong { font-size: var(--type-2); color: var(--text); }
.beside .beside--nought strong { font-weight: 400; color: var(--text-muted); }
.cost { display: grid; gap: var(--space-1); font-size: var(--type-1); }
/* The questions are read across, so what answers them begins at one height. */
.towers :deep(.table td) { vertical-align: top; }
/* On a card the numbers stand under their question from one edge, however many there are. */
@media (max-width: 640px) {
  .towers :deep(.table td:not(.td--primary)) { display: block; padding-block: var(--space-2); text-align: start; }
  .towers :deep(.table td:not(.td--primary)::before) { display: block; max-width: none; }
  .towers :deep(.table td:not(.td--primary) > div) { justify-items: start; text-align: start; }
}
</style>
