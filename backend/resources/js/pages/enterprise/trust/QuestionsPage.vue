<script setup>
/*
 * What waits for somebody to look at it. What a source told otherwise than usual stands along its days, the thing to look at first beside it on
 * lime; under that the records that contradict each other, where there are any, and the changes gathered by the source that told them.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import BarField from '../../../components/frame/BarField.vue';
import ChangesLead from '../../../components/enterprise/trust/ChangesLead.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FirstQuestion from '../../../components/enterprise/trust/FirstQuestion.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SourceChanges from '../../../components/enterprise/trust/SourceChanges.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { bySource } from '../../../lib/enterprise/trust.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { listOver } from '../../../composables/centerList.js';
import { named } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const api = useEnterpriseApi();
const over = listOver(useEnterpriseView, useEnterpriseResource);
const list = over((ask, { per_page: size, ...own }) => ask('/trust/conflicts', { ...own, ...(size ? { size } : {}) }), ['state', 'dataset']);
const { rows, meta, filters, set } = list;
const isSettled = computed(() => filters.value.state !== '');

/** The changes stand by the same choice as the contradictions: what waits, or what was settled. The drawing holds as many as the server gives at once. */
const driftPage = ref(1);
const drifts = useEnterpriseResource((ask) => ask('/trust/drifts', { size: 50, ...(isSettled.value ? { state: filters.value.state } : {}), ...(driftPage.value > 1 ? { page: driftPage.value } : {}) }), { also: () => [filters.value.state, driftPage.value] });
/** Where neither answer came the page says so once, and asks for both again. */
const isLost = computed(() => Boolean(drifts.error.value && list.resource.error.value));
const again = () => { drifts.load(); if (list.resource.error.value) list.resource.load(); };
const changed = computed(() => drifts.data.value?.data ?? []);
const told = computed(() => drifts.data.value?.meta ?? null);
const mayDecide = computed(() => Boolean(told.value?.may_decide));
const groups = computed(() => bySource(changed.value));

const states = computed(() => [{ value: '', label: word('waiting') }, { value: 'settled', label: word('settled') }]);
const choose = (state) => { driftPage.value = 1; open.value = null; set({ state, dataset: undefined }); };
const kinds = computed(() => [{ value: '', label: word('everything') }, ...(meta.value?.datasets ?? []).map(({ key, title }) => ({ value: key, label: say(title) }))]);
const pages = computed(() => (meta.value && meta.value.last_page > 1 ? meta.value : null));
const driftPages = computed(() => (told.value && told.value.last_page > 1 ? { ...told.value, per_page: 50 } : null));

const route = useRoute();
const to = (one) => ({ path: `/enterprise/questions/conflicts/${one.id}`, query: route.query.entity ? { entity: route.query.entity } : {} });
const lines = computed(() => rows.value.map((one) => ({
    key: one.id, to: to(one), name: word('of', { what: say(one.dataset_title), key: named(one.key) }),
    about: [say(one.kind_title), inOneLine([one.other_source && one.other_source !== one.source ? word('between', { one: named(one.source), other: named(one.other_source) }) : word('within', { one: named(one.source) }), one.day ? day(one.day) : null], locale.value), say(one.weight)],
    state: isSettled.value ? say(one.state_title) : null, tone: 'neutral',
})));
/** What to look at first: a record that contradicts another one before a day that is unusual, and what a figure rests on before what none uses. Both come in that order. */
const firstConflict = computed(() => (isSettled.value ? null : rows.value.find(({ state }) => state === 'open') ?? null));
const firstDrift = computed(() => (isSettled.value ? null : changed.value.find(({ may_look: may }) => may) ?? null));
const isNarrow = computed(() => filters.value.dataset !== '');
const FEW = 4;
/** A few contradictions stand whole beside the drawing. More of them, those of one kind of data and those that were settled are a list. */
const isList = computed(() => isSettled.value || isNarrow.value || (meta.value?.total ?? 0) > FEW);
/** The contradictions did not come while the changes did, or the other way round: each says so for itself, and what came stands whole. */
const isShort = computed(() => !isLost.value && (Boolean(list.resource.error.value) || (Boolean(drifts.error.value) && rows.value.length > 0)));
const beside = computed(() => (isList.value ? [] : rows.value.filter((one) => one !== firstConflict.value)));
/** Under the first stands a change as well, where the drawing is tall enough for two beside it: the newest one, and under a change the newest of another source. */
const secondDrift = computed(() => (firstConflict.value ? firstDrift.value : groups.value.flatMap(({ lanes }) => lanes).length < 5 ? null : changed.value.find(({ may_look: may, source }) => may && source !== firstDrift.value?.source) ?? null));
/** What to do about it is mostly one sentence for all of them: beside the first of them, or once over the list where a contradiction comes first. */
const mend = computed(() => {
    const said = [...new Set(changed.value.filter(({ may_look: may }) => may).map((one) => say(one.mend)).filter(Boolean))];

    return said.length === 1 ? said[0] : null;
});
/** Neither kind has anything, and nothing is chosen that could hide it: that is good news, said once. */
const isClear = computed(() => Boolean(meta.value) && Boolean(drifts.data.value) && !list.isNarrowed.value && rows.value.length === 0 && changed.value.length === 0 && driftPage.value === 1);

const near = ref([]);
const open = ref(null);
const lead = computed(() => ({ groups: groups.value, total: told.value?.total ?? 0, conflicts: list.resource.error.value ? null : meta.value?.total ?? null, isSettled: isSettled.value }));

const dialog = useDialog(drifts.load);
const look = (one) => dialog.ask({
    title: word('lookTitle'), action: word('lookedAt'), body: word('lookMeans'), said: word('kept'), about: inOneLine([named(one.source), say(one.dataset_title), day(one.day)], locale.value),
    fields: [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }], send: (body) => api.post(`/trust/drifts/${one.id}/look`, body),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.trust.pages.questions')" :subtitle="word('questionsSay')">
    <BarField v-if="!isClear" :label="word('state')" for-id="questions-state"><UiSelect id="questions-state" :model-value="filters.state" :options="states" @update:model-value="choose($event)" /></BarField>
    <NothingYet v-if="isClear" :text="word('nothingWaits')" :means="`${word('noConflicts')} ${word('noDrifts')}`" shape="reading"><UiButton size="sm" variant="secondary" @click="choose('settled')">{{ word('seeSettled') }}</UiButton></NothingYet>
    <template v-else>
      <ResourceState :resource="drifts" :rows="6">
        <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="lead" :rows="[420]" @retry="again" /></template>
        <ChangesLead v-if="changed.length > 0 && !firstConflict && !firstDrift" v-model:near="near" v-bind="lead" @choose="(key) => { open = key; }" />
        <Gripping v-else-if="changed.length > 0" form="step" stacked :wide="8" :rows="[300]">
          <template #lead="{ grips }">
            <ChangesLead v-model:near="near" v-bind="lead" :grips="grips" @choose="(key) => { open = key; }" />
          </template>
          <template #beside="{ grips }">
            <FirstQuestion v-if="firstConflict" leads :conflict="firstConflict" :others="beside" :to="to" :may-decide="mayDecide" :grips="grips" />
            <FirstQuestion v-else leads :drift="firstDrift" :may-decide="mayDecide" :grips="grips" @look="look" />
          </template>
          <FirstQuestion v-if="secondDrift" :drift="secondDrift" :title="word('afterIt')" :may-decide="mayDecide" @look="look" />
        </Gripping>
        <FirstQuestion v-else-if="firstConflict" leads :conflict="firstConflict" :others="beside" :to="to" :may-decide="mayDecide" />
      </ResourceState>
      <ResourceState v-if="(!meta && !isLost) || isShort || (isList && (rows.length > 0 || isNarrow))" :resource="list.resource" :rows="4">
        <template #coming="{ state, closed, again: anew }">
          <FilterBar v-if="!['loading', 'forbidden'].includes(state) && isNarrow"><UiField :label="word('what')" for-id="conflicts-what"><UiSelect id="conflicts-what" :model-value="filters.dataset" :options="kinds" @update:model-value="set({ dataset: $event })" /></UiField></FilterBar>
          <StateBlock :state="state" :rows="4" v-bind="closed" @retry="anew" />
        </template>
        <Register :label="word('conflicts')" :noun="word('conflicts')" :held="meta?.total ?? null" opening="line">
          <template v-if="kinds.length > 2 || isNarrow" #bar>
            <FilterBar><UiField :label="word('what')" for-id="conflicts-what"><UiSelect id="conflicts-what" :model-value="filters.dataset" :options="kinds" @update:model-value="set({ dataset: $event })" /></UiField></FilterBar>
          </template>
          <StateBlock v-if="rows.length === 0" state="empty" depth="line" :title="word(isNarrow ? 'noneFits' : 'noConflicts')" :body="word(isNarrow ? 'noneFits' : 'noConflicts')">
            <UiButton v-if="isNarrow" size="sm" @click="set({ dataset: undefined })">{{ word('showAll') }}</UiButton>
          </StateBlock>
          <RowList v-else :rows="lines" />
          <template v-if="pages" #foot><TablePager :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
        </Register>
      </ResourceState>
      <Register v-if="drifts.data.value" :label="word('bySource')" :noun="word('bySource')" :held="told?.total ?? null" opening="line" :notes="mend && firstConflict ? [mend] : []">
        <SourceChanges v-if="changed.length > 0" v-model:open="open" :groups="groups" :may-decide="mayDecide" :mend="mend" @look="look" />
        <StateBlock v-else state="empty" depth="line" :title="word('noDrifts')" :body="word('noDrifts')" />
        <template v-if="driftPages" #foot><TablePager :meta="driftPages" :per-page-options="[50]" @page="(page) => { driftPage = page; open = null; }" /></template>
      </Register>
    </template>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
