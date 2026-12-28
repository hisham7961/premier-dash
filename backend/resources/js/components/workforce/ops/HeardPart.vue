<script setup>
/* What this office heard of, and what came of each: work, work that stood there already, or nothing with its reason. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WaysOut from '../shared/WaysOut.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.ops.heard.${key}`);
const list = useWorkforceList(async (ask, { state, page, per_page: size }) => {
    const { data, meta } = await ask('/heard', { ...(state ? { state } : {}), ...(page ? { page } : {}), ...(size ? { per_page: size } : {}) });

    return { data, meta: { ...meta, last_page: meta.pages, per_page: Number(size ?? 25) } };
}, ['state'], { under: 'heard' });
const { filters, rows, meta, set } = list;
const states = computed(() => ['all', 'waiting', 'given', 'joined', 'nothing'].map((state) => ({ value: state === 'all' ? '' : state, label: t(`workforce.ops.heard.states.${state}`) })));
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('says')" :resource="list.resource" :rows="6" :is-empty="({ data }) => data.length === 0" :empty="filters.state ? word('noneOfThese') : `${word('none')} ${word('noneSays')}`">
    <template #actions><UiField :label="word('state')" for-id="heard-state"><UiSelect id="heard-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField></template>
    <template #empty><UiButton v-if="filters.state" size="sm" @click="set({ state: null })">{{ t('workforce.ops.schedules.showAll') }}</UiButton></template>
    <ul class="heard">
      <li v-for="one in rows" :key="one.id">
        <p class="heard__what">{{ saidIn(one.trigger.names, locale) ?? word('unknown') }} <StatusChip v-if="one.is_critical" tone="danger" :label="word('critical')" /></p>
        <p class="heard__about">{{ isolateFigures(formatDateTime(one.happened_at, locale, meta?.zone)) }}<span v-if="one.of > 0">{{ isolateFigures(tn('workforce.ops.heard.of', one.of)) }}</span></p>
        <StateMark of="heard" :state="one.state" :why="saidIn(one.why, locale)" />
        <WaysOut :ways="one.ways" />
        <ul v-if="one.projects?.length > 0" class="heard__orders">
          <li v-for="project in one.projects" :key="project.id"><OpenableName :to="hereOf(project.to)"><bdi>{{ project.title }}</bdi></OpenableName> <StateMark of="project" :state="project.state" /></li>
        </ul>
        <ul v-if="one.orders.length > 0" class="heard__orders">
          <li v-for="order in one.orders" :key="order.id"><OpenableName v-if="order.title" :to="hereOf(order.to)"><bdi>{{ order.title }}</bdi></OpenableName><span v-else>{{ t('workforce.ops.list.closed') }}</span> <StateMark of="order" :state="order.stage" /></li>
        </ul>
      </li>
    </ul>
    <TablePager v-if="meta && meta.total > 25" :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
  </WorkforceRegion>
</template>

<style scoped>
.heard, .heard__orders { margin: 0; padding: 0; list-style: none; }
.heard { padding: var(--space-1) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.heard > li { padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.heard > li:last-child { border-block-end: 0; }
.heard p { margin: 0 0 var(--space-1); line-height: var(--leading-body); }
.heard__what { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.heard__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.heard__orders { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); overflow-wrap: anywhere; }
</style>
