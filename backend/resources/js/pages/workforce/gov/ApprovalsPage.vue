<script setup>
/*
 * What waits for a decision in an office: first what this reader can answer, then every request with who
 * asked and why it is not theirs. What law and strategy ask stands in the same list and is answered on
 * their own pages.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ApprovalRow from '../../../components/workforce/shared/ApprovalRow.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import FirstFew from '../../../components/FirstFew.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MoneyText from '../../../components/MoneyText.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asRow } from '../../../lib/workforce/gov.js';
import { formatDateTime } from '../../../lib/format.js';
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
const beyond = computed(() => Math.max(0, (mine.data.value?.meta.total ?? 0) - waits.value.length));
const list = useWorkforceList((ask, params) => ask('/approvals', params), ['status', 'of']);
const everything = computed(() => list.rows.value.filter((one) => one.status !== 'pending' || !waits.value.some(({ id }) => id === one.id)));
const isLast = computed(() => everything.value.length === 0 && !list.isNarrowed.value && (list.meta.value?.last_page ?? 1) === 1);

/** The one that ends first is asked first, on the signal; the others stand under it as rows of their own. */
const first = computed(() => waits.value.slice(0, 1).map((one) => {
    const row = asRow(one, t, locale.value);

    return { key: row.id, kind: row.kind ?? word('mine'), title: inLocale(row, 'title', locale.value), note: row.by && `${t('workforce.gov.approval.who')}: ${inLocale(row.by, 'name', locale.value)}`, when: row.expires_at && t('workforce.parts.approval.until', { when: formatDateTime(row.expires_at, locale.value) }), to: one.answered_here ? `/workforce/approvals/${row.id}` : row.to, row };
}));
/** What a row says of a request, said of the first one as well. */
const known = ({ on_behalf_of: behalf, asked_at: asked, risk }) => [
    behalf && t('workforce.parts.approval.behalf', { name: asWritten(behalf) }),
    asked && t('workforce.parts.approval.asked', { when: formatDateTime(asked, locale.value) }),
    ['routine', 'moderate', 'sensitive'].includes(risk) && t(`workforce.parts.risk.${risk}`),
].filter(Boolean);
const open = (id) => router.push(`/workforce/approvals/${id}`);
const choices = (keys, name) => [{ value: '', label: word(`${name}.all`) }, ...keys.map((key) => ({ value: key, label: name === 'status' ? t(`workforce.parts.states.approval.${key}`) : word(`${name}.${key}`) }))];
const states = computed(() => choices(['pending', 'approved', 'rejected', 'withdrawn', 'superseded'], 'status'));
const centers = computed(() => choices(['workforce', 'law', 'strategy', 'business'], 'of'));
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.approvals')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('mine')" plain quiet :resource="mine" :rows="3">
      <div class="mine" :class="{ 'mine--two': waits.length > 1 }">
        <NeedsYou :title="word('mine')" :items="first" :nothing="word('mineNone')">
          <template #first="{ item }">
            <p v-if="item.row.amount != null" class="first__amount"><MoneyText :value="item.row.amount" :currency="item.row.currency" /></p>
            <p v-for="one in known(item.row)" :key="one" class="first__known">{{ isolateFigures(one) }}</p>
          </template>
          <template #acts="{ item }"><UiButton v-if="item.to" :aria-label="`${t('workforce.parts.approval.decide')}: ${item.title}`" @click="router.push(item.to)">{{ t('workforce.parts.approval.decide') }}</UiButton></template>
        </NeedsYou>
        <WorkforceRegion v-if="waits.length > 1" :title="word('next')">
          <template #actions><strong class="many"><FigureText :value="mine.data.value.meta.total" kind="count" /></strong></template>
          <FirstFew v-slot="{ rows }" :rows="waits.slice(1)" :most="5"><LineRows :label="word('mine')"><ApprovalRow v-for="one in rows" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></LineRows></FirstFew>
          <p v-if="beyond > 0" class="more">{{ tn('workforce.gov.approvals.beyond', beyond) }}</p>
        </WorkforceRegion>
      </div>
    </WorkforceRegion>

    <WorkforceRegion class="others" :title="word('others')" :subtitle="word('othersNote')" :resource="list.resource">
      <div class="narrow">
          <UiField :label="word('status.label')" for-id="approvals-status"><UiSelect id="approvals-status" :model-value="list.filters.value.status" :options="states" @update:model-value="(status) => list.set({ status })" /></UiField>
          <UiField :label="word('of.label')" for-id="approvals-of"><UiSelect id="approvals-of" :model-value="list.filters.value.of" :options="centers" @update:model-value="(of) => list.set({ of })" /></UiField>
      </div>
      <NothingYet v-if="everything.length === 0" class="none" :text="word(list.isNarrowed.value ? 'noneOfThese' : isLast ? 'othersNone' : 'pageNone')" />
      <LineRows v-else :label="word('others')"><ApprovalRow v-for="one in everything" :key="one.id" :approval="asRow(one, t, locale)" @open="open" /></LineRows>
      <TablePager v-if="list.meta.value" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.mine { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-items: start; }
.first__amount, .first__known { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first__amount { font-size: var(--type-5); font-weight: 300; line-height: var(--leading-tight); }
.many { font-size: var(--type-5); line-height: 1; font-weight: 300; }
.more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.narrow { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2) var(--space-3); max-inline-size: 440px; margin-block-end: var(--space-3); }
.none { padding-inline: 0; background: none; }
@media (min-width: 1000px) { .mine--two { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
</style>
