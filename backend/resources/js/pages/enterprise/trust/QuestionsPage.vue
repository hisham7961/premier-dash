<script setup>
/* What contradicts, those that touch a figure first, and what changed at a source: both wait for somebody to look. */
import { computed } from 'vue';
import { named } from '../../../lib/enterprise/named.js';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatDate } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, { locale: locale.value });
const api = useEnterpriseApi();
const over = listOver(useEnterpriseView, useEnterpriseResource);
const list = over((ask, { per_page: size, ...own }) => ask('/trust/conflicts', { ...own, ...(size ? { size } : {}) }), ['state', 'dataset']);
const { rows, meta, filters, set } = list;
const drifts = useEnterpriseResource((ask) => ask('/trust/drifts'));
const changed = computed(() => drifts.data.value?.data ?? []);
const mayDecide = computed(() => Boolean(drifts.data.value?.meta?.may_decide));

const states = computed(() => [{ value: '', label: word('waiting') }, { value: 'settled', label: word('settled') }]);
const kinds = computed(() => [{ value: '', label: word('everything') }, ...(meta.value?.datasets ?? []).map(({ key, title }) => ({ value: key, label: say(title) }))]);
const pages = computed(() => (meta.value && meta.value.last_page > 1 ? meta.value : null));
const route = useRoute();
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const lines = computed(() => rows.value.map((one) => ({
    key: one.id, to: { path: `/enterprise/questions/conflicts/${one.id}`, query: entity.value }, name: word('of', { what: say(one.dataset_title), key: one.key }),
    about: [say(one.kind_title), one.other_source && one.other_source !== one.source ? word('between', { one: named(one.source), other: named(one.other_source) }) : word('within', { one: named(one.source) }), one.day ? word('onDay', { day: day(one.day) }) : null, say(one.weight)],
    state: say(one.state_title), tone: one.state === 'open' && one.is_material ? 'warning' : 'neutral',
})));
const FEW = 4;
const touched = (all) => {
    if (all.length === 0) return word('noFigure');
    const first = all.slice(0, FEW).map((name) => name[locale.value] ?? name.en);
    return `${word('touches')}: ${[...first, ...(all.length > FEW ? [word('andMore', { n: all.length - FEW })] : [])].join(locale.value === 'ar' ? '، ' : ', ')}`;
};
const changes = computed(() => changed.value.map((one) => ({
    key: one.id, name: say(one.says), about: [`${named(one.source)} · ${say(one.dataset_title)}`, word('since', { day: day(one.day) }), touched(one.touches), one.may_look ? say(one.mend) : null, one.looked_by ? word('lookedBy', { name: named(one.looked_by), day: day(one.looked_at) }) : null],
    quote: one.why, state: say(one.state_title), tone: one.may_look ? 'warning' : 'neutral', may: one.may_look && mayDecide.value,
})));

const dialog = useDialog(drifts.load);
const look = (id) => dialog.ask({
    title: word('lookTitle'), action: word('lookedAt'), body: word('lookMeans'), said: word('kept'),
    fields: [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }], send: (body) => api.post(`/trust/drifts/${id}/look`, body),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.trust.pages.questions')" :subtitle="word('questionsSay')">
    <PageSection :title="word('conflicts')">
      <FilterBar class="narrow">
        <UiField :label="word('state')" for-id="conflicts-state"><UiSelect id="conflicts-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
        <UiField :label="word('what')" for-id="conflicts-what"><UiSelect id="conflicts-what" :model-value="filters.dataset" :options="kinds" @update:model-value="set({ dataset: $event })" /></UiField>
      </FilterBar>
      <ResourceState :resource="list.resource" :rows="5">
        <NothingYet v-if="rows.length === 0" :text="word(list.isNarrowed.value ? 'noneFits' : 'noConflicts')"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
        <RowList v-else :rows="lines" />
        <TablePager v-if="pages" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
      </ResourceState>
    </PageSection>
    <PageSection :title="word('drifts')">
      <ResourceState :resource="drifts" :rows="3">
        <NothingYet v-if="changes.length === 0" :text="word('noDrifts')" />
        <RowList v-else :rows="changes"><template #acts="{ row }"><UiButton v-if="row.may" size="sm" variant="secondary" @click="look(row.key)">{{ word('lookedAt') }}</UiButton></template></RowList>
      </ResourceState>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.narrow { margin-block-end: 16px; }
</style>
