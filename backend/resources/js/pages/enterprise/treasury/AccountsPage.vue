<script setup>
/* The accounts of a company at its banks: what a person restricted, which journal each is, and what nobody explained yet. */
import { computed } from 'vue';
import AccountCard from '../../../components/enterprise/treasury/AccountCard.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAccountActs } from '../../../composables/useAccountActs.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { listOver } from '../../../composables/centerList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.treasury.${key}`, values);
const day = (on) => formatDate(on, locale.value);

const told = useEnterpriseResource((ask) => ask('/treasury/accounts'));
const data = computed(() => told.data.value?.data);
const accounts = computed(() => data.value?.accounts ?? []);
const mayDecide = computed(() => data.value?.may.decide === true);

const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, { per_page: _, state, ...own }) => ask('/treasury/movements', { ...own, ...(state === 'said' ? { said: 1 } : {}) }), ['account', 'state', 'movement']);
const { rows, meta, filters, set } = list;
const { dialog, restrict, release, connect, say, takeBack } = useAccountActs(() => data.value, () => Promise.all([told.load(), list.resource.load()]));

const isSaid = computed(() => filters.value.state === 'said');
const choices = computed(() => [{ value: '', label: word('everyAccount') }, ...accounts.value.map(({ id, name }) => ({ value: String(id), label: name }))]);
const states = computed(() => [{ value: '', label: word('open') }, { value: 'said', label: word('said') }]);
const pages = computed(() => (meta.value && meta.value.last_page > 1 ? { ...meta.value, per_page: 25 } : null));
const lines = computed(() => rows.value.map((one) => ({
    key: one.id, one,
    name: sentenceOf((one.is_a ?? one.kind).title, locale.value),
    about: [
        word('at', { account: one.account.name, day: day(one.day) }), one.words,
        ...one.other_sides.map((side) => word(one.is_a ? 'itsOtherSide' : 'otherSide', { account: side.account, day: day(side.day) })),
    ],
    quote: one.said,
})));
const nothing = computed(() => {
    if (filters.value.movement) return word('oneIsSettled');
    if (filters.value.account) return word('noneFits');

    return word(isSaid.value ? 'nothingSaid' : 'allExplained');
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.treasury.pages.accounts')" :subtitle="word('subtitle')">
    <ResourceState :resource="told" :rows="6">
      <NothingYet v-if="accounts.length === 0" :text="word('none')"><OpenableLink to="/enterprise/integrations/files">{{ word('bring') }}</OpenableLink></NothingYet>
      <template v-else>
        <AccountCard v-for="one in accounts" :key="one.id" :account="one" :may="mayDecide" :has-journals="data.journals.length > 0" @restrict="restrict(one)" @connect="connect(one)" @release="release" />
        <PageSection :title="word('movements')" :subtitle="word('movementsSay')">
          <FilterBar>
            <UiField :label="word('account')" for-id="movements-account"><UiSelect id="movements-account" :model-value="filters.account" :options="choices" @update:model-value="set({ account: $event, movement: '' })" /></UiField>
            <UiField :label="word('show')" for-id="movements-state"><UiSelect id="movements-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event, movement: '' })" /></UiField>
          </FilterBar>
          <ResourceState :resource="list.resource" :rows="5">
            <p v-if="filters.movement && rows.length > 0" class="note">{{ word('oneOnly') }} <UiButton size="sm" variant="ghost" @click="set({ movement: '' })">{{ word('showAll') }}</UiButton></p>
            <NothingYet v-if="rows.length === 0" :text="nothing"><UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></NothingYet>
            <template v-else>
              <RowList :rows="lines">
                <template #aside="{ row }"><ViewFigure :metric="row.one.amount" signed /></template>
                <template v-if="mayDecide" #acts="{ row }">
                  <UiButton size="sm" variant="secondary" @click="say(row.one)">{{ word('say.act') }}</UiButton>
                  <UiButton v-if="row.one.is_a" size="sm" variant="ghost" @click="takeBack(row.one)">{{ word('undo.act') }}</UiButton>
                </template>
              </RowList>
              <p v-if="meta?.words_are_closed" class="note">{{ word('wordsClosed') }}</p>
              <TablePager v-if="pages" :meta="pages" :per-page-options="[25]" @page="(page) => set({ page })" />
            </template>
          </ResourceState>
        </PageSection>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.note { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
