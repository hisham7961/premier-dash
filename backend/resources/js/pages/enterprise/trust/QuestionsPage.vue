<script setup>
/*
 * What contradicts, those that touch a figure first, and what changed at a source: both wait for somebody to look.
 *
 * What to do about a change at a source is the same sentence for every change, so it was printed under every row and
 * drowned what each row actually said. It is said once, as the part's own line. An empty half of the page is one line
 * rather than a panel, so that the half which has something in it is in the first screen. The page answers before it
 * lists: how many things wait for somebody to look at them.
 */
import { computed } from 'vue';
import { named } from '../../../lib/enterprise/named.js';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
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
/*
 * What to do about a change at a source is one and the same sentence for every change the server offers to mend, so it
 * stands once as the line of the part rather than under every row.
 */
const mend = computed(() => {
    const said = [...new Set(changed.value.filter(({ may_look: may }) => may).map((one) => say(one.mend)).filter(Boolean))];

    return said.length === 1 ? said[0] : null;
});
const changes = computed(() => changed.value.map((one) => ({
    key: one.id, name: say(one.says), about: [`${named(one.source)} · ${say(one.dataset_title)}`, word('since', { day: day(one.day) }), touched(one.touches), one.may_look && mend.value === null ? say(one.mend) : null, one.looked_by ? word('lookedBy', { name: named(one.looked_by), day: day(one.looked_at) }) : null],
    quote: one.why, state: say(one.state_title), tone: one.may_look ? 'warning' : 'neutral', may: one.may_look && mayDecide.value,
})));
/** What waits for somebody to look at it, of both kinds: the figure the page is opened for. */
const waits = computed(() => rows.value.filter(({ state }) => state === 'open').length + changed.value.filter(({ may_look: may }) => may).length);
/** Neither kind has anything, and nothing is chosen that could hide it: that is good news, said once. */
const isClear = computed(() => Boolean(meta.value) && Boolean(drifts.data.value) && !list.isNarrowed.value && rows.value.length === 0 && changed.value.length === 0);
const finding = computed(() => word(waits.value === 0 ? 'nothingWaits' : 'someWait', { n: formatNumber(waits.value, { locale: locale.value }) }));

const dialog = useDialog(drifts.load);
const look = (id) => dialog.ask({
    title: word('lookTitle'), action: word('lookedAt'), body: word('lookMeans'), said: word('kept'),
    fields: [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }], send: (body) => api.post(`/trust/drifts/${id}/look`, body),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.trust.pages.questions')" :subtitle="word('questionsSay')">
    <NothingYet v-if="isClear" :text="word('nothingWaits')" :means="`${word('noConflicts')} ${word('noDrifts')}`" shape="reading"><UiButton size="sm" variant="secondary" @click="set({ state: 'settled' })">{{ word('seeSettled') }}</UiButton></NothingYet>
    <template v-else>
    <LeadArea :label="word('waitingFact')" :metric="{ state: 'ok', value: waits }" kind="count" :finding="finding" />
    <Sheet :title="word('conflicts')">
      <SheetPart>
        <FilterBar class="narrow">
          <UiField :label="word('state')" for-id="conflicts-state"><UiSelect id="conflicts-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
          <UiField :label="word('what')" for-id="conflicts-what"><UiSelect id="conflicts-what" :model-value="filters.dataset" :options="kinds" @update:model-value="set({ dataset: $event })" /></UiField>
        </FilterBar>
        <ResourceState :resource="list.resource" :rows="5">
          <!-- Nothing contradicting anything is good news and takes one line, not a panel of its own. -->
          <StateBlock v-if="rows.length === 0" state="empty" depth="line" :title="word(list.isNarrowed.value ? 'noneFits' : 'noConflicts')" :body="word(list.isNarrowed.value ? 'noneFits' : 'noConflicts')">
            <UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton>
          </StateBlock>
          <RowList v-else :rows="lines" bare />
          <TablePager v-if="pages" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
        </ResourceState>
      </SheetPart>
      <SheetPart :title="word('drifts')" :note="mend">
        <ResourceState :resource="drifts" :rows="3">
          <StateBlock v-if="changes.length === 0" state="empty" depth="line" :title="word('noDrifts')" :body="word('noDrifts')" />
          <RowList v-else :rows="changes" bare><template #acts="{ row }"><UiButton v-if="row.may" size="sm" variant="ghost" @click="look(row.key)">{{ word('lookedAt') }}</UiButton></template></RowList>
        </ResourceState>
      </SheetPart>
    </Sheet>
    </template>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.narrow { margin-block-end: var(--space-4); }
</style>
