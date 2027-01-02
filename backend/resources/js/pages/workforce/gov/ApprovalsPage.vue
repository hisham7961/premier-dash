<script setup>
/*
 * What waits for a decision in an office: how many wait for this reader by the center they come from, the first
 * of them on lime with its act and what comes after it. The list under them opens on the rest of what waits for this reader; one press
 * turns it into every request, with who asked and why it is not theirs. What law and strategy ask stands in the same list and is
 * answered on their own pages.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MoneyText from '../../../components/MoneyText.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OneLine from '../../../components/workforce/shared/OneLine.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WaitingByCenter from '../../../components/workforce/gov/WaitingByCenter.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow } from '../../../lib/workforce/gov.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const word = (key, values) => t(`workforce.gov.approvals.${key}`, values);

const mine = useWorkforceResource((ask) => ask('/approvals', { for: 'me', per_page: 100 }));
const waits = computed(() => mine.data.value?.data ?? []);
const list = useWorkforceList((ask, params) => ask('/approvals', params), ['status', 'of']);
const everything = computed(() => list.rows.value.filter((one) => one.id !== waits.value[0]?.id));
const isLast = computed(() => everything.value.length === 0 && !list.isNarrowed.value && (list.meta.value?.last_page ?? 1) === 1);

/** Nothing waits for this reader and nothing was ever asked here: one piece says both, and there is nothing to count or to narrow. */
const isBare = computed(() => mine.data.value !== null && waits.value.length === 0 && list.isFirst.value);

/** The one that ends first is asked first, on the signal; the others stand under it as rows of their own. */
const inTurn = computed(() => waits.value.slice(0, 5).map((one) => {
    const row = asRow(one, t, locale.value);

    return { key: row.id, kind: row.kind ?? word('mine'), title: inLocale(row, 'title', locale.value), note: row.by && `${t('workforce.gov.approval.who')}: ${inLocale(row.by, 'name', locale.value)}`, when: row.expires_at && t('workforce.parts.approval.until', { when: formatDateTime(row.expires_at, locale.value) }), to: row.to ?? `/workforce/approvals/${row.id}`, row };
}));
const first = computed(() => inTurn.value.slice(0, 1));
/** Whoever has answered the first goes on with these; the list under them begins with the newest. */
const after = computed(() => inTurn.value.slice(1));
/** More than were fetched wait as well, and nobody is told that these are all. */
const beyond = computed(() => Math.max(0, (mine.data.value?.meta.total ?? 0) - waits.value.length));
/** All that wait behind those: the list opens on them, and on every request where none is left or the address narrows it. */
const later = computed(() => waits.value.slice(5));
const chosen = ref(null);
const view = computed(() => (later.value.length === 0 ? 'all' : chosen.value ?? (list.filters.value.status ? 'all' : 'mine')));
/** Every request is no rest: only where nothing is left to choose from does the list go on after the first. */
const noun = computed(() => (view.value === 'mine' ? 'rest' : later.value.length > 0 ? 'views.all' : 'others'));
const views = computed(() => ['mine', 'all'].map((value) => ({ value, label: word(`views.${value}`) })));
const own = computed(() => later.value.filter(({ of }) => !list.filters.value.of || of === list.filters.value.of));
const isWhole = ref(false);
const MOST = 12;
const shown = computed(() => (isWhole.value ? own.value : own.value.slice(0, MOST)));
/** What a row says of a request, said of the first one as well. */
const known = ({ on_behalf_of: behalf, asked_at: asked, risk }) => [
    behalf && t('workforce.parts.approval.behalf', { name: asWritten(behalf) }),
    asked && t('workforce.parts.approval.asked', { when: formatDateTime(asked, locale.value) }),
    ['routine', 'moderate', 'sensitive'].includes(risk) && t(`workforce.parts.risk.${risk}`),
].filter(Boolean);
const open = (id) => router.push(`/workforce/approvals/${id}`);
const choices = (keys, name) => [{ value: '', label: word(`${name}.all`) }, ...keys.map((key) => ({ value: key, label: name === 'status' ? t(`workforce.parts.states.approval.${key}`) : word(`${name}.${key}`) }))];
const states = computed(() => choices(['pending', 'approved', 'rejected', 'withdrawn', 'superseded'], 'status'));
const centers = computed(() => choices(['workforce', 'law', 'strategy', 'enterprise', 'business'], 'of'));
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.approvals')" :subtitle="word('subtitle')">
    <NothingYet v-if="isBare" leads shape="rows" :text="word('mineNone')" :means="word('othersNone')" />
    <WorkforceRegion v-else :title="word('mine')" plain quiet :resource="mine" :rows="3">
      <template v-if="waits.length > 1">
        <Gripping form="step" stacked>
          <template #lead="{ grips }"><WaitingByCenter :waits="waits" :total="mine.data.value.meta.total" :grips="grips" /></template>
          <template #beside="{ grips }">
            <NeedsYou :title="word('mine')" :items="first" :nothing="word('mineNone')" :grips="grips">
              <template #first="{ item }">
                <p v-if="item.row.amount != null" class="first__amount"><MoneyText :value="item.row.amount" :currency="item.row.currency" /></p>
                <p v-for="one in known(item.row)" :key="one" class="first__known">{{ isolateFigures(one) }}</p>
              </template>
              <template #acts="{ item }"><UiButton v-if="item.to" variant="primary" :aria-label="`${t('workforce.parts.approval.decide')}: ${item.title}`" @click="router.push(item.to)">{{ t('workforce.parts.approval.decide') }}</UiButton></template>
            </NeedsYou>
          </template>
          <Tile :title="word('next')"><LineRows :label="word('next')"><OneLine v-for="{ row, to, title, when } in after" :key="row.id" :name="title" :to="to"><template #under><span v-for="one in [row.kind, row.by && asWritten(inLocale(row.by, 'name', locale)), ...known(row), when].filter(Boolean)" :key="one">{{ isolateFigures(one) }}</span></template></OneLine></LineRows></Tile>
        </Gripping>
      </template>
      <!-- With nothing to stand beside it, that nothing waits is a line and no piece. -->
      <p v-else-if="first.length === 0" class="rests"><UiIcon name="done" :size="18" />{{ word('mineNone') }}</p>
      <template v-else>
        <NeedsYou :title="word('mine')" :items="first" :nothing="word('mineNone')">
            <template #first="{ item }">
              <p v-if="item.row.amount != null" class="first__amount"><MoneyText :value="item.row.amount" :currency="item.row.currency" /></p>
              <p v-for="one in known(item.row)" :key="one" class="first__known">{{ isolateFigures(one) }}</p>
            </template>
            <template #acts="{ item }"><UiButton v-if="item.to" variant="primary" :aria-label="`${t('workforce.parts.approval.decide')}: ${item.title}`" @click="router.push(item.to)">{{ t('workforce.parts.approval.decide') }}</UiButton></template>
          </NeedsYou>
      </template>
    </WorkforceRegion>

    <Register v-if="!isBare" opening="line" :label="word(noun)" :noun="word(noun)" :held="view === 'mine' ? own.length + (list.filters.value.of ? 0 : beyond) : list.meta.value?.total ?? null">
      <template v-if="later.length > 0" #views><SegmentedTabs :model-value="view" :options="views" :aria-label="word('others')" @update:model-value="chosen = $event" /></template>
      <template #bar>
        <FilterBar>
          <UiField v-if="view === 'all'" :label="word('status.label')" for-id="approvals-status"><UiSelect id="approvals-status" :model-value="list.filters.value.status" :options="states" @update:model-value="(status) => list.set({ status })" /></UiField>
          <UiField :label="word('of.label')" for-id="approvals-of"><UiSelect id="approvals-of" :model-value="list.filters.value.of" :options="centers" @update:model-value="(of) => list.set({ of })" /></UiField>
        </FilterBar>
      </template>
      <template v-if="view === 'mine'">
        <NothingYet v-if="own.length === 0" class="none" :text="word('noneOfThese')" />
        <LineRows v-else :label="word('rest')"><ApprovalRow v-for="one in shown" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></LineRows>
        <UiButton v-if="shown.length < own.length" class="all" variant="ghost" @click="isWhole = true">{{ t('legal.closing.showAll', { n: formatNumber(own.length, { locale }) }) }}</UiButton>
        <p v-if="beyond > 0" class="order">{{ tn('workforce.gov.approvals.beyond', beyond) }}</p>
      </template>
      <template v-else>
        <p v-if="everything.length > 0 && !list.filters.value.status" class="order">{{ word('othersNote') }}</p>
        <ResourceState :resource="list.resource" :rows="6">
          <NothingYet v-if="everything.length === 0" class="none" :text="word(list.isNarrowed.value ? 'noneOfThese' : isLast ? 'othersNone' : 'pageNone')" />
          <LineRows v-else :label="word('others')"><ApprovalRow v-for="one in everything" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></LineRows>
        </ResourceState>
      </template>
      <template v-if="view === 'all' && (list.meta.value?.total ?? 0) > 25" #foot><TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" /></template>
    </Register>
  </WorkforcePage>
</template>

<style scoped>
.first__amount, .first__known { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first__amount { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.order { margin: 0; padding: var(--space-3) var(--space-5) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.all { justify-self: start; }
.none { background: none; }
.rests { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-2) var(--space-3); color: var(--text-2); }
</style>
