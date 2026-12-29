<script setup>
/*
 * What one line of a report was added up from, opened where the line stands: the first few parts by their size, whose each is, and the way
 * to the page that has all of them with their rates and shares.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import ResourceState from '../ResourceState.vue';
import Share from '../records/Share.vue';
import UiIcon from '../UiIcon.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { formatFacts, formatNumber } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { useGroup } from '../../composables/useGroup.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    report: { type: Number, required: true },
    line: { type: Number, required: true },
    hue: { type: String, default: 'violet' },
    count: { type: Number, default: 0 },
});
const MOST = 6;

const { t, tn, locale } = useI18n();
const { id: group } = useGroup();
const listed = useResource((signal) => api.parts(group.value, props.report, props.line, {}, signal), { immediate: true });

const sizeOf = ({ amount }) => (isAvailable(amount) ? Math.abs(Number(amount.value)) : 0);
const parts = computed(() => [...listed.data.value.data].sort((a, b) => sizeOf(b) - sizeOf(a)));
const top = computed(() => Math.max(1e-9, ...parts.value.map(sizeOf)));
const shown = computed(() => parts.value.slice(0, MOST).map((part) => ({
    key: part.id,
    name: part.account ? formatFacts([part.account.code, part.account.name].map(asWritten), locale.value) : said(part.kind, locale.value),
    whose: formatFacts([part.company ? asWritten(part.company.name) : null, part.side.code === 'companies' ? null : said(part.side, locale.value)], locale.value),
    amount: part.amount, share: sizeOf(part) / top.value, isTaken: part.side.code !== 'companies',
})));
const rest = computed(() => Math.max(0, (listed.data.value.meta?.total ?? props.count) - shown.value.length));
</script>

<template>
  <ResourceState :resource="listed" :rows="3">
    <ul class="parts">
      <li v-for="part in shown" :key="part.key">
        <span class="parts__name"><span>{{ part.name }}</span><small v-if="part.whose">{{ part.whose }}</small></span>
        <Share :of="part.share" :hue="part.isTaken ? 'graphite' : hue"><FigureText :metric="part.amount" :show-currency="false" /></Share>
      </li>
    </ul>
    <router-link class="parts__all" :to="{ name: 'consolidation.line', params: { group, report, line } }">{{ t('consolidation.statement.all') }}<span v-if="rest > 0" class="parts__rest">{{ tn('consolidation.statement.more', rest, { n: formatNumber(rest, { locale }) }) }}</span><UiIcon name="chevron" class="mirror" :size="15" /></router-link>
  </ResourceState>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.parts li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); padding: var(--space-2) var(--space-5); border-block-start: 1px solid var(--line); font-size: var(--type-1); }
.parts__name { display: grid; min-inline-size: 0; overflow-wrap: anywhere; }
.parts__name small { font-size: var(--type-0); color: var(--text-3); }
.parts__all { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; margin-inline-start: var(--space-5); color: inherit; font-size: var(--type-1); font-weight: var(--weight-word); text-decoration: none; }
.parts__all:hover { text-decoration: underline; text-underline-offset: 4px; }
.parts__rest { color: var(--text-3); font-weight: var(--weight-text); }
@media (max-width: 640px) { .parts li { padding-inline: var(--space-2); } .parts__all { margin-inline-start: var(--space-2); } }
</style>
