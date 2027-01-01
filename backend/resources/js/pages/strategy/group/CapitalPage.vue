<script setup>
/*
 * Where the next sum should go: what several companies ask capital for leads, and beside it what an order of them is weighed by. Once somebody lays
 * it, the order leads. It stands in the address and is written down nowhere until it is kept as a comparison.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AskedFor from '../../../components/strategy/group/AskedFor.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import GroupNotes from '../../../components/strategy/group/GroupNotes.vue';
import LaidOptions from '../../../components/strategy/group/LaidOptions.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WeighedBy from '../../../components/strategy/group/WeighedBy.vue';
import { callsBy, laidIn, laidOut } from '../../../lib/strategy/group.js';
import { onSignal } from '../../../lib/signal.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const center = useStrategyApi();
const word = (key) => t(`strategy.group.capital.${key}`);

const list = useStrategyList((ask, params) => ask('/capital', params));
const options = computed(() => list.resource.data.value?.data.options ?? []);
const scope = computed(() => list.resource.data.value?.scope ?? null);
const laidBy = computed((before) => (route.name === 'strategy.portfolioCapital' || !before ? laidIn(route.query) : before));
// The one question of the center that is sent and not asked for in the address. It writes nothing.
const laid = useStrategyResource(() => center.post('/capital/laid', laidBy.value), { also: () => laidBy.value, ready: () => laidBy.value !== null });

/** A currency not in use or a sum in no such form is refused with a sentence, which is no failure of the page. */
const refused = computed(() => (laid.error.value?.status === 422 ? refusalsOf(laid.error.value, t, locale.value)[0] : null));

const forms = useGroupForms(() => scope.value, () => { list.resource.load(); if (laidBy.value) laid.load(); });
const writes = computed(() => auth.can('strategy.prepare'));
const show = (said) => router.replace({ path: route.path, query: Object.fromEntries(Object.entries({ ...route.query, ...(said ? laidOut(said) : { laid: undefined, available: undefined, weights: undefined }) }).filter(([, value]) => value !== undefined)) });
/** The currency most of them are in is what somebody would weigh them in. */
const likely = computed(() => {
    const counts = new Map();
    for (const { need } of options.value) if (need.currency) counts.set(need.currency, (counts.get(need.currency) ?? 0) + 1);

    return [...counts].sort((a, b) => b[1] - a[1])[0]?.[0] ?? null;
});
const weights = computed(() => laidBy.value?.weights ?? list.resource.data.value?.data.weights ?? null);
const called = computed(() => callsBy(scope.value, locale.value));
const mayKeep = computed(() => writes.value && (laid.data.value?.data.rows.length ?? 0) > 0);
/* What was pressed is gone once the order stands: the page is read from its head again, and the keyboard goes to what came out. */
const laidOutAt = ref(null);
const isAsked = ref(false);
const order = () => forms.order(laidBy.value ?? { currency: likely.value }, list.resource.data.value?.data.weights, (said) => { isAsked.value = true; return show(said); });
watch(() => [laid.data.value, laidOutAt.value], async ([answer, piece]) => {
    if (!isAsked.value || !answer || !piece) return;
    isAsked.value = false;
    await nextTick();
    const head = [piece.$el, piece.$el?.nextElementSibling].find((el) => el?.querySelector)?.querySelector('h2');
    if (!head) return;
    head.tabIndex = -1;
    globalThis.scrollTo?.({ top: 0 });
    head.focus({ preventScroll: true });
}, { flush: 'post' });
/* An order that was refused leaves its reason over the list, and the keyboard on it. */
const refusedAt = ref(null);
watch(refusedAt, (el) => { if (el && isAsked.value) { isAsked.value = false; globalThis.scrollTo?.({ top: 0 }); el.focus?.({ preventScroll: true }); } }, { flush: 'post' });
const keep = () => forms.begin('comparison', { ...laidBy.value, option_ids: laid.data.value.data.rows.map(({ option }) => option.id) }, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
</script>

<template>
  <StrategyPage is-part :title="t('strategy.group.pages.portfolioCapital')" :subtitle="word('subtitle')">
    <GroupHead />
    <div v-if="laidBy && refused" ref="refusedAt" tabindex="-1"><NothingYet :text="refused"><UiButton v-if="options.length === 0" @click="show(null)">{{ word('close') }}</UiButton></NothingYet></div>
    <ResourceState v-else-if="laidBy" :resource="laid" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :wide="8" :rows="[420, 0]" @retry="again" /><div v-if="state !== 'loading'" class="ways"><UiButton v-if="options.length > 0" @click="order">{{ word('orderAgain') }}</UiButton><UiButton @click="show(null)">{{ word('close') }}</UiButton></div></template>
      <LaidOptions v-if="laid.data.value?.data.rows.length > 0" ref="laidOutAt" :title="word('laid')" :worked="laid.data.value.data" :scope="laid.data.value.scope" :forms="writes ? forms : null">
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(true)" :title="word('weighed')" :wide="12" :grips="grips">
            <WeighedBy :weights="weights">
              <UiButton v-if="mayKeep" variant="primary" :loading="forms.dialog.opening.value === 'comparison'" @click="keep">{{ word('keep') }}</UiButton>
              <UiButton :variant="mayKeep ? 'secondary' : 'primary'" @click="order">{{ word('orderAgain') }}</UiButton>
              <UiButton @click="show(null)">{{ word('close') }}</UiButton>
            </WeighedBy>
          </Tile>
        </template>
      </LaidOptions>
      <NothingYet v-else :text="word('nothingToLay')"><UiButton v-if="options.length > 0" @click="order">{{ word('orderAgain') }}</UiButton><UiButton @click="show(null)">{{ word('close') }}</UiButton></NothingYet>
    </ResourceState>
    <CenterRegion v-if="laidBy && !refused" :title="word('asked')" :resource="list.resource" :rows="6">
      <AskedFor v-if="options.length > 0" :options="options" :called="called" />
      <NothingYet v-else :text="word('none')" />
    </CenterRegion>
    <ResourceState v-else :resource="list.resource" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :wide="8" :rows="[420, 0]" @retry="again" /></template>
      <Gripping v-if="options.length > 0" form="step" :wide="8" :rows="[420, 0]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('asked')" :wide="12" :grips="grips"><AskedFor :options="options" :called="called" /></Tile></template>
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(true)" :title="word('first')" :wide="12" :grips="grips">
            <WeighedBy :weights="weights"><UiButton variant="primary" @click="order">{{ word(laidBy ? 'orderAgain' : 'order') }}</UiButton><UiButton v-if="laidBy" @click="show(null)">{{ word('close') }}</UiButton></WeighedBy>
          </Tile>
        </template>
      </Gripping>
      <NothingYet v-else :text="word('none')" />
    </ResourceState>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    <GroupNotes :scope="scope" />
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>

<style scoped>
.ways { display: flex; flex-wrap: wrap; gap: var(--space-3); }
</style>
