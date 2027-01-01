<script setup>
/*
 * How the public web is read for every company here: whether it is read at all, each way to it with its
 * state, the public lists that are searched, and the sites that were read.
 */
import { computed, nextTick, ref } from 'vue';
import ClosedPart from '../../../components/ClosedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import PublicLists from '../../../components/strategy/fetch/PublicLists.vue';
import ReadSites from '../../../components/strategy/fetch/ReadSites.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WaysToTheWeb from '../../../components/strategy/fetch/WaysToTheWeb.vue';
import WebRoads from '../../../components/strategy/fetch/WebRoads.vue';
import { formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { glide } from '../../../lib/motion.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const center = useStrategyApi();
const sources = useStrategyResource((ask) => ask('/sources'));
const now = computed(() => sources.data.value?.data ?? null);
const { busy, refusals, run } = useAct();

const isRead = computed(() => now.value.is_allowed_here && !now.value.is_paused);
const n = (value) => formatNumber(value, { locale: locale.value });
const counted = computed(() => ['hosts', 'pages'].map((key) => ({ key, label: t(`strategy.fetch.counts.${key}`), value: n(now.value.counts[key]) })));
const lately = computed(() => ['visits_in_a_day', 'resting', 'closed'].map((key) => ({ key, label: t(`strategy.fetch.counts.${key}`), value: n(now.value.counts[key]) })));
const stateOf = (way) => (way.is_held ? 'held' : way.state);
const roads = computed(() => [...now.value.adapters].sort((one, other) => one.is_paid - other.is_paid).map((way) => ({
    key: way.key, name: t(`strategy.fetch.ways.${way.key}.name`), state: stateOf(way), says: t(`strategy.fetch.ways.states.${stateOf(way)}`), price: t(way.is_paid ? 'strategy.fetch.costs' : 'strategy.fetch.costsNothing'),
})));
/** A way that is turned on and cannot be used: what this page asks somebody to mend. One that is off is off on purpose. */
const broken = computed(() => now.value.adapters.filter(({ state }) => state === 'not_ready').map((way) => ({ key: way.key, kind: t('strategy.fetch.ways.states.not_ready'), title: t(`strategy.fetch.ways.${way.key}.name`), note: said(way.reason, locale.value) })));

/** The way that is read in full: the one that was pressed, else the one that waits, else the first. */
const pressed = ref(null);
const detail = ref(null);
const chosen = computed({
    get: () => pressed.value ?? broken.value[0]?.key ?? roads.value[0]?.key ?? null,
    set: async (key) => { pressed.value = key; await nextTick(); detail.value?.scrollIntoView?.({ block: 'nearest', behavior: glide() }); },
});
const look = async () => { if (await run(() => center.post('/sources/browser/look'))) { useUiStore().toast(t('strategy.fetch.ways.lookedAt')); await sources.load(); } };
const turn = async () => { if (await run(() => center.put('/sources/pause', { paused: !now.value.is_paused }))) await sources.load(); };
</script>

<template>
  <StrategyPage :title="t('strategy.fetch.title')" :subtitle="t('strategy.fetch.subtitle')">
    <ResourceState :resource="sources" :rows="8">
      <Gripping form="step" :rows="[176, 190]" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('strategy.fetch.ways.title')" :wide="12" :grips="grips">
            <dl class="counts"><div v-for="one in counted" :key="one.key"><dd class="num">{{ one.value }}</dd><dt>{{ one.label }}</dt></div></dl>
            <WebRoads v-model="chosen" :ways="roads" :label="t('strategy.fetch.ways.title')" />
            <template #foot><p class="order">{{ t('strategy.fetch.ways.subtitle') }}</p></template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="!isRead" rank="signal" :title="t('strategy.fetch.isHeld')" :wide="12" :grips="grips">
            <p class="says">{{ t(now.is_allowed_here ? 'strategy.fetch.isHeldNote' : 'strategy.fetch.notAllowedNote') }}</p>
            <template v-if="now.may_manage && now.is_allowed_here" #foot><UiButton size="sm" :loading="busy" @click="turn">{{ t('strategy.fetch.resume') }}</UiButton></template>
          </Tile>
          <NeedsYou v-else :title="t('strategy.fetch.ways.states.not_ready')" :items="broken" :nothing="t('strategy.fetch.allReady')" :grips="grips">
            <template v-if="now.may_manage && broken[0]?.key === 'browser'" #acts><UiButton variant="primary" size="sm" :loading="busy" @click="look">{{ t('strategy.fetch.ways.look') }}</UiButton></template>
          </NeedsYou>
        </template>
        <Tile :title="t(isRead ? 'strategy.fetch.isRead' : 'strategy.fetch.isHeld')" :wide="12">
          <p v-if="isRead" class="says">{{ t('strategy.fetch.isReadNote') }}</p>
          <dl class="lately"><div v-for="one in lately" :key="one.key"><dt>{{ one.label }}</dt><dd class="num">{{ one.value }}</dd></div></dl>
          <RefusalNote :reasons="refusals" />
          <template v-if="now.may_manage && isRead" #foot><UiButton size="sm" variant="danger-quiet" :loading="busy" @click="turn">{{ t('strategy.fetch.pause') }}</UiButton></template>
        </Tile>
      </Gripping>

      <div class="pair">
        <div ref="detail" class="pair__way"><WaysToTheWeb :ways="now.adapters" :services="now.services" :may-manage="now.may_manage" :chosen="chosen" :waiting="isRead ? broken.slice(0, 1).map(({ key }) => key) : []" @changed="sources.load()" /></div>
        <div class="pair__lists"><PublicLists :lists="now.lists" :known="now.known_lists" :may-manage="now.may_manage" @changed="sources.load()" /></div>
      </div>
    </ResourceState>

    <ClosedPart part="sites" />
    <ReadSites v-if="now?.may_manage" @changed="sources.load()" />

    <p class="never"><b>{{ t('strategy.fetch.never.title') }}</b> {{ t('strategy.fetch.never.body') }}</p>
  </StrategyPage>
</template>

<style scoped>
.pair { display: grid; gap: var(--space-2); margin-block-start: var(--space-2); }
.pair > div { display: grid; min-inline-size: 0; }
.pair__way { scroll-margin-block: 90px var(--space-4); }
@media (min-width: 1180px) { .pair { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
.order { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0 0 var(--space-3); }
.counts div { display: flex; align-items: baseline; gap: var(--space-2); }
.counts dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.counts dt { font-size: var(--type-2); color: var(--text-2); }
.lately { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-head); }
.lately div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); }
.lately dt { color: var(--text-2); }
.lately dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-figure); }
/* Beside the roads it is as tall as they are: the three counts take that room and are read from afar. */
@media (min-width: 1100px) {
    .lately { flex: 1; align-content: space-evenly; }
    .lately div { align-items: center; }
    .lately dd { font-size: var(--type-5); line-height: var(--leading-tight); }
}
.says, .never { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.on-signal .says { color: inherit; font-size: var(--type-2); }
.never { max-width: 70ch; }
.never b { color: var(--text); font-weight: var(--weight-name); }
</style>
