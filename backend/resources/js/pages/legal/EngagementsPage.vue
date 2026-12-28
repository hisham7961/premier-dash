<script setup>
/*
 * Who is engaged for the chosen entity, or for every one the reader may open: those a second person
 * has yet to agree to, those who can open its records today, and those who no longer can.
 *
 * `?adviser=` comes from an adviser's own page and opens the form with them in it.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AdvisorTabs from '../../components/legal/advisors/AdvisorTabs.vue';
import ApprovalDialog from '../../components/legal/ApprovalDialog.vue';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import EngageDialog from '../../components/legal/advisors/EngageDialog.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { ENGAGEMENT_TONES } from '../../lib/advice.js';
import { companyOf, withCompany } from '../../lib/everyCompany.js';
import { formatDate, formatDateRange, formatDateTime, formatList } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { legalAdvisers as api } from '../../api/endpoints.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const ui = useUiStore();
const { entity, entityId } = useLegalEntity();

const register = useLegalList((whose, params, signal) => api.engagements(whose, params, signal), [], ['form'], { several: true });
const { resource: list, rows, every } = register;
const meta = computed(() => list.data.value?.meta ?? null);
const each = computed(() => [
    { key: 'running', label: t('legal.adviser.engagedNow') },
    { key: 'asked_for', label: t('legal.adviser.waitsForApproval'), tone: 'warning' },
]);
const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);

const current = computed(() => rows.value.filter(({ state }) => ['standing', 'not_begun'].includes(state)));
const over = computed(() => rows.value.filter(({ state }) => ['ended', 'revoked'].includes(state)));

const columns = computed(() => withCompany([
    { key: 'who', label: t('legal.adviser.who'), primary: true, prose: true },
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), prose: true },
    { key: 'until', label: t('legal.adviser.engage.until') },
    { key: 'waiting', label: t('legal.adviser.waiting'), prose: true },
], every.value, t('legal.frame.company')));
const overColumns = computed(() => withCompany([
    { key: 'who', label: t('legal.adviser.who'), primary: true, prose: true },
    { key: 'days', label: t('legal.adviser.daysOf'), nowrap: true },
    { key: 'ended', label: t('legal.adviser.howItEnded'), prose: true },
], every.value, t('legal.frame.company')));
const open = (one) => ({ name: 'legal.engagement', params: { entity: one.entity.id, engagement: one.id } });
const ended = (one) => (one.ended_by
    ? t('legal.adviser.endedBy', { who: asWritten(one.ended_by), at: formatDateTime(one.ended_at, locale.value) })
    : t('legal.adviser.ranOut', { date: day(one.until) }));

/* ── Those that wait for a second person ───────────────────────────────────────────────── */

const deciding = ref(null);
const names = (keys, among) => formatList(among.filter(({ key }) => keys.includes(key)).map(name), locale.value);
const waiting = computed(() => (meta.value?.waiting ?? []).map((one) => ({
    key: one.approval_id,
    name: one.adviser,
    about: [
        every.value && companyOf(one, locale.value),
        t('legal.adviser.asksFrom', { days: formatDateRange(one.from, one.until, locale.value) }),
        t('legal.adviser.asksToOpen', { what: names([...one.areas, ...one.opens], [...meta.value.choices.areas, ...meta.value.choices.categories]) }),
        t('legal.adviser.askedBy', { who: asWritten(one.asked_by), date: day(one.asked_at) }),
    ],
    quote: one.purpose,
    act: t(one.may_decide ? 'legal.approval.decide' : 'legal.approval.look'),
})));

/* ── Engaging one ──────────────────────────────────────────────────────────────────────── */

const engaging = ref(false);
const adviser = computed(() => Number(route.query.adviser) || null);
watch([adviser, meta], ([wanted, known]) => { if (wanted !== null && known !== null && !every.value) engaging.value = true; }, { immediate: true });

function close() {
    engaging.value = false;
    const { adviser: _, ...query } = route.query;
    if (adviser.value !== null) router.replace({ query });
}

function engaged(answer) {
    ui.toast(t(answer.data === null ? 'legal.adviser.engage.waits' : 'legal.adviser.engage.done'), answer.data === null ? 'info' : 'success');
    list.load();
}

const whose = computed(() => entity.value && (entity.value.display_name || entity.value.name));
</script>

<template>
  <LegalPage :title="t('legal.adviser.tabs.engagements')" :subtitle="t('legal.adviser.engagementsSubtitle')" entity several :follows="['form']">
    <template v-if="meta && !every" #actions>
      <UiButton variant="primary" @click="engaging = true">{{ t('legal.adviser.engage.title') }}</UiButton>
    </template>
    <AdvisorTabs />
    <ResourceState :resource="list" :rows="6">
      <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />
      <PageSection v-if="waiting.length > 0" :title="t('legal.adviser.waitsForApproval')" :subtitle="t('legal.adviser.waitsForApprovalBody')">
        <RowList :rows="waiting">
          <template #acts="{ row }"><UiButton size="sm" variant="secondary" @click="deciding = row.key">{{ row.act }}</UiButton></template>
        </RowList>
      </PageSection>

      <PageSection :title="t('legal.adviser.engagedNow')" :framed="current.length > 0">
        <NothingYet v-if="current.length === 0" :text="t('legal.adviser.nobodyEngaged')" />
        <DataTable v-else :columns="columns" :rows="current" :row-to="open">
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-who="{ row }">
            <router-link :to="open(row)" class="name" @click.stop><bdi>{{ row.adviser.name }}</bdi></router-link>
            <span class="under">{{ name(row.discipline_label) }}</span>
            <StatusChip v-if="row.state !== 'standing'" :tone="ENGAGEMENT_TONES[row.state]" :label="name(row.state_label)" />
          </template>
          <template #cell-purpose="{ row }"><bdi>{{ row.purpose }}</bdi></template>
          <template #cell-until="{ row }">
            <span class="cell">
              <bdi>{{ day(row.until) }}</bdi>
              <span class="under"><DaysAway :on="row.until" /></span>
            </span>
          </template>
          <template #cell-waiting="{ row }">
            <span v-if="row.waiting.requests + row.waiting.reviews > 0" class="stack">
              <span v-if="row.waiting.requests > 0" class="ours">{{ isolateFigures(tn('legal.adviser.waitsForUs', row.waiting.requests)) }}</span>
              <span v-if="row.waiting.reviews > 0" class="quiet">{{ isolateFigures(tn('legal.adviser.waitsForThem', row.waiting.reviews)) }}</span>
            </span>
            <span v-else class="quiet" aria-hidden="true">—</span>
          </template>
        </DataTable>
      </PageSection>

      <FoldedPart v-if="over.length > 0" :label="tn('legal.adviser.overCount', over.length)">
        <div class="framed">
          <DataTable :columns="overColumns" :rows="over" :row-to="open">
            <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
            <template #cell-who="{ row }">
              <router-link :to="open(row)" class="name" @click.stop><bdi>{{ row.adviser.name }}</bdi></router-link>
              <span class="under">{{ name(row.discipline_label) }}</span>
            </template>
            <template #cell-days="{ row }"><span class="figures">{{ isolateFigures(formatDateRange(row.from, row.until, locale)) }}</span></template>
            <template #cell-ended="{ row }">
              <span class="cell">
                {{ isolateFigures(ended(row)) }}
                <span v-if="row.ended_because" class="under"><bdi>{{ row.ended_because }}</bdi></span>
              </span>
            </template>
          </DataTable>
        </div>
      </FoldedPart>
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
    </ResourceState>

    <EngageDialog v-if="meta && !every" :open="engaging" :entity="entityId" :whose="whose" :meta="meta" :adviser="adviser" @close="close" @done="engaged" />
    <ApprovalDialog :approval="deciding" @close="deciding = null" @decided="list.load()" />
  </LegalPage>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.under :deep(.away) { font-size: inherit; }
.cell, .stack { display: inline-grid; gap: var(--space-1); }
.quiet { color: var(--text-muted); }
.ours { font-weight: 500; color: var(--warning-text); }
@media (max-width: 640px) {
    .cell, .stack { justify-items: end; text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
