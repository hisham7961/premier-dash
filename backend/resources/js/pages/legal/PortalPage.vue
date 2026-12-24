<script setup>
/*
 * Where an adviser starts: what waits for them under this engagement, what it opens to them, and
 * whom they can ask. They come here to answer something, so that stands first.
 */
import { computed } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AssignedRows from '../../components/legal/advisors/AssignedRows.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import EngagementScope from '../../components/legal/advisors/EngagementScope.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RequestRows from '../../components/legal/advisors/RequestRows.vue';
import ReviewRows from '../../components/legal/advisors/ReviewRows.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList } from '../../lib/format.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { opensPage, PAGES } from '../../lib/outsider.js';
import { raising } from '../../components/legal/portal/raising.js';
import { today } from '../../lib/legalRisk.js';
import { useAct } from '../../composables/useAct.js';
import { useDownload } from '../../composables/useDownload.js';
import { useDialog } from '../../composables/useDialog.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const mine = useMyEngagement();
const start = mine.asks((entity, signal) => api.start(entity, signal));
const held = computed(() => start.data.value?.data ?? null);
const meta = computed(() => start.data.value?.meta ?? null);
const dialog = useDialog(() => start.load());
const act = useAct();
const { fetching, download } = useDownload();

/** The pages that list something. The others are about one record, and are followed to from it. */
const LISTS = new Set([
    'legal.status', 'legal.calendar', 'legal.filings', 'legal.taxPosition', 'legal.taxRegistrations', 'legal.thresholds', 'legal.documents', 'legal.correspondence',
    'legal.entities', 'legal.governance', 'legal.risks', 'legal.cases', 'legal.rules', 'legal.portal.reports',
]);

const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);

/** The first day one of the questions is wanted by. They come in that order, and one without a day comes last. */
const first = computed(() => held.value.reviews[0]?.wanted_by ?? null);
const isLate = computed(() => first.value !== null && first.value < today());
const why = computed(() => first.value && t(isLate.value ? 'legal.portal.lead.late' : 'legal.portal.lead.first', { date: day(first.value) }));

const facts = computed(() => [
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: held.value.purpose },
    { key: 'from', label: t('legal.adviser.engage.from'), value: day(held.value.from) },
    { key: 'until', label: t('legal.adviser.engage.until'), value: day(held.value.until) },
    { key: 'contacts', label: t('legal.portal.contacts'), value: formatList(held.value.contacts.map((one) => one.name), locale.value) },
]);

/** What was answered comes before what still waits for the business: it is the adviser's to read. */
const requests = computed(() => [...held.value.requests].sort((a, b) => (b.state === 'answered') - (a.state === 'answered')));
const close = async (request) => { if (await act.run(() => api.close(mine.entityId.value, request.id))) start.load(); };

/** The page of the center each part leads to: the first of it that is open to them. */
const pages = computed(() => Object.fromEntries(Object.entries(PAGES)
    .map(([area, names]) => [area, names.find((page) => LISTS.has(page) && opensPage(mine.engagement.value, page))])
    .filter(([, page]) => page !== undefined)
    .map(([area, page]) => [area, { name: page, query: { entity: mine.entityId.value } }])));

/** What a signature waits for all the same, where they have a licence on record. */
const cannotSign = computed(() => held.value.cannot_sign.map((one) => inLocale(one, 'text', locale.value)));
const signature = computed(() => {
    const one = held.value.signs_as;
    if (one === null) return null;

    return [
        { key: 'body', label: t('legal.adviser.licence.body'), value: inLocale(one, 'body', locale.value) },
        { key: 'number', label: t('legal.adviser.licence.numberLabel'), value: one.number, mono: true },
        { key: 'until', label: t('legal.adviser.licence.until'), value: one.valid_until && day(one.valid_until) },
        { key: 'shown', label: t('legal.portal.sign.shownTo'), value: one.attested_by && t('legal.adviser.byOn', { who: asWritten(one.attested_by), at: day(one.attested_at) }), sentence: true },
    ];
});
</script>

<template>
  <PortalFrame :title="t('legal.portal.title')" :mine="mine" :resource="start">
    <template #actions>
      <UiButton variant="secondary" :loading="dialog.opening.value !== null" @click="dialog.ask(raising({ t, locale, entity: mine.entityId.value }))">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <StandingLead
      :label="t('legal.portal.lead.label')"
      :standing="held.reviews.length > 0 ? tn('legal.portal.lead.questions', held.reviews.length) : t('legal.portal.lead.nothing')"
      :tone="isLate ? 'danger' : held.reviews.length > 0 ? 'warning' : 'positive'"
      :why="why"
    >
      <template #answer>
        <p class="ends">{{ t('legal.portal.lead.ends') }} <DaysAway :on="held.until" :soon="14" /></p>
      </template>
      <FactList :facts="facts" />
    </StandingLead>

    <PageSection v-if="held.reviews.length > 0" :title="t('legal.portal.tabs.reviews')" :subtitle="inLocale(meta.verdicts, 'text', locale)">
      <ReviewRows :reviews="held.reviews" :entity="mine.entityId.value" own />
    </PageSection>

    <PageSection v-if="requests.length > 0" :title="t('legal.portal.requests.title')">
      <RequestRows :requests="requests" :entity="mine.entityId.value" own>
        <template #acts="{ request }">
          <UiButton v-if="request.may_close" size="sm" variant="ghost" :disabled="act.busy.value" @click="close(request)">{{ t('legal.portal.requests.close') }}</UiButton>
        </template>
      </RequestRows>
      <RefusalNote :reasons="act.refusals.value" />
    </PageSection>

    <PageSection :title="t('legal.portal.assigned.title')" :subtitle="t('legal.portal.assigned.body')">
      <NothingYet v-if="held.assigned.length === 0" :text="t('legal.portal.assigned.nothing')" />
      <AssignedRows v-else :given="held.assigned" own>
        <template #acts="{ given }">
          <UiButton v-if="given.kind === 'report' && given.copies" size="sm" variant="secondary" :loading="fetching === given.id" @click="download(() => api.reportFile(mine.entityId.value, given.subject_id), inLocale(given, 'title', locale), given.id)">{{ t('legal.portal.papers.take') }}</UiButton>
        </template>
      </AssignedRows>
    </PageSection>

    <PageSection :title="t('legal.portal.scope')" :subtitle="t('legal.portal.scopeBody')">
      <EngagementScope :terms="held" :choices="meta.choices" :pages="pages" />
    </PageSection>

    <PageSection :title="t('legal.portal.sign.title')" :subtitle="t(signature ? 'legal.portal.sign.body' : 'legal.portal.sign.none')">
      <AlertBanner v-if="cannotSign.length > 0" tone="warning" :body="cannotSign.join(' ')" class="waits" />
      <div v-if="signature" class="signature"><FactList :facts="signature" /></div>
    </PageSection>

    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>

<style scoped>
.ends { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px; margin: 10px 0 0; font-size: 14px; color: var(--text-muted); }
.waits { margin-block-end: 12px; }
.signature { padding: 12px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
</style>
