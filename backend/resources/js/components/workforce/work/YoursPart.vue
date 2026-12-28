<script setup>
/*
 * What waits for the reader in this office, by what is asked of them: how many of each, the first on the signal with
 * the way to do it, and beside it every one of them behind the name of what it asks. Nothing waiting is one line.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LineRows from '../shared/LineRows.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WayTo from '../shared/WayTo.vue';
import WorkRow from './WorkRow.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { rowOf } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ what, label, label_ar, total, rows }]`, the most pressing first. */
    groups: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const waiting = computed(() => props.groups.filter(({ total }) => total > 0));
/** What the reader does already is no question to them: it stands beside what waits. */
const ASKS = ['asks_you', 'to_approve', 'to_review'];
const items = computed(() => waiting.value.filter(({ what }) => ASKS.includes(what)).map((group) => {
    const order = group.rows[0] ? rowOf(group.rows[0], (key) => t(`workforce.work.${key}`)) : null;

    return { key: group.what, kind: inLocale(group, 'label', locale.value), figure: { metric: { value: group.total, state: 'ok' }, kind: 'count' }, title: order && inLocale(order, 'title', locale.value), to: order?.to ?? null };
}));
const act = (what) => t(`workforce.work.yours.act.${what}`);
</script>

<template>
  <div class="yours" :class="{ 'yours--two': waiting.length > 0 }">
    <NeedsYou :title="t('workforce.work.yours.title')" :items="items" :nothing="t('workforce.work.yours.none')">
      <template #acts="{ item }"><WayTo v-if="item.to" :aria-label="`${act(item.key)}: ${item.title}`" :to="item.to">{{ act(item.key) }}</WayTo></template>
    </NeedsYou>
    <div v-if="waiting.length > 0" class="yours__all">
      <FoldedPart v-for="(group, at) in waiting" :key="group.what" :label="inLocale(group, 'label', locale)" :says="formatNumber(group.total, { locale })" :open="at === 0">
        <LineRows :label="inLocale(group, 'label', locale)">
          <WorkRow v-for="row in group.rows" :key="row.id" v-slot="{ order }" :row="row" :own="group.what === 'yours'">
            <OpenableLink v-if="order.to && ASKS.includes(group.what)" class="yours__act" :to="order.to" :aria-label="`${act(group.what)}: ${order.title}`">{{ act(group.what) }}</OpenableLink>
          </WorkRow>
        </LineRows>
        <OpenableLink v-if="group.what === 'yours' && group.total > group.rows.length" class="yours__act" to="/workforce/work?as=list&who=me">{{ tn('workforce.work.yours.all', group.total) }}</OpenableLink>
      </FoldedPart>
    </div>
  </div>
</template>

<style scoped>
.yours, .yours__all { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; }
.yours__act { display: inline-flex; align-items: center; min-height: 32px; color: var(--text); font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
@media (min-width: 1000px) { .yours--two { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
</style>
