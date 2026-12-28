<script setup>
/*
 * The closing of every set of books the reader may see: the next filing that waits on one of them,
 * what each still needs, and who signed the rest.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ClosingTabs from '../../components/legal/closing/ClosingTabs.vue';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { closing as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { inLocale } from '../../lib/bilingual.js';
import { bySoonest, someOf, STAGE_TONES, stillOpen } from '../../lib/closing.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { OWN_BOOKS } from '../../lib/legalEntities.js';
import { counted, today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';

/** Signed periods shown before somebody asks for the rest. */
const RECENT = 12;

/** An entity's own books among those of companies: they have no number of theirs. */
const ownOf = (entity) => `${OWN_BOOKS} ${entity}`;

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const chosen = useFilterStore();
const router = useRouter();

const list = useCompanyResource((signal) => api.periods(signal));
const periods = computed(() => list.data.value?.data?.periods ?? []);
const meta = computed(() => list.data.value?.meta ?? {});

const unfinished = computed(() => periods.value.filter(({ status }) => status !== 'approved').sort(bySoonest));
const signed = computed(() => periods.value.filter(({ status }) => status === 'approved'));
const every = ref(false);
const shown = computed(() => (every.value ? signed.value : signed.value.slice(0, RECENT)));

const several = computed(() => new Set(periods.value.map((row) => row.company_id ?? ownOf(row.legal_entity_id))).size > 1);
const name = (row) => inLocale(row, 'name', locale.value);
const open = (row) => ({ name: 'legal.closing.period', params: { period: row.id } });

/** What stands under the name of a period: whose it is, and which time it is being closed. */
const about = (row) => [several.value && inLocale(row, 'company', locale.value), row.version > 1 && t('legal.closing.versions.one', { n: formatNumber(row.version, { locale: locale.value }) })].filter(Boolean);
const waits = (row) => (row.waiting ? t(`legal.closing.waits.${row.waiting.stage}`) : null);
/** One name, or the two that a year takes. */
const approvedBy = ({ approved }) => (approved ? someOf([approved.by, approved.with].filter(Boolean), { t, locale: locale.value }) : '—');

/* ── The filing that waits ─────────────────────────────────────────────────────────────── */

const next = computed(() => unfinished.value.find((row) => row.next_filing) ?? null);
const facts = computed(() => {
    const { obligation_id: duty } = next.value.next_filing;
    const behind = unfinished.value.filter((row) => row.next_filing?.obligation_id === duty);

    return [
        { key: 'filed', label: t('legal.closing.filed'), value: inLocale(next.value.next_filing, 'title', locale.value) },
        { key: 'company', label: t('legal.closing.company'), value: inLocale(next.value, 'company', locale.value) },
        { key: 'behind', label: t('legal.closing.drawnFrom'), value: formatList(behind.map(name), locale.value), sentence: true },
    ];
});

/* ── The lists ─────────────────────────────────────────────────────────────────────────── */

const columns = computed(() => [
    { key: 'period', label: t('legal.closing.period'), primary: true },
    { key: 'stage', label: t('legal.closing.stage') },
    { key: 'left', label: t('legal.closing.left') },
    { key: 'filing', label: t('legal.closing.filing') },
]);
const signedColumns = computed(() => [
    { key: 'period', label: t('legal.closing.period'), primary: true },
    { key: 'by', label: t('legal.closing.approvedBy') },
    { key: 'on', label: t('legal.closing.approvedOn'), nowrap: true },
]);

/* ── Opening one ───────────────────────────────────────────────────────────────────────── */

const dialog = useDialog((made) => router.push({ name: 'legal.closing.period', params: { period: made.data.id } }));

/**
 * The books being looked at that this reader prepares: a period can only be opened in one of them. A
 * company that is not on Odoo is none of those the top bar chooses between, so its books are always here.
 */
const books = computed(() => [
    ...auth.companies
        .filter(({ id }) => (chosen.companies.length === 0 || chosen.companies.includes(id)) && meta.value.may_open_for?.includes(id))
        .map(({ id, name: label }) => ({ key: String(id), label, of: { company_id: id } })),
    ...(meta.value.may_open_own_books_of ?? []).map((row) => ({ key: ownOf(row.id), label: inLocale(row, 'name', locale.value), of: { legal_entity_id: row.id } })),
]);
const mayOpen = computed(() => books.value.length > 0);

function lastMonth() {
    const [year, month] = today().split('-').map(Number);

    return month === 1 ? `${year - 1}-12-01` : `${year}-${String(month - 1).padStart(2, '0')}-01`;
}

async function openForm() {
    const { data } = await api.catalogue();

    return {
        title: t('legal.closing.open.title'),
        action: t('legal.closing.open.action'),
        body: t('legal.closing.open.body'),
        said: t('legal.closing.open.said'),
        fields: [
            ...(books.value.length > 1
                ? [{ key: 'book', type: 'choice', label: t('legal.closing.company'), options: books.value.map(({ key: value, label }) => ({ value, label })), required: true, wide: true }]
                : []),
            { key: 'scope', type: 'choice', label: t('legal.closing.open.scope'), options: data.scopes.map((row) => ({ value: row.scope, label: inLocale(row, 'label', locale.value) })), required: true, start: 'month' },
            { key: 'as_of', type: 'date', label: t('legal.closing.open.day'), hint: t('legal.closing.open.dayHint'), required: true, start: lastMonth() },
        ],
        send: ({ book, ...body }) => api.open({ ...(books.value.find(({ key }) => key === book) ?? books.value[0]).of, ...body }),
    };
}
</script>

<template>
  <LegalPage :title="t('legal.closing.title')" :subtitle="t('legal.closing.subtitle')">
    <template v-if="mayOpen && periods.length > 0" #actions>
      <UiButton variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(openForm)">{{ t('legal.closing.open.title') }}</UiButton>
    </template>

    <ClosingTabs />
    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="periods.length === 0" :text="t('legal.closing.none')">
        <UiButton v-if="mayOpen" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(openForm)">{{ t('legal.closing.open.title') }}</UiButton>
      </NothingYet>

      <template v-else>
        <LeadFigure v-if="next" :label="t('legal.closing.nextFiling')" :statement="formatDate(next.next_filing.due_on, locale)">
          <FactList :facts="facts" />
          <template #answer><DaysAway :on="next.next_filing.due_on" /></template>
        </LeadFigure>
        <LeadFigure v-else-if="unfinished.length > 0" :label="t('legal.closing.unfinishedCount')" :metric="counted(unfinished.length)" kind="count" />
        <LeadFigure v-else :label="t('legal.closing.standing')" :statement="t('legal.closing.allApproved')" />

        <PageSection v-if="unfinished.length > 0" :title="t('legal.closing.unfinished')" framed>
          <DataTable :columns="columns" :rows="unfinished" :row-to="open">
            <template #cell-period="{ row }">
              <router-link :to="open(row)" class="period" @click.stop>{{ name(row) }}</router-link>
              <span v-for="line in about(row)" :key="line" class="under"><bdi>{{ line }}</bdi></span>
            </template>
            <template #cell-stage="{ row }">
              <span class="cell">
                <StatusChip :tone="STAGE_TONES[row.status]" :label="inLocale(row, 'status_label', locale)" />
                <span v-if="waits(row)" class="under">{{ waits(row) }}</span>
              </span>
            </template>
            <template #cell-left="{ row }">
              <span :class="{ quiet: !stillOpen(row.open_work, { tn, locale }) }">{{ stillOpen(row.open_work, { tn, locale }) ?? t('legal.closing.nothingLeft') }}</span>
            </template>
            <template #cell-filing="{ row }">
              <span v-if="row.next_filing" class="cell">
                <bdi>{{ formatDate(row.next_filing.due_on, locale) }}</bdi>
                <span class="under"><bdi>{{ inLocale(row.next_filing, 'title', locale) }}</bdi></span>
              </span>
              <span v-else class="quiet">{{ t('legal.closing.noFiling') }}</span>
            </template>
          </DataTable>
        </PageSection>

        <PageSection v-if="signed.length > 0" :title="t('legal.closing.approved')" framed>
          <DataTable :columns="signedColumns" :rows="shown" :row-to="open">
            <template #cell-period="{ row }">
              <router-link :to="open(row)" class="period" @click.stop>{{ name(row) }}</router-link>
              <span v-for="line in about(row)" :key="line" class="under"><bdi>{{ line }}</bdi></span>
            </template>
            <template #cell-by="{ row }">
              <span class="cell">
                <bdi>{{ approvedBy(row) }}</bdi>
                <span v-if="waits(row)" class="under">{{ waits(row) }}</span>
              </span>
            </template>
            <template #cell-on="{ row }"><bdi>{{ formatDate(row.approved?.at, locale) }}</bdi></template>
          </DataTable>
          <div v-if="shown.length < signed.length" class="rest">
            <UiButton variant="ghost" size="sm" @click="every = true">{{ t('legal.closing.showAll', { n: formatNumber(signed.length, { locale }) }) }}</UiButton>
          </div>
        </PageSection>
        <p v-if="meta.total > periods.length" class="note">{{ t('legal.closing.older', { n: formatNumber(periods.length, { locale }) }) }}</p>
      </template>

      <p class="note">{{ meta.disclaimer?.[locale] ?? meta.disclaimer?.en }}</p>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.period { font-weight: 500; color: var(--text); text-decoration: none; }
.period:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.cell { display: inline-block; }
.quiet { color: var(--text-muted); }
.rest { padding: var(--space-2) var(--space-3); border-block-start: 1px solid var(--border); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
