<script setup>
/*
 * What several companies ask capital for, and the same laid in an order by criteria somebody weighed. The order
 * stands in the address and is written down nowhere until it is kept as a comparison.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import LaidOptions from '../../../components/strategy/group/LaidOptions.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import OptionRows from '../../../components/strategy/group/OptionRows.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import { callsBy, laidIn, laidOut } from '../../../lib/strategy/group.js';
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
const order = () => forms.order(laidBy.value ?? { currency: likely.value }, list.resource.data.value?.data.weights, show);
const keep = () => forms.begin('comparison', { ...laidBy.value, option_ids: laid.data.value.data.rows.map(({ option }) => option.id) }, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.portfolioCapital')" :subtitle="word('subtitle')">
    <template v-if="options.length > 0" #actions><UiButton variant="primary" @click="order">{{ word(laidBy ? 'orderAgain' : 'order') }}</UiButton></template>
    <GroupHead :scope="scope" />
    <PageSection v-if="laidBy && refused" :title="word('laid')">
      <template #actions><UiButton size="sm" @click="show(null)">{{ word('close') }}</UiButton></template>
      <NothingYet :text="refused" />
    </PageSection>
    <CenterRegion v-else-if="laidBy" :title="word('laid')" :resource="laid" :rows="8">
      <template #actions>
        <UiButton v-if="writes && laid.data.value?.data.rows.length > 0" size="sm" :loading="forms.dialog.opening.value === 'comparison'" @click="keep">{{ word('keep') }}</UiButton>
        <UiButton size="sm" @click="show(null)">{{ word('close') }}</UiButton>
      </template>
      <template #default="{ answer }"><LaidOptions v-if="answer.data.rows.length > 0" :worked="answer.data" :scope="answer.scope" :forms="writes ? forms : null" /><NothingYet v-else :text="word('nothingToLay')" /></template>
    </CenterRegion>
    <CenterRegion :title="word('asked')" :resource="list.resource" :rows="6">
      <OptionRows v-if="options.length > 0" :options="options" :called="callsBy(scope, locale)" />
      <NothingYet v-else :text="word('none')" />
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>
