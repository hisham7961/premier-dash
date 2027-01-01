<script setup>
/* What this reader was sent about briefs, by which way, and what became of it. A way that is not set up says so. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import TablePager from '../../TablePager.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { OUTCOME_TONES } from '../../../lib/strategy/office.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

/** `ifAny` beside a page that says already that nothing is written yet: what was sent is shown, and no second emptiness under the first. */
defineProps({ ifAny: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.office.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);
const { resource, rows: sent, meta, set } = useStrategyList((ask, params) => ask('/office/sent', params), [], { under: 'sent' });
const rows = computed(() => sent.value.map((one) => ({
    key: one.id, name: inLocale(one, 'body', locale.value) || inLocale(one, 'title', locale.value), to: one.link, ways: one.deliveries,
    about: [
        inLocale(one, 'body', locale.value) ? inLocale(one, 'title', locale.value) : null,
        inOneLine([when(one.sent_at), one.read_at ? word('briefings.read', { at: when(one.read_at) }) : word('briefings.unread')], locale.value),
        one.acknowledged_at ? word('acts.takenBy', { name: asWritten(one.acknowledged_by ?? ''), at: when(one.acknowledged_at) }) : null,
    ].filter(Boolean),
})));
const says = ({ channel, outcome }) => word('ways.says', { way: word(`ways.${channel}`), outcome: word(`ways.outcomes.${outcome}`) });
</script>

<template>
  <CenterRegion v-if="!ifAny || rows.length > 0 || resource.error.value" :title="word('briefings.sent')" :subtitle="word('briefings.sentNote')" :resource="resource">
    <NothingYet v-if="rows.length === 0" :text="word('briefings.noneSent')"><OpenableLink class="way" to="/strategy/briefing?show=settings">{{ word('briefings.toSettings') }}</OpenableLink></NothingYet>
    <FirstFew v-else v-slot="{ rows: shown }" :rows="rows" :most="3">
      <div class="sent"><RowList :rows="shown">
        <template #within="{ row }"><p v-if="row.ways.length > 0" class="ways"><span v-for="(one, at) in row.ways" :key="at" :class="{ ways__missed: !['positive', undefined].includes(OUTCOME_TONES[one.outcome]) }">{{ says(one) }}</span></p></template>
      </RowList></div>
    </FirstFew>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" />
  </CenterRegion>
</template>

<style scoped>
/* What was sent is short, so three stand beside each other where there is room. */
.sent :deep(.rows) { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr)); }
.ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ways__missed { color: var(--watch); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
