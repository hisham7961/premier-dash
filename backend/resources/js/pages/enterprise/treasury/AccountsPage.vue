<script setup>
/*
 * What can I use today, where does it lie, and what holds the rest?
 *
 * What is free leads, account by account over what the bank booked; what is held back, by whom and until when, lies beside it
 * over all accounts, where it is released. Under them the movements nobody explained, by the words the bank wrote on them.
 */
import { computed, ref, watch } from 'vue';
import AccountCard from '../../../components/enterprise/treasury/AccountCard.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAccountActs } from '../../../composables/useAccountActs.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { listOver } from '../../../composables/centerList.js';

const { t, tn, locale } = useI18n();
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
const kindOf = (one) => sentenceOf((one.is_a ?? one.kind).title, locale.value);
const lines = computed(() => rows.value.map((one) => ({
    key: one.id, one,
    // The bank's own words tell a movement from the next one; its kind is what most of them share.
    name: one.words || kindOf(one),
    about: [
        inOneLine([one.words ? kindOf(one) : null, word('at', { account: one.account.name, day: day(one.day) })].filter(Boolean), locale.value),
        ...one.other_sides.map((side) => word(one.is_a ? 'itsOtherSide' : 'otherSide', { account: side.account, day: day(side.day) })),
    ],
    quote: one.said,
})));
/* What is held back, over all accounts: the account is named where there is more than one. */
const heldRow = (account) => (one) => ({
    key: one.id, one, name: sentenceOf(one.reason.title, locale.value),
    about: [
        one.about, accounts.value.length > 1 && account.name,
        inOneLine([word('since', { day: day(one.from_day) }), one.until_day ? word('until', { day: day(one.until_day) }) : word('noEnd')], locale.value),
        one.paper && word('paper', { paper: asWritten(one.paper) }), one.is_left_out && word('leftOut'), word('recordedBy', { name: one.by ?? word('somebody') }),
        one.state === 'ended' && word('ended', { day: day(one.ended_at), name: one.ended_by ?? word('somebody'), why: one.ended_why }),
    ].filter(Boolean),
});
const heldIn = (state) => accounts.value.flatMap((account) => account.restrictions.filter((one) => one.state === state).map(heldRow(account)));
const stand = computed(() => heldIn('stands'));
const ended = computed(() => heldIn('ended'));
/* The next one that waits, of all that do: what the list below is narrowed to does not change it. */
const first = ref(null);
watch(() => [rows.value, meta.value], () => {
    if (list.isNarrowed.value || filters.value.movement || (meta.value?.current_page ?? 1) > 1) return;
    first.value = rows.value.length > 0 && meta.value ? { one: rows.value[0], count: meta.value.total } : null;
}, { immediate: true });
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
        <Gripping form="step" :wide="7" :rows="[180, 180]" stacked>
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('free')" :wide="12" :grips="stand.length + ended.length > 0 ? grips : {}">
              <AccountCard v-for="one in accounts" :key="one.id" :account="one" :may="mayDecide" :has-journals="data.journals.length > 0" @restrict="restrict(one)" @connect="connect(one)" />
            </Tile>
          </template>
          <template v-if="stand.length + ended.length > 0" #beside="{ grips }">
            <Tile :title="word('restrictions')" :wide="12" :grips="grips">
              <RowList bare :rows="stand">
                <template #aside="{ row }"><ViewFigure :metric="row.one.amount" /></template>
                <template v-if="mayDecide" #acts="{ row }"><UiButton size="sm" variant="secondary" @click="release(row.one)">{{ word('release.act') }}</UiButton></template>
              </RowList>
              <FoldedPart v-if="ended.length > 0" :label="tn('enterprise.treasury.earlier', ended.length)">
                <RowList bare :rows="ended"><template #aside="{ row }"><ViewFigure :metric="row.one.amount" /></template></RowList>
              </FoldedPart>
            </Tile>
          </template>
          <Tile v-if="first" v-bind="onSignal(mayDecide)" :title="word('movements')" :period="formatNumber(first.count, { locale })" :wide="12">
            <p class="first"><bdi>{{ first.one.words || kindOf(first.one) }}</bdi> <ViewFigure :metric="first.one.amount" signed /></p>
            <p class="note">{{ word('at', { account: asWritten(first.one.account.name), day: day(first.one.day) }) }}</p>
            <template v-if="mayDecide" #foot><UiButton variant="primary" @click="say(first.one)">{{ word('say.act') }}</UiButton></template>
          </Tile>
        </Gripping>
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
.first { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-4); margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); }
.on-signal .note { color: inherit; }
.note { margin: 0; padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
