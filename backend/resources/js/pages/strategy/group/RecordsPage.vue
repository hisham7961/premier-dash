<script setup>
/*
 * What was written about several companies: choices of them, orders of capital, what ifs and what they do together. What changed last leads, and what
 * can be written next stands beside it, each by the question it answers.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import GroupNotes from '../../../components/strategy/group/GroupNotes.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WriteDown from '../../../components/strategy/group/WriteDown.vue';
import WrittenRows from '../../../components/strategy/group/WrittenRows.vue';
import { KINDS, toneOf } from '../../../lib/strategy/group.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key, values) => t(`strategy.group.records.${key}`, values);
const list = useStrategyList((ask, params) => ask('/records', params), ['kind', 'set_aside'], { opens: { set_aside: 1 } });
const scope = computed(() => list.resource.data.value?.scope ?? null);
const forms = useGroupForms(() => scope.value, (answer) => router.push(`/strategy/portfolio/records/${answer.data.id}`));
/** A choice of companies takes the right to write alone; what holds figures takes the right to them as well. */
const kinds = computed(() => (auth.can('strategy.prepare') && scope.value?.companies.length > 1 ? KINDS.filter((one) => one === 'selection' || auth.can('strategy.view_finance')) : []));
/** What a kind is about: money, a plan, things done for one another. A choice of companies is about none of them. */
const HUES = { selection: 'graphite', comparison: 'azure', scenario: 'amber', collaboration: 'violet' };
const who = (one) => formatList(one.companies.map((of) => asWritten(inLocale(of, 'name', locale.value))), locale.value);
/** Where all of them are about the same companies, those are named once. */
const shared = computed(() => { const all = new Set(list.rows.value.map(who)); return all.size === 1 && list.rows.value.length > 1 ? [...all][0] : null; });
const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, name: one.name, to: `/strategy/portfolio/records/${one.id}`, state: sentenceOf(one.state_said, locale.value), tone: toneOf(one.state),
    kind: t(`strategy.group.kinds.${one.kind}`), hue: HUES[one.kind], companies: shared.value ? null : who(one), changed: word('changed', { day: formatDate(one.changed_at, locale.value) }),
})));
const FIRST = 4;
const ofKind = computed(() => [{ value: '', label: word('everyKind') }, ...KINDS.map((value) => ({ value, label: t(`strategy.group.kinds.${value}`) }))]);
const aside = computed(() => [{ value: '', label: word('inUse') }, { value: '1', label: word('withAside') }]);
</script>

<template>
  <StrategyPage is-part :title="t('strategy.group.pages.portfolioRecords')" :subtitle="word('subtitle')">
    <GroupHead>
      <FilterBar>
        <UiField :label="word('kind')" for-id="records-kind"><UiSelect id="records-kind" :options="ofKind" :model-value="list.filters.value.kind" @update:model-value="list.set({ kind: $event })" /></UiField>
        <UiField :label="word('which')" for-id="records-aside"><UiSelect id="records-aside" :options="aside" :model-value="list.filters.value.set_aside" @update:model-value="list.set({ set_aside: $event })" /></UiField>
      </FilterBar>
    </GroupHead>
    <ResourceState :resource="list.resource" :rows="6">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="step" :wide="8" :rows="[380, 0]" @retry="again" /></template>
      <Gripping :form="kinds.length > 0 ? 'step' : 'plain'" :wide="8" :rows="[380, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word(rows.length > FIRST && !(list.meta.value?.current_page > 1) ? 'latest' : 'title')" :period="shared ? isolateFigures(word('of', { companies: shared })) : null" :wide="12" :grips="grips">
            <WrittenRows v-if="rows.length > 0" :rows="rows.slice(0, FIRST)" />
            <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="word('inUse')" />
          </Tile>
        </template>
        <template v-if="kinds.length > 0" #beside="{ grips }"><Tile v-bind="onSignal(true)" :title="word('begin')" :wide="12" :grips="grips"><WriteDown :kinds="kinds" :opening="forms.dialog.opening.value" @begin="forms.begin($event)" /></Tile></template>
      </Gripping>
      <Tile v-if="rows.length > FIRST" :title="word('others')" :wide="12"><WrittenRows :rows="rows.slice(FIRST)" /></Tile>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </ResourceState>
    <GroupNotes :scope="scope" :also="[word('whoSees')]" />
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>
