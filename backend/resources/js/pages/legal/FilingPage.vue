<script setup>
/*
 * One filing: how it stands and what comes next, what it says, its documents, who signed them, and
 * what was handed in and heard back. What it still needs stands beside the paper and not above it.
 */
import { computed, ref, shallowRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FilingAuthority from '../../components/legal/filings/FilingAuthority.vue';
import FilingDocuments from '../../components/legal/filings/FilingDocuments.vue';
import FilingLines from '../../components/legal/filings/FilingLines.vue';
import FilingNeeds from '../../components/legal/filings/FilingNeeds.vue';
import FilingSigning from '../../components/legal/filings/FilingSigning.vue';
import FilingStanding from '../../components/legal/filings/FilingStanding.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MakeDocument from '../../components/legal/filings/MakeDocument.vue';
import OfficerMark from '../../components/legal/officer/OfficerMark.vue';
import PaperForm from '../../components/legal/filings/PaperForm.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StateBlock from '../../components/StateBlock.vue';
import { filings as api } from '../../api/endpoints.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { inLocale } from '../../lib/bilingual.js';
import { documentName, filingName } from '../../lib/filings.js';
import { today } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

const VIEWS = ['says', 'documents', 'signing', 'authority'];

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const id = useRecordId('filing');

const record = useCompanyResource((signal) => api.one(id.value, signal), () => id.value);
const one = computed(() => record.data.value?.data ?? null);
const missing = computed(() => record.error.value?.status === 404);
const title = computed(() => inLocale(one.value, 'obligation', locale.value) ?? t('legal.filing.one'));

const dialog = useDialog(() => record.load());
const making = ref(false);

const view = computed(() => (VIEWS.includes(route.query.view) ? route.query.view : 'says'));
const views = computed(() => VIEWS.map((value) => ({ value, label: t(`legal.filing.view.${value}`) })));
const show = (chosen) => router.replace({ query: { ...route.query, view: chosen === 'says' ? undefined : chosen } });

/* ── What was handed in, and what the authority said ───────────────────────────────────── */

const paper = shallowRef(null);
const FORMS = {
    handIn() {
        const approved = one.value.documents.filter((row) => row.is_approved);

        return {
            title: t('legal.filing.authorityPart.handIn'),
            about: filingName(one.value, locale.value),
            action: t('legal.filing.authorityPart.handIn'),
            said: t('legal.filing.authorityPart.handInSaid'),
            body: t('legal.filing.authorityPart.handInBody'),
            fields: [
                ...(approved.length > 1 ? [{
                    key: 'document_id', type: 'choice', label: t('legal.filing.authorityPart.which'), required: true, wide: true, start: String(approved[0].id),
                    options: approved.map((row) => ({ value: String(row.id), label: documentName(row, { t, locale: locale.value }) })),
                }] : []),
                { key: 'submitted_at', type: 'date', label: t('legal.filing.authorityPart.when'), required: true, start: today() },
                { key: 'submission_reference', type: 'text', label: t('legal.filing.reference'), hint: t('legal.filing.authorityPart.referenceHint') },
                { key: 'note', type: 'long', label: t('legal.filing.signing.note') },
            ],
            paper: { label: t('legal.filing.paper.receipt') },
            without: { label: t('legal.filing.authorityPart.haveNeither'), when: ({ submission_reference: reference }) => (reference ?? '').trim() === '' },
            send: (body, receipt, neither) => api.handIn(one.value.id, { ...body, ...(receipt ? { receipt_document_id: receipt } : {}), ...(neither ? { nothing_to_show: true } : {}) }),
        };
    },
    receipt: (row) => ({
        title: t('legal.filing.authorityPart.addReceipt'),
        about: filingName(one.value, locale.value),
        action: t('legal.filing.authorityPart.addReceipt'),
        said: t('legal.filing.authorityPart.receiptSaid'),
        fields: [],
        paper: { label: t('legal.filing.paper.receipt'), needed: () => true },
        send: (body, receipt) => api.receipt(row.id, receipt),
    }),
    // What the authority's system answered may have been no decision to this platform. Whoever read it says what it means.
    outcome: (row = one.value.submissions.find(({ outcome }) => !outcome)) => ({
        title: t('legal.filing.authorityPart.outcome.record'),
        about: filingName(one.value, locale.value),
        action: t('legal.filing.authorityPart.outcome.record'),
        said: t('legal.filing.authorityPart.outcome.said'),
        body: t('legal.filing.authorityPart.outcome.body'),
        fields: [
            { key: 'outcome', type: 'choice', label: t('legal.filing.authorityPart.outcome.label'), required: true, options: ['accepted', 'rejected'].map((value) => ({ value, label: t(`legal.filing.authorityPart.outcome.${value}`) })) },
            { key: 'outcome_on', type: 'date', label: t('legal.filing.authorityPart.outcome.on'), required: true, start: today() },
            { key: 'outcome_reason', type: 'long', label: t('legal.filing.authorityPart.outcome.reason'), required: true, when: (values) => values.outcome === 'rejected' },
            { key: 'source', type: 'choice', label: t('legal.filing.authorityPart.outcome.source'), required: true, wide: true, start: row.asking?.heard ? 'its_system' : 'authority_evidence', options: [...(row.asking?.heard ? ['its_system'] : []), 'authority_evidence', 'manual_entry'].map((value) => ({ value, label: t(`legal.filing.authorityPart.outcome.from.${value}`) })) },
        ],
        paper: { label: t('legal.filing.paper.answer'), asked: ({ source }) => source === 'authority_evidence', needed: ({ source }) => source === 'authority_evidence' },
        send: ({ source, ...body }, evidence) => api.outcome(row.id, { ...body, source: source === 'its_system' ? 'authority_evidence' : source, ...(evidence ? { document_id: evidence } : {}) }),
    }),
};

const ask = (form, row) => { paper.value = FORMS[form](row); };

function again() {
    [paper.value, making.value] = [null, false];
    record.load();
}
</script>

<template>
  <LegalPage :title="title" :subtitle="inLocale(one, 'period', locale)" :whose="inLocale(one, 'legal_entity', locale)" :within="{ query: { entity: one?.legal_entity_id } }">
    <StateBlock v-if="missing" state="empty" :title="t('legal.filing.notHere')" :body="t('legal.filing.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="record" :rows="6">
      <RegisterAtRest v-if="one.register" register="filings" still="filed" :of="one.register" />
      <FilingStanding :one="one" :dialog="dialog" @make="making = true" @paper="ask" />
      <OfficerMark :trace="one.from_the_officer" />

      <div class="views"><SegmentedTabs :model-value="view" :options="views" :aria-label="t('legal.filing.view.label')" @update:model-value="show" /></div>
      <div v-if="view === 'says'" class="paper" :class="{ 'paper--needs': one.readiness.state === 'held' }">
        <FilingNeeds v-if="one.readiness.state === 'held'" :one="one" />
        <FilingLines :one="one" :dialog="dialog" />
      </div>
      <FilingDocuments v-else-if="view === 'documents'" :one="one" @make="making = true" />
      <FilingSigning v-else-if="view === 'signing'" :one="one" />
      <FilingAuthority v-else :one="one" :dialog="dialog" @paper="ask" @changed="record.load()" />

      <p class="note">{{ one.readiness.disclaimer[locale] ?? one.readiness.disclaimer.en }}</p>

      <MakeDocument :open="making" :one="one" @close="making = false" @done="again" />
      <PaperForm :spec="paper" :entity="one.legal_entity_id" @close="paper = null" @done="again" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.views { min-width: 0; overflow-x: auto; }
.paper { display: grid; align-items: start; gap: var(--frame-gap); min-width: 0; }
@media (min-width: 1100px) { .paper--needs { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .paper--needs > :first-child { grid-area: 1 / 2; } .paper--needs > :last-child { grid-area: 1 / 1; } }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
