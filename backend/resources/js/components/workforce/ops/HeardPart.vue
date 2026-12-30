<script setup>
/*
 * What this office heard of, day by day with the hour down the edge, and what came of each: the work or the project it became by its name, or nothing with its
 * reason.
 */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import Register from '../../layout/Register.vue';
import ResourceState from '../../ResourceState.vue';
import StateMark from '../shared/StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WaysOut from '../shared/WaysOut.vue';
import { formatDate } from '../../../lib/format.js';
import { hereOf } from '../../../lib/workforce/gov.js';
import { isolateFigures } from '../../figureText.js';
import { partsOf } from '../../../lib/workforce/alongTheDay.js';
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
const days = computed(() => [...Map.groupBy(rows.value, ({ happened_there: there }) => partsOf(there).day)].map(([day, some]) => ({ day, some })));
</script>

<template>
  <NothingYet v-if="list.isFirst.value" leads shape="days" :text="word('none')" :means="word('noneSays')" />
  <Register v-else :label="word('title')" :noun="word('title')" :held="meta?.total ?? null" :notes="[word('says')]" opening="band">
    <template #bar><FilterBar><UiField :label="word('state')" for-id="heard-state"><UiSelect id="heard-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event || null })" /></UiField></FilterBar></template>
    <ResourceState :resource="list.resource" :rows="6">
      <NothingYet v-if="rows.length === 0" :text="filters.state ? word('noneOfThese') : word('none')"><UiButton v-if="filters.state" size="sm" @click="set({ state: null })">{{ t('workforce.ops.schedules.showAll') }}</UiButton></NothingYet>
      <section v-for="{ day, some } in days" v-else :key="day" class="heard">
        <h2 class="heard__day">{{ isolateFigures(formatDate(day, locale)) }}</h2>
        <LineRows>
          <OneLine v-for="one in some" :key="one.id" :name="saidIn(one.trigger.names, locale) ?? word('unknown')">
            <template #mark><time class="heard__hour num" :datetime="one.happened_at">{{ partsOf(one.happened_there).hour }}</time></template>
            <template v-if="one.of > 0 || one.is_critical || one.ways?.length > 0" #under>
              <span v-if="one.of > 0">{{ isolateFigures(tn('workforce.ops.heard.of', one.of)) }}</span>
              <StatusChip v-if="one.is_critical" tone="danger" :label="word('critical')" />
              <WaysOut :ways="one.ways" />
            </template>
            <template #end>
              <div class="heard__came">
                <StateMark of="heard" :state="one.state" :why="saidIn(one.why, locale)" />
                <p v-for="project in one.projects ?? []" :key="`p${project.id}`"><OpenableName :to="hereOf(project.to)"><bdi>{{ project.title }}</bdi></OpenableName> <StateMark of="project" :state="project.state" /></p>
                <p v-for="order in one.orders" :key="order.id"><OpenableName v-if="order.title" :to="hereOf(order.to)"><bdi>{{ order.title }}</bdi></OpenableName><span v-else>{{ t('workforce.ops.list.closed') }}</span> <StateMark of="order" :state="order.stage" /></p>
              </div>
            </template>
          </OneLine>
        </LineRows>
      </section>
    </ResourceState>
    <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
  </Register>
</template>

<style scoped>
.heard { padding-block: var(--space-4) var(--space-2); }
.heard + .heard { padding-block-start: 0; }
.heard__day { margin: 0; padding-inline: var(--table-inset, 0); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.heard__hour { min-inline-size: 64px; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.heard__came { display: grid; gap: var(--space-1); inline-size: min(100%, 420px); text-align: start; font-size: var(--type-2); line-height: var(--leading-body); }
.heard__came p { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); margin: 0; color: var(--text); overflow-wrap: anywhere; }
@container rows (min-width: 36rem) { .heard__came { inline-size: 380px; } }
</style>
