<script setup>
/*
 * One case of taking a product back: where and which batches, the duties it began, the letters to
 * authorities, who has what to do, the words drafted for others, and every decision in the order it
 * was made.
 *
 * Nothing here leaves the platform. An approved text is one a person may use.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import CaseFollows from '../../components/legal/products/CaseFollows.vue';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { languageName } from '../../lib/countries.js';
import { recallTone } from '../../lib/legalProducts.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const AUDIENCES = ['authority', 'customers', 'distributors', 'public'];

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const route = useRoute();
const choices = useChoices();
const id = computed(() => Number(route.params.recall));

const resource = useCompanyResource((signal) => api.recall(id.value, signal), () => id.value);
const recall = computed(() => resource.data.value?.data ?? null);
const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useCaseActs(dialog);

const mayWrite = computed(() => auth.can('legal.manage_obligations') && !recall.value?.is_settled);
const mayApprove = computed(() => auth.can('legal.approve_actions') && !recall.value?.is_settled);

const state = (value) => t(`legal.products.recalls.state.${value}`);
const audience = (value) => t(`legal.products.recalls.audience.${value}`);

const facts = computed(() => [
    { key: 'product', label: terminology.term('product', t('legal.products.product')), value: recall.value.product },
    { key: 'kind', label: t('legal.shared.kind'), value: t(`legal.products.recalls.kind.${recall.value.kind}`) },
    {
        key: 'markets', label: t('legal.products.recalls.markets'), sentence: true,
        value: recall.value.markets.length > 0 ? formatList(recall.value.markets.map((row) => inLocale(row, 'name', locale.value)), locale.value) : t('legal.shared.notRecorded'),
    },
    { key: 'batches', label: t('legal.products.recalls.batches'), value: recall.value.batches.length > 0 ? formatList(recall.value.batches.map((row) => row.batch), locale.value) : t('legal.shared.notRecorded') },
    { key: 'opened', label: t('legal.products.recalls.opened'), value: formatDate(recall.value.opened_at, locale.value) },
]);

/** A batch the books hold nothing of by that name, which in a recall is worth a phone call. */
const strangers = computed(() => recall.value.batches.filter((row) => !row.in_the_books).map((row) => t('legal.products.recalls.batchNotInBooks', { batch: asWritten(row.batch) })));

const history = computed(() => [...recall.value.history].reverse());
const step = ({ action, from_state: from, to_state: to }) => t(`legal.products.recalls.action.${action}`, { from: from ? state(from) : '', to: to ? state(to) : '' });

const move = () => dialog.ask({
    title: t('legal.products.recalls.move'),
    fields: [
        { key: 'state', type: 'choice', label: t('legal.products.recalls.moveTo'), options: recall.value.may_move_to.map((value) => ({ value, label: state(value) })), required: true, wide: true },
        { key: 'note', type: 'long', label: t('legal.shared.why'), required: true },
    ],
    send: (body) => api.changeRecall(id.value, body),
});

const widen = () => dialog.ask(async () => {
    const places = await choices.place();
    const already = new Set(recall.value.markets.map((row) => String(row.id)));

    return {
        title: t('legal.products.recalls.widen'),
        body: t('legal.products.recalls.widenIntro'),
        fields: [
            { ...places, key: 'jurisdiction_ids', type: 'several', label: t('legal.products.recalls.markets'), options: places.options.filter((row) => !already.has(String(row.value))) },
            { key: 'batches', type: 'words', label: t('legal.products.recalls.batches') },
            { key: 'note', type: 'long', label: t('legal.shared.why'), required: true },
        ],
        send: (body) => api.changeRecall(id.value, body),
    };
}, 'widen');

const addTask = () => acts.giveWork({ kind: 'recall_action', record: recall.value, send: (body) => api.addToRecall(id.value, 'tasks', body) });

const addText = () => dialog.ask({
    title: t('legal.products.recalls.addText'),
    body: t('legal.products.recalls.addTextIntro'),
    size: 'lg',
    fields: [
        { key: 'audience', type: 'choice', label: t('legal.products.recalls.audienceLabel'), options: AUDIENCES.map((value) => ({ value, label: audience(value) })), required: true },
        choices.language({ label: t('legal.products.file.language'), required: true, start: locale.value }),
        { key: 'body', type: 'long', label: t('legal.products.recalls.body'), required: true },
    ],
    send: (body) => api.addToRecall(id.value, 'texts', body),
});

const askText = (text) => dialog.ask({
    title: t('legal.shared.askApproval'), body: t('legal.shared.askIntro'), action: t('legal.shared.ask'), said: t('legal.shared.asked'),
    send: () => api.recallText(id.value, text.id, 'approval-request'),
});
const approveText = (text) => dialog.ask({
    title: t('legal.products.recalls.useApproval'), body: inLocale(recall.value, 'transmission_note', locale.value), action: t('legal.products.recalls.useApproval'),
    send: () => api.recallText(id.value, text.id, 'approve', { approval_id: text.approval.id }),
});
const withdrawText = (text) => dialog.ask({
    title: t('legal.products.recalls.withdrawText'), body: t('legal.products.recalls.withdrawIntro'), action: t('legal.products.recalls.withdrawText'), danger: true,
    send: () => api.recallText(id.value, text.id, 'withdraw'),
});

const textTone = { draft: 'neutral', approved: 'positive', withdrawn: 'neutral' };
</script>

<template>
  <LegalPage :title="recall ? t('legal.products.recalls.titled', { title: asWritten(recall.title) }) : t('legal.products.tabs.recalls')" :subtitle="recall ? t('legal.products.recalls.numbered', { reference: asWritten(recall.reference) }) : null">
    <template v-if="recall" #actions>
      <UiButton v-if="mayWrite" :loading="opening === 'widen'" @click="widen">{{ t('legal.products.recalls.widen') }}</UiButton>
      <UiButton v-if="mayWrite && recall.may_move_to.length > 0" variant="primary" @click="move">{{ t('legal.products.recalls.move') }}</UiButton>
    </template>

    <ProductTabs />

    <RecordState :resource="resource" :title="t('legal.products.recalls.missing')" :body="t('legal.products.recalls.missingWhy')">
      <StandingLead :label="t('legal.shared.status')" :standing="state(recall.state)" :tone="recallTone(recall.state)" :why="recall.reason" :notes="strangers">
        <template v-if="recall.adverse_event" #answer>
          <p class="from">
            {{ t('legal.products.recalls.fromReport') }}
            <router-link :to="`/legal/products/reports/${recall.adverse_event.id}`" class="num">{{ recall.adverse_event.reference }}</router-link>
          </p>
        </template>
        <FactList :facts="facts" />
      </StandingLead>

      <CaseFollows :record="recall" :may-write="auth.can('legal.manage_documents')" :prepare="(body) => api.addToRecall(id, 'letters', body)" />
      <CaseWork :title="t('legal.products.recalls.work')" :tasks="recall.tasks" :may-write="mayWrite" :opening="opening === 'task'" @add="addTask" @done="resource.load()" />

      <PageSection :title="t('legal.products.recalls.texts')" :subtitle="inLocale(recall, 'transmission_note', locale)">
        <template v-if="mayWrite" #actions>
          <UiButton size="sm" @click="addText">{{ t('legal.products.recalls.addText') }}</UiButton>
        </template>
        <NothingYet v-if="recall.texts.length === 0" :text="t('legal.products.recalls.textsNone')" />
        <ul v-else class="texts">
          <li v-for="text in recall.texts" :key="text.id">
            <div class="texts__head">
              <h3>{{ audience(text.audience) }} ({{ languageName(text.language, locale) }})</h3>
              <StatusChip :tone="textTone[text.state]" :label="t(`legal.products.recalls.textState.${text.state}`)" />
            </div>
            <blockquote dir="auto" :lang="text.language">{{ text.body }}</blockquote>
            <p v-if="text.approved_at" class="under">{{ t('legal.products.recalls.approvedBy', { who: asWritten(text.approved_by), on: formatDateTime(text.approved_at, locale) }) }}</p>
            <div v-if="text.state !== 'withdrawn'" class="texts__acts">
              <ApprovalStep
                v-if="text.state === 'draft'"
                :approval="text.approval"
                :may="mayApprove"
                :action="t('legal.products.recalls.useApproval')"
                @ask="askText(text)"
                @carry-out="approveText(text)"
              />
              <UiButton v-if="mayWrite" size="sm" variant="ghost" @click="withdrawText(text)">{{ t('legal.products.recalls.withdrawText') }}</UiButton>
            </div>
          </li>
        </ul>
      </PageSection>

      <PageSection :title="t('legal.products.recalls.history')">
        <ol class="trail">
          <li v-for="(row, at) in history" :key="at">
            <p class="trail__what">{{ step(row) }}</p>
            <p v-if="row.note" class="trail__note"><bdi>{{ row.note }}</bdi></p>
            <p class="trail__who"><bdi>{{ row.by }}</bdi> <bdi>{{ formatDateTime(row.at, locale) }}</bdi></p>
          </li>
        </ol>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.from { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.from a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.under { display: block; margin: var(--space-1) 0 0; font-size: var(--type-0); color: var(--text-muted); }
.texts {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.texts > li { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4); }
.texts > li + li { border-block-start: 1px solid var(--border); }
.texts__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.texts h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.texts blockquote {
    margin: 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border-strong);
    font-size: var(--type-1);
    line-height: var(--leading-read);
    color: var(--text);
    white-space: pre-line;
}
.texts__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.trail { margin: 0; padding: 0; list-style: none; }
.trail li { padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.trail li:last-child { border-block-end: 0; }
.trail p { max-width: 46rem; }
.trail__who { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.trail__what { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.trail__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
</style>
